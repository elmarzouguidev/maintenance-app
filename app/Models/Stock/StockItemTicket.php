<?php

namespace App\Models\Stock;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * The per-ticket roll-up of a stock part: requested / reserved / consumed / returned. Written
 * only through App\Services\Stock\TicketPartService, which also writes the matching
 * stock_movements rows. This table is a convenience view, the ledger stays authoritative.
 */
class StockItemTicket extends Pivot
{
    protected $table = 'stock_item_ticket';

    public $incrementing = true;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requested_quantity' => 'decimal:2',
            'reserved_quantity' => 'decimal:2',
            'consumed_quantity' => 'decimal:2',
            'returned_quantity' => 'decimal:2',
        ];
    }

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    public function item()
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id')->withTrashed();
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by')->withDefault();
    }

    /**
     * Quantity still held for this ticket (reserved, neither consumed nor released).
     */
    public function outstandingReserved(): float
    {
        return round((float) $this->reserved_quantity, 2);
    }
}
