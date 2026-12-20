<?php

namespace App\Models\Finance;

use App\Models\Stock\StockItem;
use App\Traits\UuidGenerator;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Article extends Model
{
    use HasFactory;
    use UuidGenerator;

    // use SoftDeletes;

    protected $fillable = [
        'stock_item_id',
        'articleable_id',
        'articleable_type',
        'designation',
        // 'description',
        'quantity',
        'prix_unitaire',
        'montant_ht',
        'remise_fix',
        'remise',
        'taux_remise',
    ];

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'remise_fix' => 'boolean',
            // 'montant_ht' => 'integer',
            // 'prix_unitaire' => 'integer'
        ];
    }

    public function articleable()
    {
        return $this->morphTo();
    }

    /**
     * Optional provenance link to a stock item (nullable; historical lines leave it null). It
     * never affects the line's designation, quantity, price or the document totals.
     */
    public function stockItem()
    {
        return $this->belongsTo(StockItem::class)->withTrashed();
    }

    public function getFormatedMontantHtAttribute()
    {
        return number_format($this->montant_ht, 2);
    }

    public function getFormatedPrixUnitaireAttribute()
    {
        return number_format($this->prix_unitaire, 2);
    }

    public function getFormatedPriceRemiseAttribute()
    {
        return number_format($this->taux_remise, 2);
    }

    /* public function setDescriptionAttribute($value)
     {
         $this->attributes['description'] = nl2br($value);
     }*/

    public function setDesignationAttribute($value)
    {
        $this->attributes['designation'] = nl2br($value);
    }
}
