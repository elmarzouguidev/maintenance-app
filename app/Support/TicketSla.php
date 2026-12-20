<?php

namespace App\Support;

use App\Constants\Status as TicketStatus;
use App\Models\Ticket;
use App\Models\Utilities\Status;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * SLA and aging indicators for tickets: how long a ticket has been in its current status
 * compared with the per-status thresholds of config/ticket-sla.php, which tickets are overdue,
 * and how long each recorded stage of a ticket's history lasted.
 *
 * The ticket_status history is the source of truth. When a status is recorded several times in
 * a row (a reassignment or a report save during the same stage), the stage is considered to
 * have started at the first row of that trailing run, not at the latest duplicate.
 */
class TicketSla
{
    /**
     * Maximum hours a ticket may stay in a status before it is overdue. Statuses with no
     * positive threshold are left out.
     *
     * @return array<int, int>
     */
    public static function thresholds(): array
    {
        $normalised = [];

        foreach ((array) config('ticket-sla.thresholds', []) as $status => $hours) {
            if ((int) $status === TicketStatus::CLOSED) {
                continue;
            }

            if (is_numeric($hours) && (int) $hours > 0) {
                $normalised[(int) $status] = (int) $hours;
            }
        }

        return $normalised;
    }

    public static function thresholdFor(int $status): ?int
    {
        if ($status === TicketStatus::CLOSED) {
            return null;
        }

        return self::thresholds()[$status] ?? null;
    }

    /**
     * The ticket's status history in the order it was recorded.
     *
     * @return Collection<int, Status>
     */
    public static function history(Ticket $ticket): Collection
    {
        if ($ticket->relationLoaded('statuses')) {
            return $ticket->statuses
                ->sortBy(fn ($status): int => (int) $status->pivot->id)
                ->values();
        }

        return $ticket->statuses()->orderByPivot('id')->get();
    }

    /**
     * When the ticket entered its current status: the first row of the trailing run of that
     * status in the history. Legacy tickets without a matching history row fall back to their
     * latest history timestamp, then to their creation date.
     */
    public static function startedAt(Ticket $ticket, ?Collection $history = null): CarbonInterface
    {
        $history ??= self::history($ticket);
        $currentStatus = (int) $ticket->status;

        $startedAt = null;

        foreach ($history as $row) {
            if ((int) $row->id === $currentStatus) {
                $startedAt ??= self::timestamp($row);
            } else {
                $startedAt = null;
            }
        }

        if ($startedAt !== null) {
            return $startedAt;
        }

        $last = $history->last();

        return ($last ? self::timestamp($last) : null)
            ?? self::toCarbon($ticket->created_at)
            ?? Carbon::now();
    }

    /**
     * The ticket's current stage: elapsed minutes, configured threshold and overdue flag, or
     * null when the ticket is closed (closed tickets have no SLA or aging indicator).
     *
     * @return ?array{status: int, started_at: CarbonInterface, elapsed_minutes: int, threshold_hours: ?int, threshold_minutes: ?int, overdue: bool, remaining_minutes: ?int}
     */
    public static function current(Ticket $ticket, ?CarbonInterface $now = null): ?array
    {
        if ($ticket->isClosed()) {
            return null;
        }

        $now ??= Carbon::now();
        $history = self::history($ticket);
        $startedAt = self::startedAt($ticket, $history);
        $elapsed = self::elapsedMinutes($ticket, $now, $history);
        $threshold = self::thresholdFor((int) $ticket->status);
        $thresholdMinutes = $threshold !== null ? $threshold * 60 : null;

        return [
            'status' => (int) $ticket->status,
            'started_at' => $startedAt,
            'elapsed_minutes' => $elapsed,
            'threshold_hours' => $threshold,
            'threshold_minutes' => $thresholdMinutes,
            'overdue' => $thresholdMinutes !== null && $elapsed > $thresholdMinutes,
            'remaining_minutes' => $thresholdMinutes !== null ? $thresholdMinutes - $elapsed : null,
        ];
    }

    public static function elapsedMinutes(Ticket $ticket, ?CarbonInterface $now = null, ?Collection $history = null): int
    {
        if ($ticket->isClosed()) {
            return 0;
        }

        $now ??= Carbon::now();
        $startedAt = self::startedAt($ticket, $history);

        return max(0, intdiv($now->getTimestamp() - $startedAt->getTimestamp(), 60));
    }

    public static function isOverdue(Ticket $ticket, ?CarbonInterface $now = null): bool
    {
        $sla = self::current($ticket, $now);

        return $sla !== null && $sla['overdue'];
    }

    /**
     * Every ticket currently overdue, the most overdue first, with the relations the boards
     * display.
     *
     * @return Collection<int, Ticket>
     */
    public static function overdueTickets(?CarbonInterface $now = null): Collection
    {
        $thresholds = self::thresholds();

        if ($thresholds === []) {
            return collect();
        }

        $now ??= Carbon::now();

        return Ticket::query()
            ->whereIn('status', array_keys($thresholds))
            ->with([
                'client:id,entreprise',
                'technicien:id,nom,prenom',
                'statuses' => fn ($statuses) => $statuses->orderByPivot('id'),
            ])
            ->get()
            ->map(fn (Ticket $ticket): array => [
                'ticket' => $ticket,
                'sla' => self::current($ticket, $now),
            ])
            ->filter(fn (array $item): bool => $item['sla']['overdue'] ?? false)
            ->sortByDesc(fn (array $item): int => $item['sla']['elapsed_minutes'] ?? 0)
            ->pluck('ticket')
            ->values();
    }

    /**
     * Time spent in each recorded stage, keyed by ticket_status pivot id: from a row's timestamp
     * to the next row's, the last row running to $now. A closed ticket has no stage aging
     * indicators, so its history returns none.
     *
     * @return array<int, array{started_at: ?CarbonInterface, ended_at: ?CarbonInterface, minutes: int, current: bool}>
     */
    public static function durations(Ticket $ticket, ?CarbonInterface $now = null): array
    {
        if ($ticket->isClosed()) {
            return [];
        }

        $now ??= Carbon::now();
        $rows = self::history($ticket)->values();
        $durations = [];

        foreach ($rows as $index => $row) {
            $startedAt = self::timestamp($row);
            $next = $rows->get($index + 1);
            $endedAt = $next ? self::timestamp($next) : $now;
            $minutes = $startedAt && $endedAt
                ? max(0, intdiv($endedAt->getTimestamp() - $startedAt->getTimestamp(), 60))
                : 0;

            $durations[(int) $row->pivot->id] = [
                'started_at' => $startedAt,
                'ended_at' => $endedAt,
                'minutes' => $minutes,
                'current' => $index === $rows->count() - 1 && (int) $row->id === (int) $ticket->status,
            ];
        }

        return $durations;
    }

    private static function timestamp($statusRow): ?CarbonInterface
    {
        return self::toCarbon($statusRow->pivot->start_at ?? null)
            ?? self::toCarbon($statusRow->pivot->created_at ?? null);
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
}
