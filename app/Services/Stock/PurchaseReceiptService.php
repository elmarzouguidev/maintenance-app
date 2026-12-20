<?php

namespace App\Services\Stock;

use App\Models\Finance\Article;
use App\Models\Finance\BCommand;
use App\Models\Stock\StockItem;
use App\Models\Stock\StockLock;
use App\Models\Stock\StockReceiptLine;
use App\Support\Stock\Quantity;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Purchasing integration: Supplier -> Purchase Order (BCommand) -> Receipt -> Stock increase.
 *
 * Concurrency (audit H-1): every receipt for a given purchase order is serialized on a dedicated
 * InnoDB lock row (StockLock scope "bcommand:{id}"), acquired with SELECT ... FOR UPDATE *before*
 * the already-received quantity is read. This is intentional: the purchase order lives in the
 * legacy `b_commands` table, which is MyISAM on production, so a FOR UPDATE on it would be a
 * silent no-op. The stock_locks table is guaranteed InnoDB (migration + SchemaGuard), so its row
 * lock is always effective regardless of the legacy engine. Two concurrent receipts for the same
 * PO therefore run one after the other; different POs lock different rows and never block.
 *
 * Ordered quantity (audit M-3): the ceiling for a line is frozen on the first receipt
 * (stock_receipt_lines.ordered_quantity snapshot), so later edits to the mutable legacy
 * articles.quantity cannot move the over-receipt limit. Legacy receipt rows without a snapshot
 * fall back to the current article quantity, so historical receipts stay valid.
 *
 * Atomicity: the stock movement (StockService::receive, nested transaction / savepoint) and the
 * receipt line are written in one outer transaction; a failure rolls back both.
 */
class PurchaseReceiptService
{
    public function __construct(private StockService $stock) {}

    private const LOCK_PREFIX = 'bcommand:';

    /**
     * The lines of the purchase order that can be received: linked to a stock item.
     *
     * @return Collection<int, Article>
     */
    public function receivableLines(BCommand $command): Collection
    {
        return $command->articles()
            ->whereNotNull('stock_item_id')
            ->with('stockItem')
            ->orderBy('id')
            ->get();
    }

    /**
     * Quantity already received per article id for this purchase order.
     *
     * @return array<int, string> scale-2 decimal strings
     */
    public function receivedByArticle(BCommand $command): array
    {
        return StockReceiptLine::query()
            ->where('b_command_id', $command->getKey())
            ->whereNotNull('article_id')
            ->groupBy('article_id')
            ->selectRaw('article_id, SUM(quantity) as total')
            ->pluck('total', 'article_id')
            ->map(fn ($total): string => Quantity::of($total))
            ->all();
    }

    /**
     * Remaining quantity to receive per article id (never negative), using the frozen ordered
     * quantity snapshot when one exists, else the current article quantity.
     *
     * @return array<int, string> scale-2 decimal strings
     */
    public function remainingByArticle(BCommand $command): array
    {
        $received = $this->receivedByArticle($command);
        $snapshot = $this->orderedSnapshotByArticle($command);

        return $this->receivableLines($command)->mapWithKeys(function (Article $line) use ($received, $snapshot): array {
            $ordered = $snapshot[$line->id] ?? Quantity::of($line->quantity);
            $remaining = Quantity::sub($ordered, $received[$line->id] ?? '0');

            return [$line->id => Quantity::max($remaining, '0')];
        })->all();
    }

    /**
     * The frozen ordered quantity per article id (first non-null snapshot recorded), when present.
     *
     * @return array<int, string>
     */
    private function orderedSnapshotByArticle(BCommand $command): array
    {
        return StockReceiptLine::query()
            ->where('b_command_id', $command->getKey())
            ->whereNotNull('article_id')
            ->whereNotNull('ordered_quantity')
            ->groupBy('article_id')
            ->selectRaw('article_id, MAX(ordered_quantity) as ordered')
            ->pluck('ordered', 'article_id')
            ->map(fn ($value): string => Quantity::of($value))
            ->all();
    }

    /**
     * Receive the given quantities (keyed by article id). Lines without a stock item, zero or
     * negative quantities, and quantities beyond the remaining ordered amount are skipped.
     * Returns the number of receipt lines / movements written.
     *
     * @param  array<int|string, float|int|string>  $quantities  article_id => quantity to receive
     */
    public function receive(BCommand $command, array $quantities, ?string $note = null): int
    {
        return $this->withReceiptLock($command, function () use ($command, $quantities, $note): int {
            // Read the already-received / snapshot state INSIDE the lock so the over-receipt
            // decision cannot be based on data from a concurrent transaction.
            $lines = $this->receivableLines($command)->keyBy('id');
            $received = $this->receivedByArticle($command);
            $snapshot = $this->orderedSnapshotByArticle($command);
            $written = 0;

            foreach ($quantities as $articleId => $quantity) {
                $line = $lines->get((int) $articleId);

                if ($line === null) {
                    continue;
                }

                // Ceiling = the frozen snapshot when one exists, else the article quantity now.
                $ordered = $snapshot[$line->id] ?? Quantity::of($line->quantity);
                $already = $received[$line->id] ?? '0';
                $remaining = Quantity::max(Quantity::sub($ordered, $already), '0');
                $qty = Quantity::clamp($quantity, '0', $remaining);

                if (! Quantity::isPositive($qty)) {
                    continue;
                }

                /** @var StockItem $item */
                $item = $line->stockItem;

                $this->stock->receive($item, (float) $qty, $command, [
                    'user' => auth()->user(),
                    'note' => $note ?? ('Réception '.$command->full_number),
                ]);

                StockReceiptLine::query()->create([
                    'b_command_id' => $command->getKey(),
                    'article_id' => $line->id,
                    'stock_item_id' => $item->getKey(),
                    'quantity' => $qty,
                    'ordered_quantity' => $ordered,
                    'user_id' => auth()->id(),
                    'received_at' => now(),
                ]);

                $received[$line->id] = Quantity::add($already, $qty);
                $written++;
            }

            return $written;
        });
    }

    /**
     * Run $callback inside a transaction that holds the per-purchase-order lock. Retries a few
     * times if InnoDB aborts on a deadlock/lock-wait, so a transient conflict does not surface as a
     * user error. Each attempt is all-or-nothing (no partial receipts).
     */
    private function withReceiptLock(BCommand $command, \Closure $callback): int
    {
        $scope = self::LOCK_PREFIX.$command->getKey();
        $attempts = 3;

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($scope, $callback): int {
                    // Serialize all receipts for this purchase order. First statement in the
                    // transaction, so the lock is held for the whole read-modify-write.
                    StockLock::acquire($scope);

                    return $callback();
                });
            } catch (QueryException $e) {
                if ($attempt >= $attempts || ! $this->isRetryableLockError($e)) {
                    throw $e;
                }

                Log::warning('Stock receipt lock retry', ['scope' => $scope, 'attempt' => $attempt]);

                usleep(random_int(10_000, 40_000));
            }
        }
    }

    /**
     * A deadlock (1213) or lock-wait timeout (1205) is safe to retry: nothing was committed.
     */
    private function isRetryableLockError(QueryException $e): bool
    {
        $driverCode = $e->errorInfo[1] ?? null;

        return in_array($driverCode, [1205, 1213], true);
    }
}
