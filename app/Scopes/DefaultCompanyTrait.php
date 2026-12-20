<?php

namespace App\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Scope;

trait DefaultCompanyTrait
{
    /**
     * Scope a query to only include popular users.
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeDefaultCompany($query)
    {
        return $query->where('company_id', 1);
    }
}
