<?php

namespace App\Support;

use App\Constants\Status;
use App\Models\TechnicianCapacity;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Technician planning: active technicians with their open assigned tickets. The overview
 * (counts, charge, overdue counts and balancing suggestions) reads only the ticket rows and a
 * light projection of the status history; the ticket board itself is paginated and loads the
 * full status history only for the tickets on the current page (repair time and expected
 * delivery date).
 */
class TicketPlanning
{
    public const TICKETS_PER_PAGE = 12;

    /**
     * Default weekly capacity of a technician when no capacity row overrides it (40 hours).
     */
    public const DEFAULT_WEEKLY_MINUTES = 2400;

    /**
     * Statuses that still occupy a technician: delivered (LIVRE), returned (RETOUR_*) and
     * closed tickets are left out of the planning.
     *
     * @var list<int>
     */
    public const ACTIVE_STATUSES = [
        Status::NON_TRAITE,
        Status::EN_COURS_DE_DIAGNOSTIC,
        Status::EN_COURS_DE_REPARATION,
        Status::EN_ATTENTE_DE_DEVIS,
        Status::EN_ATTENTE_DE_BON_DE_COMMAND,
        Status::DEVIS_CONFIRME,
        Status::A_REPARER,
        Status::PRET_A_ETRE_LIVRE,
        Status::PRET_A_ETRE_FACTURE,
    ];

    /**
     * @return array{
     *     technicians: list<array{user: User, count: int, overdue_count: int, charge_minutes: int, weekly_minutes: int, load: string, load_label: string}>,
     *     summary: array{tickets_count: int, technicians_count: int, overdue_count: int, charge_minutes: int},
     *     suggestions: list<array{ticket: Ticket, from: User, to: User, ticket_minutes: int, from_before: int, to_before: int, from_after: int, to_after: int}>,
     *     tickets: LengthAwarePaginator<int, array{ticket: Ticket, repair_minutes: int, workload_minutes: int, expected_delivery_at: ?CarbonInterface, overdue: bool}>,
     *     groups: list<array{user: User, count: int, overdue_count: int, charge_minutes: int, weekly_minutes: int, load: string, load_label: string, tickets: list<array{ticket: Ticket, repair_minutes: int, workload_minutes: int, expected_delivery_at: ?CarbonInterface, overdue: bool}>}>,
     *     selected_technician: ?User
     * }
     */
    public static function make(?CarbonInterface $now = null, ?int $technicianId = null, int $page = 1): array
    {
        $now ??= Carbon::now();
        $page = max(1, $page);

        $technicians = User::permission('ticket.work')
            ->where('active', true)
            ->orderBy('nom')
            ->orderBy('prenom')
            ->get(['id', 'nom', 'prenom']);

        $selectedTechnician = $technicianId !== null
            ? $technicians->firstWhere('id', $technicianId)
            : null;
        $technicianIds = $technicians->pluck('id')->all();
        $thresholds = TicketSla::thresholds();
        $capacities = $technicianIds === []
            ? collect()
            : TechnicianCapacity::query()
                ->whereIn('user_id', $technicianIds)
                ->pluck('weekly_minutes', 'user_id');

        $overviewTickets = $technicianIds === []
            ? collect()
            : Ticket::query()
                ->whereIn('user_id', $technicianIds)
                ->whereIn('status', self::ACTIVE_STATUSES)
                ->orderBy('id')
                ->get(['id', 'uuid', 'code', 'client_id', 'user_id', 'status', 'created_at']);

        $overdueByTechnician = self::overdueCountsByTechnician($overviewTickets, $thresholds, $now);
        $ticketsByTechnician = $overviewTickets->groupBy('user_id');

        $rows = [];
        $totalTickets = 0;
        $totalOverdue = 0;
        $totalCharge = 0;

        foreach ($technicians as $technician) {
            $technicianTickets = $ticketsByTechnician->get($technician->id, collect());
            $charge = 0;

            foreach ($technicianTickets as $ticket) {
                $charge += ($thresholds[(int) $ticket->status] ?? 0) * 60;
            }

            $overdue = $overdueByTechnician[$technician->id] ?? 0;
            $count = $technicianTickets->count();

            $rows[] = [
                'user' => $technician,
                'count' => $count,
                'overdue_count' => $overdue,
                'charge_minutes' => $charge,
                'weekly_minutes' => max(0, (int) $capacities->get($technician->id, self::DEFAULT_WEEKLY_MINUTES)),
                'load' => 'balanced',
                'load_label' => 'Équilibré',
            ];

            $totalTickets += $count;
            $totalOverdue += $overdue;
            $totalCharge += $charge;
        }

        $totalWeight = array_sum(array_column($rows, 'weekly_minutes'));
        $equalWeights = $totalWeight <= 0;
        $weights = [];
        $effectiveTotalWeight = 0;

        foreach ($rows as $index => $row) {
            $weights[$index] = $equalWeights ? 1 : $row['weekly_minutes'];
            $effectiveTotalWeight += $weights[$index];
        }

        $unitShare = $effectiveTotalWeight > 0 ? $totalCharge / $effectiveTotalWeight : 0;

        foreach ($rows as $index => $row) {
            $expected = $unitShare * $weights[$index];

            if ($unitShare <= 0 || $row['charge_minutes'] <= 0) {
                $rows[$index]['load'] = 'low';
                $rows[$index]['load_label'] = 'Disponible';

                continue;
            }

            if ($row['charge_minutes'] > $expected * 1.25) {
                $rows[$index]['load'] = 'high';
                $rows[$index]['load_label'] = 'Surchargé';

                continue;
            }

            if ($row['charge_minutes'] < $expected * 0.75) {
                $rows[$index]['load'] = 'low';
                $rows[$index]['load_label'] = 'Disponible';
            }
        }

        $tickets = self::paginateTickets($technicianIds, $selectedTechnician, $now, $page);
        $suggestions = self::suggestions($rows, $ticketsByTechnician, $thresholds);

        if ($suggestions !== []) {
            $overviewTickets
                ->whereIn('id', collect($suggestions)->pluck('ticket.id')->all())
                ->load('client:id,entreprise');
        }

        return [
            'technicians' => $rows,
            'summary' => [
                'tickets_count' => $totalTickets,
                'technicians_count' => count($rows),
                'overdue_count' => $totalOverdue,
                'charge_minutes' => $totalCharge,
            ],
            'suggestions' => $suggestions,
            'tickets' => $tickets,
            'groups' => self::groupsForPage($rows, $tickets->items()),
            'selected_technician' => $selectedTechnician,
        ];
    }

    /**
     * Overdue counts per technician from a light projection of the status history, mirroring
     * TicketSla::current() without hydrating every ticket's full Eloquent history.
     *
     * @param  Collection<int, Ticket>  $tickets
     * @param  array<int, int>  $thresholds
     * @return array<int, int>
     */
    private static function overdueCountsByTechnician(Collection $tickets, array $thresholds, CarbonInterface $now): array
    {
        if ($tickets->isEmpty() || $thresholds === []) {
            return [];
        }

        $historyByTicket = DB::table('ticket_status')
            ->whereIn('ticket_id', $tickets->pluck('id')->all())
            ->orderBy('ticket_id')
            ->orderBy('id')
            ->get(['ticket_id', 'status_id', 'start_at', 'created_at'])
            ->groupBy('ticket_id');

        $counts = [];

        foreach ($tickets as $ticket) {
            $status = (int) $ticket->status;
            $threshold = $thresholds[$status] ?? null;

            if ($threshold === null) {
                continue;
            }

            $startedAt = self::stageStartedAt($ticket, $historyByTicket->get($ticket->id, collect()), $now);
            $elapsed = max(0, intdiv($now->getTimestamp() - $startedAt->getTimestamp(), 60));

            if ($elapsed > $threshold * 60) {
                $counts[(int) $ticket->user_id] = ($counts[(int) $ticket->user_id] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * Mirrors TicketSla::startedAt() on the light history projection rows.
     *
     * @param  Collection<int, object>  $history
     */
    private static function stageStartedAt(Ticket $ticket, Collection $history, CarbonInterface $now): CarbonInterface
    {
        $currentStatus = (int) $ticket->status;
        $startedAt = null;

        foreach ($history as $row) {
            if ((int) $row->status_id === $currentStatus) {
                $startedAt ??= self::historyTimestamp($row);
            } else {
                $startedAt = null;
            }
        }

        if ($startedAt !== null) {
            return $startedAt;
        }

        $last = $history->last();

        return ($last ? self::historyTimestamp($last) : null)
            ?? self::toCarbon($ticket->created_at)
            ?? $now;
    }

    private static function historyTimestamp(object $row): ?CarbonInterface
    {
        return self::toCarbon($row->start_at ?? null) ?? self::toCarbon($row->created_at ?? null);
    }

    private static function toCarbon(mixed $value): ?CarbonInterface
    {
        if ($value instanceof CarbonInterface) {
            return $value;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value);
        }

        if (is_string($value) && $value !== '') {
            return Carbon::parse($value);
        }

        return null;
    }

    /**
     * @param  list<int>  $technicianIds
     * @return LengthAwarePaginator<int, array{ticket: Ticket, repair_minutes: int, workload_minutes: int, expected_delivery_at: ?CarbonInterface, overdue: bool}>
     */
    private static function paginateTickets(array $technicianIds, ?User $selectedTechnician, CarbonInterface $now, int $page): LengthAwarePaginator
    {
        $tickets = Ticket::query()
            ->select('tickets.*')
            ->join('users', 'users.id', '=', 'tickets.user_id')
            ->whereIn('tickets.status', self::ACTIVE_STATUSES)
            ->whereIn('tickets.user_id', $technicianIds === [] ? [0] : $technicianIds)
            ->when($selectedTechnician !== null, fn (Builder $query) => $query->where('tickets.user_id', $selectedTechnician->id))
            ->with([
                'client:id,entreprise',
                'statuses' => fn ($statuses) => $statuses->orderByPivot('id'),
            ])
            ->orderBy('users.nom')
            ->orderBy('users.prenom')
            ->orderBy('tickets.id')
            ->paginate(self::TICKETS_PER_PAGE, ['*'], 'page', $page)
            ->withQueryString();

        $tickets->setCollection(
            $tickets->getCollection()->map(fn (Ticket $ticket): array => self::planTicket($ticket, $now))
        );

        return $tickets;
    }

    /**
     * @param  list<array{user: User, count: int, overdue_count: int, charge_minutes: int, weekly_minutes: int, load: string, load_label: string}>  $rows
     * @param  list<array{ticket: Ticket, repair_minutes: int, workload_minutes: int, expected_delivery_at: ?CarbonInterface, overdue: bool}>  $plans
     * @return list<array{user: User, count: int, overdue_count: int, charge_minutes: int, weekly_minutes: int, load: string, load_label: string, tickets: list<array{ticket: Ticket, repair_minutes: int, workload_minutes: int, expected_delivery_at: ?CarbonInterface, overdue: bool}>}>
     */
    private static function groupsForPage(array $rows, array $plans): array
    {
        $plansByTechnician = [];

        foreach ($plans as $plan) {
            $plansByTechnician[(int) $plan['ticket']->user_id][] = $plan;
        }

        $groups = [];

        foreach ($rows as $row) {
            $technicianPlans = $plansByTechnician[$row['user']->id] ?? [];

            if ($technicianPlans === []) {
                continue;
            }

            $groups[] = [...$row, 'tickets' => $technicianPlans];
        }

        return $groups;
    }

    /**
     * @return array{ticket: Ticket, repair_minutes: int, workload_minutes: int, expected_delivery_at: ?CarbonInterface, overdue: bool}
     */
    private static function planTicket(Ticket $ticket, CarbonInterface $now): array
    {
        $sla = TicketSla::current($ticket, $now);
        $thresholdMinutes = $sla['threshold_minutes'] ?? null;

        $expectedDeliveryAt = $sla !== null && $thresholdMinutes !== null
            ? Carbon::instance($sla['started_at'])->addMinutes($thresholdMinutes)
            : null;

        return [
            'ticket' => $ticket,
            'repair_minutes' => self::repairMinutes($ticket, $now),
            'workload_minutes' => $thresholdMinutes ?? 0,
            'expected_delivery_at' => $expectedDeliveryAt,
            'overdue' => $sla['overdue'] ?? false,
        ];
    }

    private static function repairMinutes(Ticket $ticket, CarbonInterface $now): int
    {
        $history = TicketSla::history($ticket);
        $durations = TicketSla::durations($ticket, $now);
        $minutes = 0;

        foreach ($history as $status) {
            if ((int) $status->id !== Status::EN_COURS_DE_REPARATION) {
                continue;
            }

            $pivotId = (int) $status->pivot->id;
            $minutes += $durations[$pivotId]['minutes'] ?? 0;
        }

        return $minutes;
    }

    /**
     * Up to three transfers from the busiest to the least-loaded technician, compared by
     * weekly capacity (a zero weight makes a technician unavailable as a target; when every
     * capacity is zero, equal weights are used). Each transfer must lower the highest load
     * ratio, choosing the ticket that leaves the smallest peak; a technician is skipped once
     * their ticket has been suggested, so the same ticket is never moved twice.
     *
     * @param  list<array{user: User, count: int, overdue_count: int, charge_minutes: int, weekly_minutes: int, load: string, load_label: string}>  $rows
     * @param  Collection<int, Collection<int, Ticket>>  $ticketsByTechnician
     * @param  array<int, int>  $thresholds
     * @return list<array{ticket: Ticket, from: User, to: User, ticket_minutes: int, from_before: int, to_before: int, from_after: int, to_after: int}>
     */
    private static function suggestions(array $rows, Collection $ticketsByTechnician, array $thresholds): array
    {
        if (count($rows) < 2) {
            return [];
        }

        $slots = [];
        $allWeightsZero = true;

        foreach ($rows as $row) {
            $plans = [];

            foreach ($ticketsByTechnician->get($row['user']->id, collect()) as $ticket) {
                $minutes = ($thresholds[(int) $ticket->status] ?? 0) * 60;

                if ($minutes > 0) {
                    $plans[] = ['ticket' => $ticket, 'minutes' => $minutes];
                }
            }

            $weight = max(0, (int) $row['weekly_minutes']);
            $allWeightsZero = $allWeightsZero && $weight === 0;

            $slots[$row['user']->id] = [
                'user' => $row['user'],
                'charge' => $row['charge_minutes'],
                'weight' => $weight,
                'tickets' => $plans,
            ];
        }

        if ($allWeightsZero) {
            foreach ($slots as $id => $slot) {
                $slots[$id]['weight'] = 1;
            }
        }

        $ratio = static function (int $charge, int $weight): float {
            if ($weight <= 0) {
                return $charge > 0 ? PHP_FLOAT_MAX : 0.0;
            }

            return $charge / $weight;
        };

        $suggestions = [];
        $movedTicketIds = [];

        for ($round = 0; $round < 3; $round++) {
            $maxId = null;

            foreach ($slots as $id => $slot) {
                if ($maxId === null || $ratio($slot['charge'], $slot['weight']) > $ratio($slots[$maxId]['charge'], $slots[$maxId]['weight'])) {
                    $maxId = $id;
                }
            }

            if ($maxId === null) {
                break;
            }

            $currentMax = $ratio($slots[$maxId]['charge'], $slots[$maxId]['weight']);
            $minId = null;

            foreach ($slots as $id => $slot) {
                if ($id === $maxId || $slot['weight'] <= 0) {
                    continue;
                }

                if ($minId === null || $ratio($slot['charge'], $slot['weight']) < $ratio($slots[$minId]['charge'], $slots[$minId]['weight'])) {
                    $minId = $id;
                }
            }

            if ($minId === null) {
                break;
            }

            $busiest = $slots[$maxId];
            $lightest = $slots[$minId];

            if ($currentMax <= $ratio($lightest['charge'], $lightest['weight'])) {
                break;
            }

            $bestIndex = null;
            $bestPeak = null;

            foreach ($busiest['tickets'] as $index => $plan) {
                $minutes = $plan['minutes'];

                if ($minutes <= 0 || isset($movedTicketIds[$plan['ticket']->id])) {
                    continue;
                }

                $fromAfter = max(0, $busiest['charge'] - $minutes);
                $toAfter = $lightest['charge'] + $minutes;
                $newPeak = 0.0;

                foreach ($slots as $id => $slot) {
                    $charge = $slot['charge'];

                    if ($id === $maxId) {
                        $charge = $fromAfter;
                    }

                    if ($id === $minId) {
                        $charge = $toAfter;
                    }

                    $newPeak = max($newPeak, $ratio($charge, $slot['weight']));
                }

                if ($newPeak >= $currentMax - 1e-9) {
                    continue;
                }

                if ($bestPeak === null || $newPeak < $bestPeak - 1e-9) {
                    $bestPeak = $newPeak;
                    $bestIndex = $index;
                }
            }

            if ($bestIndex === null) {
                break;
            }

            $plan = $busiest['tickets'][$bestIndex];
            $minutes = $plan['minutes'];
            $fromAfter = max(0, $busiest['charge'] - $minutes);
            $toAfter = $lightest['charge'] + $minutes;

            $suggestions[] = [
                'ticket' => $plan['ticket'],
                'from' => $busiest['user'],
                'to' => $lightest['user'],
                'ticket_minutes' => $minutes,
                'from_before' => $busiest['charge'],
                'to_before' => $lightest['charge'],
                'from_after' => $fromAfter,
                'to_after' => $toAfter,
            ];

            $movedTicketIds[$plan['ticket']->id] = true;

            unset($slots[$maxId]['tickets'][$bestIndex]);
            $slots[$maxId]['tickets'] = array_values($slots[$maxId]['tickets']);
            $slots[$maxId]['charge'] = $fromAfter;
            $slots[$minId]['charge'] = $toAfter;
            $slots[$minId]['tickets'][] = $plan;
        }

        return $suggestions;
    }
}
