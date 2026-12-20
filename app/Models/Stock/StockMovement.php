<?php

namespace App\Models\Stock;

use App\Constants\StockMovementType;
use App\Models\User;
use App\Traits\GetModelByUuid;
use App\Traits\UuidGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One row of the stock ledger. Append-only: the model exposes no update path, and the service
 * only ever inserts. A mistake is fixed by writing an opposite correction movement.
 *
 * `quantity` is a positive magnitude; `direction` (in/out) decides the sign; `is_reservation`
 * moves the held (reserved) counter instead of the physical counter.
 */
class StockMovement extends Model
{
    use GetModelByUuid;
    use HasFactory;
    use UuidGenerator;

    public const IN = 'in';

    public const OUT = 'out';

    protected $fillable = [
        'stock_item_id',
        'type',
        'direction',
        'quantity',
        'is_reservation',
        'source_type',
        'source_id',
        'note',
        'user_id',
        'occurred_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'quantity' => 'decimal:2',
            'is_reservation' => 'boolean',
            'occurred_at' => 'datetime',
        ];
    }

    public function item()
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id')->withTrashed();
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withDefault();
    }

    public function source()
    {
        return $this->morphTo();
    }

    public function isIncoming(): bool
    {
        return $this->direction === self::IN;
    }

    /**
     * Signed effect on the physical quantity (+in / -out); reservations excluded.
     */
    public function physicalDelta(): float
    {
        if ($this->is_reservation) {
            return 0.0;
        }

        return $this->isIncoming() ? (float) $this->quantity : -1 * (float) $this->quantity;
    }

    /**
     * Signed effect on the reserved (held) quantity.
     */
    public function reservedDelta(): float
    {
        if (! $this->is_reservation) {
            return 0.0;
        }

        return $this->isIncoming() ? (float) $this->quantity : -1 * (float) $this->quantity;
    }

    /**
     * The movement list: search by item reference/name or note, optional filters handled by the
     * controller, newest first.
     */
    public function scopeListing(Builder $query, string $search = ''): void
    {
        $query->with(['item:id,uuid,reference,name', 'user:id,nom,prenom'])
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('note', 'like', '%'.$search.'%')
                    ->orWhereHas('item', fn (Builder $item) => $item->where('reference', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%'));
            }))
            ->latest('occurred_at')
            ->latest('id');
    }
}
