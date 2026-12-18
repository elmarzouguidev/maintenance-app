<?php

namespace App\Support;

use App\Constants\Status;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Technician planning: open assigned tickets grouped by active technician, with the repair time
 * recorded in the status history, the expected delivery date (the SLA deadline of the current
 * stage from config/ticket-sla.php), each technician's charge (the sum of those stage
 * thresholds) and suggested transfers that reduce the spread between the busiest and the
 * least-loaded technician.
 */
class TicketPlanning
{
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
     *     technicians: list<array{user: User, tickets: list<array{ticket: Ticket, repair_minutes: int, workload_minutes: int, expected_delivery_at: ?CarbonInterface, overdue: bool}>, count: int, overdue_count: int, charge_minutes: int, repair_minutes: int, load: string, load_label: string}>,
     *     summary: array{tickets_count: int, technicians_count: int, overdue_count: int, charge_minutes: int, repair_minutes: int},
     *     suggestions: list<array{ticket: Ticket, from: User, to: User, ticket_minutes: int, from_before: int, to_before: int, from_after: int, to_after: int}>
     * }
     */
    public static function make(?CarbonInterface $now = null): array
    {
        $now ??= Carbon::now();

        $technicians = User::permission('ticket.work')
            ->where('active', true)
            ->orderBy('nom')
            ->orderBy('prenom')
            ->get(['id', 'nom', 'prenom']);

        $tickets = Ticket::query()
            ->whereNotNull('user_id')
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->with([
                'client:id,entreprise',
                'technicien:id,nom,prenom',
                'statuses' => fn ($statuses) => $statuses->orderByPivot('id'),
            ])
            ->orderBy('id')
            ->get();

        $plansByTechnician = [];

        foreach ($tickets as $ticket) {
            $plansByTechnician[$ticket->user_id][] = self::planTicket($ticket, $now);
        }

        $rows = [];
        $totalTickets = 0;
        $totalOverdue = 0;
        $totalCharge = 0;
        $totalRepair = 0;

        foreach ($technicians as $technician) {
            $plans = $plansByTechnician[$technician->id] ?? [];

            usort($plans, fn (array $left, array $right): int => [
                $left['expected_delivery_at']?->getTimestamp() ?? PHP_INT_MAX,
                $left['ticket']->id,
            ] <=> [
                $right['expected_delivery_at']?->getTimestamp() ?? PHP_INT_MAX,
                $right['ticket']->id,
            ]);

            $charge = array_sum(array_column($plans, 'workload_minutes'));
            $repair = array_sum(array_column($plans, 'repair_minutes'));
            $overdue = count(array_filter($plans, fn (array $plan): bool => $plan['overdue']));

            $rows[] = [
                'user' => $technician,
                'tickets' => $plans,
                'count' => count($plans),
                'overdue_count' => $overdue,
                'charge_minutes' => $charge,
                'repair_minutes' => $repair,
                'load' => 'balanced',
                'load_label' => 'Équilibré',
            ];

            $totalTickets += count($plans);
            $totalOverdue += $overdue;
            $totalCharge += $charge;
            $totalRepair += $repair;
        }

        $share = count($rows) > 0 ? $totalCharge / count($rows) : 0;

        foreach ($rows as $index => $row) {
            if ($share <= 0) {
                $rows[$index]['load'] = 'low';
                $rows[$index]['load_label'] = 'Disponible';

                continue;
            }

            if ($row['charge_minutes'] > $share * 1.25) {
                $rows[$index]['load'] = 'high';
                $rows[$index]['load_label'] = 'Surchargé';

                continue;
            }

            if ($row['charge_minutes'] < $share * 0.75) {
                $rows[$index]['load'] = 'low';
                $rows[$index]['load_label'] = 'Disponible';
            }
        }

        return [
            'technicians' => $rows,
            'summary' => [
                'tickets_count' => $totalTickets,
                'technicians_count' => count($rows),
                'overdue_count' => $totalOverdue,
                'charge_minutes' => $totalCharge,
                'repair_minutes' => $totalRepair,
            ],
            'suggestions' => self::suggestions($rows),
        ];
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
     * Up to three transfers from the busiest to the least-loaded technician, each one lowering
     * the highest charge and minimizing the remaining gap between the two. A technician is skipped
     * once their ticket has been suggested, so the same ticket is never moved twice.
     *
     * @param  list<array{user: User, tickets: list<array{ticket: Ticket, repair_minutes: int, workload_minutes: int, expected_delivery_at: ?CarbonInterface, overdue: bool}>, count: int, overdue_count: int, charge_minutes: int, repair_minutes: int, load: string, load_label: string}>  $rows
     * @return list<array{ticket: Ticket, from: User, to: User, ticket_minutes: int, from_before: int, to_before: int, from_after: int, to_after: int}>
     */
    private static function suggestions(array $rows): array
    {
        if (count($rows) < 2) {
            return [];
        }

        $slots = [];

        foreach ($rows as $row) {
            $slots[$row['user']->id] = [
                'user' => $row['user'],
                'charge' => $row['charge_minutes'],
                'tickets' => $row['tickets'],
            ];
        }

        $suggestions = [];
        $movedTicketIds = [];

        for ($round = 0; $round < 3; $round++) {
            $maxId = null;
            $minId = null;

            foreach ($slots as $id => $slot) {
                if ($maxId === null || $slot['charge'] > $slots[$maxId]['charge']) {
                    $maxId = $id;
                }

                if ($minId === null || $slot['charge'] < $slots[$minId]['charge']) {
                    $minId = $id;
                }
            }

            if ($maxId === null || $minId === null || $maxId === $minId) {
                break;
            }

            $busiest = $slots[$maxId];
            $lightest = $slots[$minId];

            if ($busiest['charge'] <= $lightest['charge']) {
                break;
            }

            $bestIndex = null;
            $bestScore = null;

            foreach ($busiest['tickets'] as $index => $plan) {
                $minutes = $plan['workload_minutes'];

                if ($minutes <= 0 || isset($movedTicketIds[$plan['ticket']->id])) {
                    continue;
                }

                $fromAfter = $busiest['charge'] - $minutes;
                $toAfter = $lightest['charge'] + $minutes;

                $afterCharges = [];

                foreach ($slots as $id => $slot) {
                    $afterCharges[$id] = $slot['charge'];
                }

                $afterCharges[$maxId] = $fromAfter;
                $afterCharges[$minId] = $toAfter;

                if (max($afterCharges) >= $busiest['charge']) {
                    continue;
                }

                $score = abs($fromAfter - $toAfter);

                if ($bestScore === null || $score < $bestScore) {
                    $bestScore = $score;
                    $bestIndex = $index;
                }
            }

            if ($bestIndex === null) {
                break;
            }

            $plan = $busiest['tickets'][$bestIndex];
            $minutes = $plan['workload_minutes'];

            $suggestions[] = [
                'ticket' => $plan['ticket'],
                'from' => $busiest['user'],
                'to' => $lightest['user'],
                'ticket_minutes' => $minutes,
                'from_before' => $busiest['charge'],
                'to_before' => $lightest['charge'],
                'from_after' => $busiest['charge'] - $minutes,
                'to_after' => $lightest['charge'] + $minutes,
            ];

            $movedTicketIds[$plan['ticket']->id] = true;

            unset($slots[$maxId]['tickets'][$bestIndex]);
            $slots[$maxId]['tickets'] = array_values($slots[$maxId]['tickets']);
            $slots[$maxId]['charge'] -= $minutes;
            $slots[$minId]['charge'] += $minutes;
            $slots[$minId]['tickets'][] = $plan;
        }

        return $suggestions;
    }
}
