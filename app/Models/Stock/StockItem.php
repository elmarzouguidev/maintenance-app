<?php

namespace App\Models\Stock;

use App\Models\Finance\Provider;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Stock\Quantity;
use App\Traits\GetModelByUuid;
use App\Traits\UuidGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A stock item (spare part or product). quantity and reserved_quantity are a read model of the
 * stock_movements ledger; only App\Services\Stock\StockService writes them, inside a row lock.
 * Never trust a quantity posted by a browser: the service recomputes from the ledger.
 */
class StockItem extends Model implements HasMedia
{
    use GetModelByUuid;
    use HasFactory;
    use InteractsWithMedia;
    use SoftDeletes;
    use UuidGenerator;

    public const PHOTO_COLLECTION = 'stock-item-photos';

    protected $fillable = [
        'reference',
        'barcode',
        'name',
        'description',
        'stock_category_id',
        'provider_id',
        'unit',
        'purchase_price',
        'quantity',
        'reserved_quantity',
        'active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2',
            'quantity' => 'decimal:2',
            'reserved_quantity' => 'decimal:2',
            'active' => 'boolean',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::PHOTO_COLLECTION)
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->performOnCollections(self::PHOTO_COLLECTION)
            ->width(400)
            ->height(400)
            ->sharpen(10)
            ->nonOptimized()
            ->nonQueued();
    }

    public function category()
    {
        return $this->belongsTo(StockCategory::class, 'stock_category_id')->withDefault();
    }

    public function provider()
    {
        return $this->belongsTo(Provider::class)->withDefault();
    }

    public function movements()
    {
        return $this->hasMany(StockMovement::class)->latest('occurred_at')->latest('id');
    }

    public function tickets()
    {
        return $this->belongsToMany(Ticket::class, 'stock_item_ticket')
            ->withPivot(['requested_quantity', 'reserved_quantity', 'consumed_quantity', 'returned_quantity', 'note', 'added_by'])
            ->withTimestamps();
    }

    /**
     * Quantity not currently held by a reservation: the figure a new consumption may use.
     * Returned as an exact scale-2 decimal string (see App\Support\Stock\Quantity).
     */
    public function availableQuantity(): string
    {
        return Quantity::sub($this->quantity, $this->reserved_quantity);
    }

    public function isOutOfStock(): bool
    {
        return (float) $this->quantity <= 0;
    }

    public function getEditUrlAttribute(): string
    {
        return route('admin:stock:items.edit', $this->uuid);
    }

    public function getUrlAttribute(): string
    {
        return route('admin:stock:items.show', $this->uuid);
    }

    /**
     * The items list: search on reference/name/barcode and optional filters (category, state),
     * alphabetical.
     */
    public function scopeListing(Builder $query, string $search = ''): void
    {
        $query->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
            foreach (['reference', 'name', 'barcode'] as $column) {
                $query->orWhere($column, 'like', '%'.$search.'%');
            }
        }))->orderBy('name');
    }

    public function scopeOutOfStock(Builder $query): void
    {
        $query->where('quantity', '<=', 0);
    }

    public static function booted(): void
    {
        static::saving(function (self $item): void {
            if (blank($item->reference)) {
                $item->reference = self::nextReference();
            }
        });
    }

    /**
     * A stable, human reference: ART-00001 based on the max numeric id. Only assigned when the
     * user leaves the reference empty.
     */
    public static function nextReference(): string
    {
        $next = (int) (self::withTrashed()->max('id') ?? 0) + 1;

        return 'ART-'.str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}
