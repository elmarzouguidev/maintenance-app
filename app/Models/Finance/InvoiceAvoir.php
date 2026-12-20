<?php

namespace App\Models\Finance;

use App\Models\Client;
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

class InvoiceAvoir extends Model
{
    use DefaultCompanyTrait;
    // use SoftDeletes;
    use GetModelByUuid;

    use HasFactory;
    use HasSearch;
    use UuidGenerator;

    protected $fillable = ['status', 'type', 'is_send', 'condition_general'];

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_date' => 'date:Y-m-d',
            'invoice_date' => 'date:Y-m-d',
            'is_send' => 'boolean',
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

    public function ticket()
    {
        return $this->belongsTo(Ticket::class)->withDefault();
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function articles()
    {
        return $this->morphMany(Article::class, 'articleable')->orderBy('created_at', 'ASC');
    }

    public function bill()
    {
        return $this->morphOne(Bill::class, 'billable')->withDefault();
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

    public function getUrlAttribute()
    {
        return route('commercial:invoices.single.avoir', $this->uuid);
    }

    public function getEditUrlAttribute()
    {
        return route('commercial:invoices.edit.avoir', $this->uuid);
    }

    public function getUpdateUrlAttribute()
    {
        return route('commercial:invoices.update.avoir', $this->uuid);
    }

    public function getPdfUrlAttribute()
    {
        return route('commercial:invoices.pdf.build.avoir', $this->uuid);
    }

    public function scopeFiltersDateInvoiceAvoir(Builder $query, $from): Builder
    {
        return $query->whereDate('invoice_date', Carbon::createFromFormat('d-m-Y', $from)->format('Y-m-d'));
    }

    public function scopeFiltersClients(Builder $query, $client)
    {
        return $query->where('client_id', $client);
    }

    public function scopeFiltersCompanies(Builder $query, $company)
    {
        // $company = Company::whereUuid($company)->firstOrFail()->id;

        return $query->where('company_id', $company);
    }

    public function scopeFiltersStatus(Builder $query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopeFiltersDate(Builder $query, $from, $to)
    {
        if (isset($from) && isset($to)) {
            $startDate = Carbon::createFromFormat('Y-m-d', $from)->startOfDay();
            $endDate = Carbon::createFromFormat('Y-m-d', $to)->endOfDay();

            return $query->whereBetween('invoice_date', [$startDate, $endDate]);
        }

        return $query;
    }

    public function scopeFiltersPeriods(Builder $query, $period): Builder
    {
        if ($period == 1) {
            return $query->whereBetween(
                'invoice_date',
                [
                    now()->startOfYear()->startOfQuarter(),
                    now()->startOfYear()->endOfQuarter(),
                ]
            );
        }
        if ($period == 2) {
            return $query->whereBetween(
                'invoice_date',
                [
                    now()->startOfYear()->addMonths(3)->startOfQuarter(),
                    now()->startOfYear()->addMonths(3)->endOfQuarter(),
                ]
            );
        }
        if ($period == 3) {
            return $query->whereBetween(
                'invoice_date',
                [
                    now()->startOfYear()->addMonths(6)->startOfQuarter(),
                    now()->startOfYear()->addMonths(6)->endOfQuarter(),
                ]
            );
        }
        if ($period == 4) {
            return $query->whereBetween(
                'invoice_date',
                [
                    now()->startOfYear()->addMonths(9)->startOfQuarter(),
                    now()->startOfYear()->addMonths(9)->endOfQuarter(),
                ]
            );
        }

        return $query;
    }

    public static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if ($model->company->invoicesAvoir->count() <= 0) {
                // dd('OOO empty');
                $number = $model->company?->invoice_avoir_start_number;
            } else {
                // dd('Not empty ooo');
                $number = ($model->company?->invoicesAvoir->max('code') + 1);
            }

            $invoiceCode = str_pad($number, 5, 0, STR_PAD_LEFT);

            $model->code = $invoiceCode;

            $model->full_number = $model->company->prefix_invoice_avoir.$invoiceCode;
        });
    }

    /**
     * The list search (HasSearch): number, invoice number, BC, BL or client.
     *
     * @return list<string>
     */
    protected function searchColumns(): array
    {
        return ['full_number', 'code', 'invoice_number', 'bc_code', 'bl_code', 'client.entreprise'];
    }
}
