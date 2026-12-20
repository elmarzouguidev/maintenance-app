<?php

namespace App\Services\Stock;

use App\Models\Stock\StockItem;
use App\Models\Stock\StockItemTicket;
use App\Models\Ticket;
use App\Support\Stock\Quantity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Repair-ticket part lifecycle. A part goes:
 *
 *   request  -> requested_quantity (no stock change)
 *   reserve  -> reserved_quantity += q   and a Reservation ledger row (hold only)
 *   release  -> reserved_quantity -= q   and a ReservationRelease ledger row
 *   consume  -> consumed_quantity += q   and a Consumption ledger row (physical -q);
 *               reserved_quantity -= q if the part was held
 *   return   -> consumed_quantity -= q, returned_quantity += q, and a Return ledger row (physical +q)
 *
 * Quantities use exact fixed-point decimals (App\Support\Stock\Quantity).
 *
 * Lock order (avoids deadlock with StockService): the ITEM row is locked first (through the stock
 * operation), then the ticket PIVOT row. The first-time pivot insert is race-safe: if two requests
 * insert the same (ticket, item) row, the unique constraint makes the loser retry and read the
 * winner's row instead of failing.
 *
 * Estimates and invoices never move stock: a line linked to a stock item only records provenance.
 */
class TicketPartService
{
    public function __construct(private StockService $stock) {}

    public function request(Ticket $ticket, StockItem $item, float|int|string $quantity, ?string $note = null): StockItemTicket
    {
        $qty = Quantity::of($quantity);

        if (! Quantity::isPositive($qty)) {
            throw new \InvalidArgumentException('La quantité demandée doit être strictement positive.');
        }

        return DB::transaction(function () use ($ticket, $item, $qty, $note): StockItemTicket {
            $row = $this->row($ticket, $item);

            $row->requested_quantity = Quantity::add($row->requested_quantity, $qty);
            $row->note = $note ?? $row->note;
            $row->added_by = auth()->id();
            $row->save();

            return $row;
        });
    }

    /**
     * Hold up to $quantity for the ticket (bounded by what is physically available beyond other
     * holds). Returns the amount actually reserved (scale-2 string, "0.00" when nothing).
     */
    public function reserve(Ticket $ticket, StockItem $item, float|int|string $quantity, ?string $note = null): string
    {
        $qty = Quantity::of($quantity);

        if (! Quantity::isPositive($qty)) {
            throw new \InvalidArgumentException('La quantité à réserver doit être strictement positive.');
        }

        return DB::transaction(function () use ($ticket, $item, $qty, $note): string {
            // Item lock first (inside reserveUpTo), then pivot, for a consistent lock order.
            $toReserve = $this->stock->reserveUpTo($item, $qty, $ticket, ['user' => auth()->user(), 'note' => $note]);

            if (! Quantity::isPositive($toReserve)) {
                return Quantity::of(0);
            }

            $row = $this->row($ticket, $item);
            $row->reserved_quantity = Quantity::add($row->reserved_quantity, $toReserve);
            $row->note = $note ?? $row->note;
            $row->added_by = auth()->id();
            $row->save();

            return $toReserve;
        });
    }

    /**
     * Release held quantity for the ticket (no consumption). Returns the amount released.
     */
    public function release(Ticket $ticket, StockItem $item, float|int|string $quantity, ?string $note = null): string
    {
        $qty = Quantity::of($quantity);

        if (! Quantity::isPositive($qty)) {
            throw new \InvalidArgumentException('La quantité à libérer doit être strictement positive.');
        }

        return DB::transaction(function () use ($ticket, $item, $qty, $note): string {
            $row = $this->row($ticket, $item);
            $toRelease = Quantity::min($qty, Quantity::max($row->reserved_quantity, '0'));

            if (! Quantity::isPositive($toRelease)) {
                return Quantity::of(0);
            }

            $this->stock->release($item, $toRelease, $ticket, ['user' => auth()->user(), 'note' => $note]);

            $row->reserved_quantity = Quantity::sub($row->reserved_quantity, $toRelease);
            $row->save();

            return $toRelease;
        });
    }

    /**
     * Actually use $quantity on the repair. Consumes physical stock; if the part was held for the
     * ticket, the hold is released first so the counters stay coherent.
     */
    public function consume(Ticket $ticket, StockItem $item, float|int|string $quantity, ?string $note = null): StockItemTicket
    {
        $qty = Quantity::of($quantity);

        if (! Quantity::isPositive($qty)) {
            throw new \InvalidArgumentException('La quantité consommée doit être strictement positive.');
        }

        return DB::transaction(function () use ($ticket, $item, $qty, $note): StockItemTicket {
            $row = $this->row($ticket, $item);

            $release = Quantity::min($qty, Quantity::max($row->reserved_quantity, '0'));

            if (Quantity::isPositive($release)) {
                $this->stock->release($item, $release, $ticket, ['user' => auth()->user(), 'note' => 'Libération avant consommation']);
                $row->reserved_quantity = Quantity::sub($row->reserved_quantity, $release);
            }

            $this->stock->consume($item, $qty, $ticket, ['user' => auth()->user(), 'note' => $note]);

            $row->consumed_quantity = Quantity::add($row->consumed_quantity, $qty);
            $row->note = $note ?? $row->note;
            $row->added_by = auth()->id();
            $row->save();

            return $row;
        });
    }

    /**
     * Return $quantity of an already consumed part to stock.
     */
    public function returnPart(Ticket $ticket, StockItem $item, float|int|string $quantity, ?string $note = null): StockItemTicket
    {
        $qty = Quantity::of($quantity);

        if (! Quantity::isPositive($qty)) {
            throw new \InvalidArgumentException('La quantité retournée doit être strictement positive.');
        }

        return DB::transaction(function () use ($ticket, $item, $qty, $note): StockItemTicket {
            $row = $this->row($ticket, $item);
            $toReturn = Quantity::min($qty, Quantity::max($row->consumed_quantity, '0'));

            if (! Quantity::isPositive($toReturn)) {
                throw new \InvalidArgumentException('Aucune quantité consommée à retourner pour cette pièce.');
            }

            $this->stock->returnToStock($item, $toReturn, $ticket, ['user' => auth()->user(), 'note' => $note]);

            $row->consumed_quantity = Quantity::sub($row->consumed_quantity, $toReturn);
            $row->returned_quantity = Quantity::add($row->returned_quantity, $toReturn);
            $row->save();

            return $row;
        });
    }

    /**
     * Remove a requested part that was never consumed (clean-up of a line). Releases any hold.
     */
    public function forget(Ticket $ticket, StockItem $item): void
    {
        DB::transaction(function () use ($ticket, $item): void {
            $row = $this->row($ticket, $item);

            if (Quantity::isPositive($row->reserved_quantity)) {
                $this->stock->release($item, $row->reserved_quantity, $ticket, ['user' => auth()->user(), 'note' => 'Retrait de la pièce']);
            }

            if (Quantity::isPositive($row->consumed_quantity)) {
                throw new \InvalidArgumentException('Cette pièce a été consommée : retournez-la plutôt que de la retirer.');
            }

            $row->delete();
        });
    }

    /**
     * The pivot row for (ticket, item), created empty when missing and locked for update.
     *
     * Race-safe first insert: if another request created the row between our SELECT and our INSERT,
     * the unique (ticket_id, stock_item_id) constraint raises a unique violation; we then re-select
     * (now present) and lock it. Unrelated database exceptions are not swallowed.
     */
    private function row(Ticket $ticket, StockItem $item): StockItemTicket
    {
        /** @var StockItemTicket|null $row */
        $row = StockItemTicket::query()
            ->where('ticket_id', $ticket->getKey())
            ->where('stock_item_id', $item->getKey())
            ->lockForUpdate()
            ->first();

        if ($row !== null) {
            return $row;
        }

        try {
            return StockItemTicket::query()->create([
                'ticket_id' => $ticket->getKey(),
                'stock_item_id' => $item->getKey(),
                'added_by' => auth()->id(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Lost the first-insert race: the other transaction created it. Read it back.
            /** @var StockItemTicket $existing */
            $existing = StockItemTicket::query()
                ->where('ticket_id', $ticket->getKey())
                ->where('stock_item_id', $item->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            return $existing;
        }
    }
}
