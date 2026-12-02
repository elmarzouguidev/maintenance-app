<?php

namespace App\Support;

/**
 * The search typed in a list (?q=): the lists of tickets, invoices, estimates, credit notes,
 * BC, BL and payments, the diagnostic board and the deliveries. Models search with the
 * App\Models\Scopes\HasSearch trait.
 */
class ListSearch
{
    /**
     * The trimmed search; empty when there is none (or when it is not a string).
     */
    public static function term(): string
    {
        $search = request()->query('q');

        return is_string($search) ? trim($search) : '';
    }
}
