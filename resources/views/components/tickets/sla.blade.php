{{--
    SLA indicator of a ticket's current stage (App\Support\TicketSla): the time spent in the
    current status compared with its threshold in config/ticket-sla.php. Compact renders a
    table-cell form (badge + elapsed time); the default renders the badge, elapsed time and
    threshold detail. Pass :sla with TicketSla::current($ticket) to reuse a row's value.
--}}
@props(['ticket' => null, 'sla' => null, 'compact' => false])

@php
    $sla ??= $ticket ? \App\Support\TicketSla::current($ticket) : null;
@endphp

@if ($sla)
    @php
        $format = fn (int $minutes): string => \App\Support\UiKit\Format::duration($minutes);
        $elapsed = $format($sla['elapsed_minutes']);
        $threshold = $sla['threshold_minutes'] !== null ? $format($sla['threshold_minutes']) : null;
    @endphp
    @if ($compact)
        <span {{ $attributes->class('inline-flex flex-wrap items-center gap-1.5') }}>
            @if ($sla['overdue'])
                <x-admin.badge variant="danger">En retard</x-admin.badge>
                <span class="text-small font-medium text-status-danger-strong tabular-nums">{{ $elapsed }}</span>
            @else
                <span class="text-small text-fg-muted tabular-nums">{{ $elapsed }}</span>
            @endif
        </span>
    @else
        <div {{ $attributes->class('space-y-1') }}>
            <div class="flex flex-wrap items-center gap-2">
                @if ($sla['overdue'])
                    <x-admin.badge variant="danger">En retard</x-admin.badge>
                @elseif ($threshold !== null)
                    <x-admin.badge variant="success">Dans les délais</x-admin.badge>
                @else
                    <x-admin.badge variant="neutral">Sans échéance</x-admin.badge>
                @endif
                <span class="text-small tabular-nums {{ $sla['overdue'] ? 'font-medium text-status-danger-strong' : 'text-fg' }}">{{ $elapsed }} dans cette étape</span>
            </div>
            @if ($threshold !== null)
                <p class="text-caption text-fg-muted">
                    Seuil : {{ $threshold }}
                    @if ($sla['overdue'])
                        · dépassé de {{ $format(abs((int) $sla['remaining_minutes'])) }}
                    @else
                        · reste {{ $format((int) $sla['remaining_minutes']) }}
                    @endif
                </p>
            @endif
        </div>
    @endif
@endif
