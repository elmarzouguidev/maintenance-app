<?php

namespace App\Models\Stock;

use App\Models\Finance\BCommand;
use App\Models\User;
use App\Traits\GetModelByUuid;
use App\Traits\UuidGenerator;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One received quantity of a purchase-order line. Append-only audit used to compute what is left
 * to receive; the physical stock increase lives in stock_movements.
 */
class StockReceiptLine extends Model
{
    use GetModelByUuid;
    use HasFactory;
    use UuidGenerator;

    protected $fillable = [
        'b_command_id',
        'article_id',
        'stock_item_id',
        'quantity',
        'ordered_quantity',
        'user_id',
        'received_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'ordered_quantity' => 'decimal:2',
            'received_at' => 'datetime',
        ];
    }

    public function command()
    {
        return $this->belongsTo(BCommand::class, 'b_command_id');
    }

    public function item()
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id')->withTrashed();
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withDefault();
    }
}
