{{--
    Technician planning: active technicians' workload overview (charge, overdue count and load),
    suggested transfers and a paginated board of assigned open tickets grouped by technician.
    Repair time comes from the status history; the expected delivery date is the current stage's
    SLA deadline. Reassigning goes through the existing tickets.reassign endpoint and permission.
--}}
@extends('layouts.admin')

@section('title', 'Planning des techniciens')

@section('content')
    @php
        $format = static fn (int $minutes): string => \App\Support\UiKit\Format::duration($minutes);
        $formatHours = static fn (int $minutes): string => \App\Support\UiKit\Format::hours($minutes);
        $loadVariant = static fn (string $load): string => match ($load) {
            'high' => 'danger',
            'low' => 'success',
            default => 'neutral',
        };
    @endphp

    <div class="space-y-6">
        <x-admin.page-header title="Planning des techniciens" description="Tickets assignés, temps de réparation et livraisons prévues par technicien." />

        <x-admin.stats-grid>
            <x-admin.stats-card title="Tickets planifiés" :value="$planning['summary']['tickets_count']" icon="wrench" variant="info" />
            <x-admin.stats-card title="Tickets en retard" :value="$planning['summary']['overdue_count']" icon="exclamation-circle" :variant="$planning['summary']['overdue_count'] > 0 ? 'danger' : 'neutral'" />
            <x-admin.stats-card title="Techniciens actifs" :value="$planning['summary']['technicians_count']" icon="users" variant="neutral" />
            <x-admin.stats-card title="Charge totale" :value="$format($planning['summary']['charge_minutes'])" icon="chart" variant="neutral" />
        </x-admin.stats-grid>

        <p class="text-small text-fg-muted">La livraison prévue correspond à l’échéance SLA de l’étape en cours ; la charge additionne les seuils SLA des tickets ouverts et est pondérée par la capacité hebdomadaire de chaque technicien.</p>

        @if ($planning['suggestions'] !== [])
            <section aria-labelledby="planning-suggestions-title" class="admin-card">
                <div class="admin-card-header flex flex-wrap items-center justify-between gap-3">
                    <h2 id="planning-suggestions-title" class="admin-section-title">Rééquilibrage suggéré</h2>
                    @unless ($canReassign)
                        <p class="text-caption text-fg-muted">Permission de réassignation requise pour déplacer un ticket.</p>
                    @endunless
                </div>
                <div class="admin-card-body">
                    <ul class="divide-y divide-line">
                        @foreach ($planning['suggestions'] as $suggestion)
                            <li class="flex flex-col gap-3 py-3 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between">
                                <div class="min-w-0 space-y-1">
                                    <p class="text-body text-fg">
                                        <a href="{{ $suggestion['ticket']->url }}" class="font-medium tabular-nums text-accent hover:underline focus-visible:outline-2 focus-visible:outline-focus">{{ $suggestion['ticket']->code }}</a>
                                        <span class="text-fg-muted"> · {{ optional($suggestion['ticket']->client)->entreprise }}</span>
                                    </p>
                                    <p class="text-small text-fg-muted">
                                        Déplacer de <span class="font-medium text-fg">{{ $suggestion['from']->full_name }}</span>
                                        vers <span class="font-medium text-fg">{{ $suggestion['to']->full_name }}</span>
                                        · {{ $format($suggestion['ticket_minutes']) }}
                                        · charge {{ $format($suggestion['from_before']) }} → {{ $format($suggestion['from_after']) }} / {{ $format($suggestion['to_before']) }} → {{ $format($suggestion['to_after']) }}
                                    </p>
                                </div>
                                @if ($canReassign)
                                    <form method="POST" action="{{ route('admin:tickets.reassign', $suggestion['ticket']->uuid) }}" class="shrink-0">
                                        @csrf
                                        <input type="hidden" name="technicien_id" value="{{ $suggestion['to']->id }}">
                                        <input type="hidden" name="reassignment_reason" value="Rééquilibrage de charge depuis le planning">
                                        <x-admin.button type="submit" size="sm" variant="secondary" icon="arrows">Déplacer vers {{ $suggestion['to']->full_name }}</x-admin.button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endif

        <section aria-labelledby="planning-workload-title" class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="planning-workload-title" class="admin-section-title">Charge par technicien</h2>
                @if ($planning['selected_technician'])
                    <x-admin.button href="{{ route('admin:tickets.planning') }}#planning-tickets" size="sm" variant="ghost" icon="close">Voir tous les techniciens</x-admin.button>
                @endif
            </div>

            @if ($planning['technicians'] === [])
                <div class="admin-card">
                    <x-admin.empty-state icon="users" title="Aucun technicien actif" description="Aucun utilisateur actif ne possède la permission « Recevoir des tickets à diagnostiquer ou réparer »." />
                </div>
            @else
                <x-admin.table :headers="['Technicien', 'Tickets ouverts', 'En retard', 'Charge', 'Capacité', 'État']">
                    @foreach ($planning['technicians'] as $technician)
                        @php
                            $isSelected = $planning['selected_technician']?->id === $technician['user']->id;
                            $hoursValue = old('technician_id') == $technician['user']->id
                                ? old('weekly_hours', number_format($technician['weekly_minutes'] / 60, 2, '.', ''))
                                : number_format($technician['weekly_minutes'] / 60, 2, '.', '');
                            $hoursValue = rtrim(rtrim((string) $hoursValue, '0'), '.');
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('admin:tickets.planning', ['technicien' => $technician['user']->id]) }}#planning-tickets" @if ($isSelected) aria-current="true" @endif class="inline-flex flex-wrap items-center gap-2 font-medium text-fg hover:underline focus-visible:outline-2 focus-visible:outline-focus">
                                    {{ $technician['user']->full_name }}
                                    @if ($isSelected)
                                        <x-admin.badge variant="info">Filtré</x-admin.badge>
                                    @endif
                                </a>
                            </td>
                            <td class="tabular-nums">{{ $technician['count'] }}</td>
                            <td class="tabular-nums">
                                @if ($technician['overdue_count'] > 0)
                                    <span class="font-medium text-status-danger-strong">{{ $technician['overdue_count'] }}</span>
                                @else
                                    <span class="text-fg-muted">—</span>
                                @endif
                            </td>
                            <td class="tabular-nums">{{ $format($technician['charge_minutes']) }}</td>
                            <td>
                                @if ($canManageCapacity)
                                    <details class="group">
                                        <summary class="inline-flex cursor-pointer items-center gap-1 rounded-control text-small font-medium text-accent hover:underline focus-visible:outline-2 focus-visible:outline-focus">
                                            <span class="tabular-nums">{{ $formatHours($technician['weekly_minutes']) }}</span> / sem.
                                        </summary>
                                        <form method="POST" action="{{ route('admin:tickets.planning.capacity') }}" class="mt-2 flex flex-wrap items-end gap-2">
                                            @csrf
                                            <input type="hidden" name="technician_id" value="{{ $technician['user']->id }}">
                                            <x-admin.form-input name="weekly_hours" :id="'planning-capacity-'.$technician['user']->id" type="number" label="Heures / sem." :value="$hoursValue" min="0" max="168" step="0.5" required class="w-28" />
                                            <x-admin.button type="submit" size="sm" variant="secondary" icon="check">Enregistrer</x-admin.button>
                                        </form>
                                    </details>
                                @else
                                    <span class="tabular-nums">{{ $formatHours($technician['weekly_minutes']) }}</span> / sem.
                                @endif
                            </td>
                            <td><x-admin.badge :variant="$loadVariant($technician['load'])">{{ $technician['load_label'] }}</x-admin.badge></td>
                        </tr>
                    @endforeach
                </x-admin.table>
            @endif
        </section>

        @if ($planning['technicians'] !== [])
            @php
                $emptyTitle = $planning['tickets']->total() > 0 ? 'Aucun ticket sur cette page' : 'Aucun ticket à planifier';
                $emptyDescription = $planning['tickets']->total() > 0
                    ? 'Revenez à la première page pour voir les tickets assignés.'
                    : ($planning['selected_technician']
                        ? 'Ce technicien n’a aucun ticket ouvert assigné.'
                        : 'Aucun ticket ouvert n’est assigné aux techniciens actifs.');
            @endphp

            <section id="planning-tickets" aria-labelledby="planning-tickets-title" class="space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="planning-tickets-title" class="admin-section-title">Tickets assignés</h2>
                    <p class="text-small text-fg-muted tabular-nums">
                        {{ $planning['tickets']->total() }} {{ $planning['tickets']->total() > 1 ? 'tickets' : 'ticket' }}
                        @if ($planning['selected_technician'])
                            · {{ $planning['selected_technician']->full_name }}
                        @endif
                    </p>
                </div>

                @if ($planning['groups'] === [])
                    <div class="admin-card">
                        <x-admin.empty-state icon="wrench" :title="$emptyTitle" :description="$emptyDescription" />
                    </div>
                @else
                    <div class="space-y-6">
                        @foreach ($planning['groups'] as $group)
                            @php
                                $technician = $group['user'];
                                $targets = collect($planning['technicians'])
                                    ->pluck('user')
                                    ->reject(fn ($candidate) => $candidate->id === $technician->id)
                                    ->mapWithKeys(fn ($candidate) => [$candidate->id => $candidate->full_name])
                                    ->all();
                            @endphp

                            <section aria-labelledby="planning-tech-{{ $technician->id }}" class="space-y-3">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <h3 id="planning-tech-{{ $technician->id }}" class="admin-section-title">{{ $technician->full_name }}</h3>
                                        <p class="mt-0.5 text-small text-fg-muted">
                                            <span class="tabular-nums">{{ $group['count'] }}</span> {{ $group['count'] > 1 ? 'tickets' : 'ticket' }}
                                            · Charge {{ $format($group['charge_minutes']) }}
                                            · Capacité {{ $formatHours($group['weekly_minutes']) }} / sem.
                                            @if ($group['overdue_count'] > 0)
                                                · <span class="font-medium text-status-danger-strong">{{ $group['overdue_count'] }} en retard</span>
                                            @endif
                                        </p>
                                    </div>
                                    <x-admin.badge :variant="$loadVariant($group['load'])">{{ $group['load_label'] }}</x-admin.badge>
                                </div>

                                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                                    @foreach ($group['tickets'] as $plan)
                                        @php
                                            $ticket = $plan['ticket'];
                                        @endphp
                                        <article class="min-w-0 space-y-2 rounded-control border border-line p-3">
                                            <div class="flex flex-wrap items-start justify-between gap-2">
                                                <div class="min-w-0">
                                                    <a href="{{ $ticket->url }}" class="font-medium tabular-nums text-accent hover:underline focus-visible:outline-2 focus-visible:outline-focus">{{ $ticket->code }}</a>
                                                    <p class="truncate text-small text-fg-muted">{{ optional($ticket->client)->entreprise }}</p>
                                                </div>
                                                <x-tickets.status-badge :ticket="$ticket" />
                                            </div>

                                            <p class="text-small text-fg">{{ $ticket->article }}</p>

                                            <dl class="grid grid-cols-2 gap-x-3 gap-y-2">
                                                <div class="min-w-0">
                                                    <dt class="text-caption text-fg-muted">Temps de réparation</dt>
                                                    <dd class="mt-0.5 text-small text-fg tabular-nums">
                                                        @if ($plan['repair_minutes'] > 0)
                                                            {{ $format($plan['repair_minutes']) }}
                                                        @else
                                                            <span class="text-fg-muted">Non commencée</span>
                                                        @endif
                                                    </dd>
                                                </div>
                                                <div class="min-w-0">
                                                    <dt class="text-caption text-fg-muted">Livraison prévue</dt>
                                                    <dd class="mt-0.5 flex flex-wrap items-center gap-1.5 text-small text-fg">
                                                        <x-admin.date :value="$plan['expected_delivery_at']" />
                                                        @if ($plan['overdue'])
                                                            <x-admin.badge variant="danger">En retard</x-admin.badge>
                                                        @endif
                                                    </dd>
                                                </div>
                                            </dl>

                                            @if ($canReassign && $targets !== [])
                                                <details class="group">
                                                    <summary class="inline-flex cursor-pointer items-center gap-1 rounded-control text-small font-medium text-accent hover:underline focus-visible:outline-2 focus-visible:outline-focus">Déplacer</summary>
                                                    <form method="POST" action="{{ route('admin:tickets.reassign', $ticket->uuid) }}" class="mt-3 grid gap-3">
                                                        @csrf
                                                        <input type="hidden" name="reassignment_reason" value="Rééquilibrage de charge depuis le planning">
                                                        <x-admin.form-select name="technicien_id" id="planning-move-{{ $ticket->id }}" label="Nouveau technicien" :options="$targets" placeholder="Choisir un technicien" required />
                                                        <x-admin.button type="submit" size="sm" variant="secondary" icon="arrows">Déplacer le ticket</x-admin.button>
                                                    </form>
                                                </details>
                                            @endif
                                        </article>
                                    @endforeach
                                </div>
                            </section>
                        @endforeach
                    </div>
                @endif

                {{ $planning['tickets']->fragment('planning-tickets')->links('pagination::admin') }}
            </section>
        @endif
    </div>
@endsection
