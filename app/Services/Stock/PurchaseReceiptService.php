<?php

namespace App\Services\Stock;

use App\Models\Finance\Article;
use App\Models\Finance\BCommand;
use App\Models\Stock\StockItem;
use App\Models\Stock\StockReceiptLine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Purchasing integration: Supplier -> Purchase Order (BCommand) -> Receipt -> Stock increase.
 *
 * A BCommand line (Finance\Article) may be linked to a stock item (articles.stock_item_id, set
 * when the buyer knows the part). Receiving increases stock only here, through
 * StockService::receive, and only for the confirmed quantities the user submits (partial receipt
 * is supported). Creating a purchase order never moves stock.
 *
 * For each line the service records a stock_receipt_lines audit row (append-only) and refuses to
 * receive more than the line's ordered quantity, so the "remaining to receive" figure the UI
 * shows is always correct across several partial receipts.
 */
class PurchaseReceiptService
{
    public function __construct(private StockService $stock) {}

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
     * @return array<int, float>
     */
    public function receivedByArticle(BCommand $command): array
    {
        return StockReceiptLine::query()
            ->where('b_command_id', $command->getKey())
            ->whereNotNull('article_id')
            ->groupBy('article_id')
            ->selectRaw('article_id, SUM(quantity) as total')
            ->pluck('total', 'article_id')
            ->map(fn ($total): float => round((float) $total, 2))
            ->all();
    }

    /**
     * Remaining quantity to receive per article id (never negative).
     *
     * @return array<int, float>
     */
    public function remainingByArticle(BCommand $command): array
    {
        $received = $this->receivedByArticle($command);

        return $this->receivableLines($command)->mapWithKeys(function (Article $line) use ($received): array {
            $remaining = round((float) $line->quantity - ($received[$line->id] ?? 0.0), 2);

            return [$line->id => max($remaining, 0.0)];
        })->all();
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
        return DB::transaction(function () use ($command, $quantities, $note): int {
            $lines = $this->receivableLines($command)->keyBy('id');
            $received = $this->receivedByArticle($command);
            $written = 0;

            foreach ($quantities as $articleId => $quantity) {
                $line = $lines->get((int) $articleId);

                if ($line === null) {
                    continue;
                }

                $ordered = round((float) $line->quantity, 2);
                $already = $received[$line->id] ?? 0.0;
                $qty = round(min(max((float) $quantity, 0), max($ordered - $already, 0)), 2);

                if ($qty <= 0) {
                    continue;
                }

                /** @var StockItem $item */
                $item = $line->stockItem;

                $this->stock->receive($item, $qty, $command, [
                    'user' => auth()->user(),
                    'note' => $note ?? ('Réception '.$command->full_number),
                ]);

                StockReceiptLine::query()->create([
                    'b_command_id' => $command->getKey(),
                    'article_id' => $line->id,
                    'stock_item_id' => $item->getKey(),
                    'quantity' => $qty,
                    'user_id' => auth()->id(),
                    'received_at' => now(),
                ]);

                $received[$line->id] = round($already + $qty, 2);
                $written++;
            }

            return $written;
        });
    }
}
