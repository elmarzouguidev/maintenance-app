<?php

namespace App\Models\Finance;

use App\Models\Client;
use App\Models\Scopes\EstimateScopes;
use App\Models\Scopes\HasSearch;
use App\Models\Ticket;
use App\Models\Utilities\History;
use App\Scopes\DefaultCompanyTrait;
use App\Traits\GetModelByUuid;
use App\Traits\UuidGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Estimate extends Model
{
    use DefaultCompanyTrait;
    // use SoftDeletes;

    use EstimateScopes;
    use GetModelByUuid;
    use HasFactory;
    use HasSearch;
    use UuidGenerator;

    protected $fillable = [
        'is_invoiced',
        'code',
        'full_number',
        'price_ht',
        'price_total',
        'price_tva',
        'ht_price_remise',
        'status',
        'estimate_date',
        'due_date',
        'payment_mode',
        'invoice_id',
        'client_id',
        'company_id',
        'is_send',
        'active',
        'condition_general',
    ];

    protected $with = [];

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_send' => 'boolean',
            'due_date' => 'date:Y-m-d',
            'estimate_date' => 'date:Y-m-d',
            'has_header' => 'boolean',
        ];
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function tickets()
    {
        return $this->belongsToMany(Ticket::class, 'ticket_estimate', 'estimate_id', 'ticket_id');
    }

    public function company()
    {
        return $this->belongsTo(Company::class)->withDefault();
    }

    public function articles()
    {
        return $this->morphMany(Article::class, 'articleable')->orderBy('created_at', 'ASC');
    }

    public function histories()
    {
        return $this->morphMany(History::class, 'historyable')->orderBy('created_at', 'ASC');
    }

    public function setConditionGeneralAttribute($value)
    {
        $this->attributes['condition_general'] = nl2br($value);
    }

    public function getConditionAttribute()
    {
        // dd($this->condition_general);
        return str_replace('<br />', "\n", $this->attributes['condition_general']);
    }

    public function getFormatedPriceHtAttribute()
    {
        return number_format($this->price_ht, 2);
    }

    public function getFormatedPriceTotalAttribute()
    {
        return number_format($this->price_total, 2);
    }

    public function getFormatedTotalTvaAttribute()
    {
        return number_format($this->price_tva, 2);
    }

    public function getFormatedTotalRemiseAttribute()
    {
        $remise = $this->articles->sum('taux_remise');

        return number_format($remise, 2);
    }

    public function getFormatedHtPriceRemiseAttribute()
    {
        return number_format($this->ht_price_remise, 2);
    }

    public function getUrlAttribute()
    {
        return route('commercial:estimates.single', $this->uuid);
    }

    public function getEditUrlAttribute()
    {
        return route('commercial:estimates.edit', $this->uuid);
    }

    public function getUpdateUrlAttribute()
    {
        return route('commercial:estimates.update', $this->uuid);
    }

    public function getCreateInvoiceUrlAttribute()
    {
        return route('commercial:estimates.create.invoice', $this->uuid);
    }

    public function getInvoiceUrlAttribute()
    {
        return route('commercial:invoices.single', optional($this->invoice)->uuid);
    }

    public function getPdfUrlAttribute()
    {
        return route('public.show.estimate', ['estimate' => $this->uuid, 'logo' => optional($this->company)->logo]);
    }

    public function getIsPublishedAttribute(): bool
    {
        return $this->published_at->lessThanOrEqualTo(Carbon::now());
    }

    public function getFullDateAttribute()
    {
        $date = Carbon::createFromFormat('Y-m-d H:i:s', $this->created_at);

        return $date->translatedFormat('d').' '.$date->translatedFormat('F').' '.$date->translatedFormat('Y');
    }

    public function scopeFiltersCompanies(Builder $query, $company)
    {
        // $company = Company::whereUuid($company)->firstOrFail()->id;

        return $query->where('company_id', $company);
    }

    public function scopeFiltersPeriods(Builder $query, $period): Builder
    {
        // dd($period);
        if ($period == 1) {
            return $query->whereBetween(
                'estimate_date',
                [
                    now()->startOfYear()->startOfQuarter(),
                    now()->startOfYear()->endOfQuarter(),
                ]
            );
        }
        if ($period == 2) {
            return $query->whereBetween(
                'estimate_date',
                [
                    now()->startOfYear()->addMonths(3)->startOfQuarter(),
                    now()->startOfYear()->addMonths(3)->endOfQuarter(),
                ]
            );
        }
        if ($period == 3) {
            return $query->whereBetween(
                'estimate_date',
                [
                    now()->startOfYear()->addMonths(6)->startOfQuarter(),
                    now()->startOfYear()->addMonths(6)->endOfQuarter(),
                ]
            );
        }
        if ($period == 4) {
            return $query->whereBetween(
                'estimate_date',
                [
                    now()->startOfYear()->addMonths(9)->startOfQuarter(),
                    now()->startOfYear()->addMonths(9)->endOfQuarter(),
                ]
            );
        }
    }

    public function scopeFiltersDate(Builder $query, $from, $to): Builder
    {
        $startDate = Carbon::createFromFormat('Y-m-d', $from)->startOfDay();

        $endDate = Carbon::createFromFormat('Y-m-d', $to)->endOfDay();

        return $query->whereBetween('estimate_date', [$startDate, $endDate]);
    }

    public function scopeDashboard(Builder $query)
    {
        return $query->select(['id', 'uuid', 'full_number', 'price_ht', 'price_tva', 'price_total', 'is_invoiced', 'due_date', 'estimate_date', 'created_at']);
    }

    public function scopeEstimatesNotsend($query)
    {
        return $query->whereIsSend(false)->count();
    }

    public static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if ($model->company->estimates->count() <= 0) {
                // dd('OOO empty');
                $number = $model->company?->estimate_start_number;
            } else {
                // dd('Not empty ooo');
                $number = ($model->company?->estimates->max('code') + 1);
            }

            // dd($number);
            $estimateCode = str_pad($number, 5, 0, STR_PAD_LEFT);

            $model->code = $estimateCode;

            $model->full_number = $model->company?->prefix_estimate.$estimateCode;
        });
    }

    /**
     * The list search (HasSearch): number, client or ticket.
     *
     * @return list<string>
     */
    protected function searchColumns(): array
    {
        return ['full_number', 'code', 'client.entreprise', 'tickets.code'];
    }
}
