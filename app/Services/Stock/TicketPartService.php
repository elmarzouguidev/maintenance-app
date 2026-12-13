<?php

namespace App\Services\Stock;

use App\Models\Stock\StockItem;
use App\Models\Stock\StockItemTicket;
use App\Models\Ticket;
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
 * Estimates and invoices never move stock: a line linked to a stock item only records
 * provenance. Physical consumption happens here, on the repair ticket, in its own transaction.
 *
 * The pivot row (stock_item_ticket) is updated under a lock together with the item movement, so
 * the roll-up and the ledger stay consistent.
 */
class TicketPartService
{
    public function __construct(private StockService $stock) {}

    /**
     * Add (or top up) a requested part on a ticket. No stock movement.
     */
    public function request(Ticket $ticket, StockItem $item, float $quantity, ?string $note = null): StockItemTicket
    {
        $quantity = round($quantity, 2);

        if ($quantity <= 0) {
            throw new \InvalidArgumentException('La quantité demandée doit être strictement positive.');
        }

        return DB::transaction(function () use ($ticket, $item, $quantity, $note): StockItemTicket {
            $row = $this->row($ticket, $item);

            $row->requested_quantity = round((float) $row->requested_quantity + $quantity, 2);
            $row->note = $note ?? $row->note;
            $row->added_by = auth()->id();
            $row->save();

            return $row;
        });
    }

    /**
     * Hold up to $quantity for the ticket (bounded by what is physically available beyond other
     * holds). Returns how much was actually reserved.
     */
    public function reserve(Ticket $ticket, StockItem $item, float $quantity, ?string $note = null): float
    {
        $quantity = round($quantity, 2);

        if ($quantity <= 0) {
            throw new \InvalidArgumentException('La quantité à réserver doit être strictement positive.');
        }

        return DB::transaction(function () use ($ticket, $item, $quantity, $note): float {
            $row = $this->row($ticket, $item);

            // reserveUpTo computes the availability inside its own row lock, so a concurrent
            // reservation cannot over-hold the item between our read and our write.
            $toReserve = $this->stock->reserveUpTo($item, $quantity, $ticket, ['user' => auth()->user(), 'note' => $note]);

            if ($toReserve <= 0) {
                return 0.0;
            }

            $row->reserved_quantity = round((float) $row->reserved_quantity + $toReserve, 2);
            $row->note = $note ?? $row->note;
            $row->added_by = auth()->id();
            $row->save();

            return $toReserve;
        });
    }

    /**
     * Release held quantity for the ticket (no consumption).
     */
    public function release(Ticket $ticket, StockItem $item, float $quantity, ?string $note = null): float
    {
        $quantity = round($quantity, 2);

        if ($quantity <= 0) {
            throw new \InvalidArgumentException('La quantité à libérer doit être strictement positive.');
        }

        return DB::transaction(function () use ($ticket, $item, $quantity, $note): float {
            $row = $this->row($ticket, $item);
            $toRelease = min($quantity, round((float) $row->reserved_quantity, 2));

            if ($toRelease <= 0) {
                return 0.0;
            }

            $this->stock->release($item, $toRelease, $ticket, ['user' => auth()->user(), 'note' => $note]);

            $row->reserved_quantity = round((float) $row->reserved_quantity - $toRelease, 2);
            $row->save();

            return $toRelease;
        });
    }

    /**
     * Actually use $quantity on the repair. Consumes physical stock; if the part was held for the
     * ticket, the hold is released first so the counters stay coherent.
     */
    public function consume(Ticket $ticket, StockItem $item, float $quantity, ?string $note = null): StockItemTicket
    {
        $quantity = round($quantity, 2);

        if ($quantity <= 0) {
            throw new \InvalidArgumentException('La quantité consommée doit être strictement positive.');
        }

        return DB::transaction(function () use ($ticket, $item, $quantity, $note): StockItemTicket {
            $row = $this->row($ticket, $item);

            $release = min($quantity, round((float) $row->reserved_quantity, 2));

            if ($release > 0) {
                $this->stock->release($item, $release, $ticket, ['user' => auth()->user(), 'note' => 'Libération avant consommation']);
                $row->reserved_quantity = round((float) $row->reserved_quantity - $release, 2);
            }

            $this->stock->consume($item, $quantity, $ticket, ['user' => auth()->user(), 'note' => $note]);

            $row->consumed_quantity = round((float) $row->consumed_quantity + $quantity, 2);
            $row->note = $note ?? $row->note;
            $row->added_by = auth()->id();
            $row->save();

            return $row;
        });
    }

    /**
     * Return $quantity of an already consumed part to stock.
     */
    public function returnPart(Ticket $ticket, StockItem $item, float $quantity, ?string $note = null): StockItemTicket
    {
        $quantity = round($quantity, 2);

        if ($quantity <= 0) {
            throw new \InvalidArgumentException('La quantité retournée doit être strictement positive.');
        }

        return DB::transaction(function () use ($ticket, $item, $quantity, $note): StockItemTicket {
            $row = $this->row($ticket, $item);
            $toReturn = min($quantity, round((float) $row->consumed_quantity, 2));

            if ($toReturn <= 0) {
                throw new \InvalidArgumentException('Aucune quantité consommée à retourner pour cette pièce.');
            }

            $this->stock->returnToStock($item, $toReturn, $ticket, ['user' => auth()->user(), 'note' => $note]);

            $row->consumed_quantity = round((float) $row->consumed_quantity - $toReturn, 2);
            $row->returned_quantity = round((float) $row->returned_quantity + $toReturn, 2);
            $row->save();

            return $row;
        });
    }

    /**
     * Remove a requested part that was never reserved or consumed (clean-up of a line).
     */
    public function forget(Ticket $ticket, StockItem $item): void
    {
        DB::transaction(function () use ($ticket, $item): void {
            $row = $this->row($ticket, $item);

            if ((float) $row->reserved_quantity > 0) {
                $this->stock->release($item, (float) $row->reserved_quantity, $ticket, ['user' => auth()->user(), 'note' => 'Retrait de la pièce']);
            }

            if ((float) $row->consumed_quantity > 0) {
                throw new \InvalidArgumentException('Cette pièce a été consommée : retournez-la plutôt que de la retirer.');
            }

            $row->delete();
        });
    }

    /**
     * The pivot row for (ticket, item), created empty when missing and locked for update.
     */
    private function row(Ticket $ticket, StockItem $item): StockItemTicket
    {
        /** @var StockItemTicket $row */
        $row = StockItemTicket::query()
            ->where('ticket_id', $ticket->getKey())
            ->where('stock_item_id', $item->getKey())
            ->lockForUpdate()
            ->first();

        if ($row === null) {
            $row = StockItemTicket::query()->create([
                'ticket_id' => $ticket->getKey(),
                'stock_item_id' => $item->getKey(),
                'added_by' => auth()->id(),
            ]);
        }

        return $row;
    }
}
