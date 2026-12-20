<?php

namespace App\Models\Stock;

use App\Models\Scopes\HasSearch;
use App\Traits\GetModelByUuid;
use App\Traits\UuidGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * A stock category (spare parts, consumables, ...). Separate from the customer Category model on
 * purpose: stock taxonomy must not mix with the client segmentation.
 */
class StockCategory extends Model
{
    use GetModelByUuid;
    use HasFactory;
    use HasSearch;
    use SoftDeletes;
    use UuidGenerator;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    public function items()
    {
        return $this->hasMany(StockItem::class);
    }

    public function getEditUrlAttribute(): string
    {
        return route('admin:stock:categories.edit', $this->uuid);
    }

    /**
     * The categories list: optional search on the name, active first, alphabetical.
     */
    public function scopeListing(Builder $query, string $search = ''): void
    {
        $query->search($search)->orderByDesc('active')->orderBy('name');
    }

    /**
     * @return list<string>
     */
    protected function searchColumns(): array
    {
        return ['name', 'slug'];
    }

    public static function booted(): void
    {
        static::saving(function (self $category): void {
            if (blank($category->slug)) {
                $category->slug = Str::slug($category->name);
            }
        });
    }
}
