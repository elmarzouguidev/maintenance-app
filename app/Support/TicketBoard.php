<?php

namespace App\Support;

use App\Models\Ticket;
use Illuminate\Database\Eloquent\Builder;

/**
 * A ticket list split into steps, one ticket status each, shown one step at a time with the
 * count of every step: the diagnostic board (DiagnosticBoard) and the tickets to deliver
 * (DeliveryBoard). The steps are shown by x-tickets.step-cards.
 */
class TicketBoard
{
    /**
     * The search typed in the board (?q=), trimmed; empty when there is none.
     */
    public static function search(): string
    {
        $search = request()->query('q');

        return is_string($search) ? trim($search) : '';
    }

    /**
     * Narrows $tickets by the search (Ticket::scopeSearch), counts them per step and picks the
     * selected step: ?etape=, else the first step with tickets, else the first step. The caller
     * then lists the selected step's tickets from $tickets.
     *
     * @template TStep of array{key: string, status: int}
     *
     * @param  Builder<Ticket>  $tickets
     * @param  list<TStep>  $steps
     * @return array{search: string, steps: list<TStep>, step: TStep}
     */
    public static function resolve(Builder $tickets, array $steps): array
    {
        $search = self::search();
        $tickets->search($search);

        $counts = (clone $tickets)->toBase()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $steps = collect($steps)->map(fn (array $step): array => [...$step, 'count' => (int) ($counts[$step['status']] ?? 0)]);
        $step = $steps->firstWhere('key', request()->query('etape'))
            ?? $steps->first(fn (array $step): bool => $step['count'] > 0)
            ?? $steps->first();

        return ['search' => $search, 'steps' => $steps->all(), 'step' => $step];
    }
}
