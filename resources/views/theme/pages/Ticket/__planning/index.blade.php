{{--
    Technician planning: assigned open tickets grouped by active technician (ticket.work), with
    the repair time recorded in the status history, the expected delivery date (the SLA deadline
    of the current stage), the load of each technician and suggested transfers that reduce the
    spread. Reassigning goes through the existing tickets.reassign endpoint and permission
    (ticket.reassign).
--}}
@extends('layouts.admin')

@section('title', 'Planning des techniciens')

@section('content')
    @php
        $format = static fn (int $minutes): string => \App\Support\UiKit\Format::duration($minutes);
    @endphp

    <div class="space-y-6">
        <x-admin.page-header title="Planning des techniciens" description="Tickets assignés, temps de réparation et livraisons prévues par technicien." />

        <x-admin.stats-grid>
            <x-admin.stats-card title="Tickets planifiés" :value="$planning['summary']['tickets_count']" icon="wrench" variant="info" />
            <x-admin.stats-card title="Tickets en retard" :value="$planning['summary']['overdue_count']" icon="exclamation-circle" :variant="$planning['summary']['overdue_count'] > 0 ? 'danger' : 'success'" />
            <x-admin.stats-card title="Temps de réparation cumulé" :value="$format($planning['summary']['repair_minutes'])" icon="clock" variant="neutral" />
            <x-admin.stats-card title="Charge totale" :value="$format($planning['summary']['charge_minutes'])" icon="chart" variant="neutral" />
        </x-admin.stats-grid>

        <p class="text-small text-fg-muted">La livraison prévue est l’échéance SLA de l’étape en cours ; la charge additionne les seuils SLA des tickets ouverts.</p>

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

        <section aria-labelledby="planning-board-title" class="space-y-4">
            <h2 id="planning-board-title" class="admin-section-title">Charge par technicien</h2>

            @if ($planning['technicians'] === [])
                <div class="admin-card">
                    <x-admin.empty-state icon="users" title="Aucun technicien actif" description="Aucun utilisateur actif ne possède la permission « Recevoir des tickets à diagnostiquer ou réparer »." />
                </div>
            @else
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($planning['technicians'] as $technician)
                        @php
                            $technicianUser = $technician['user'];
                            $targets = collect($planning['technicians'])
                                ->pluck('user')
                                ->reject(fn ($candidate) => $candidate->id === $technicianUser->id)
                                ->mapWithKeys(fn ($candidate) => [$candidate->id => $candidate->full_name])
                                ->all();
                            $loadVariant = match ($technician['load']) {
                                'high' => 'danger',
                                'low' => 'success',
                                default => 'neutral',
                            };
                        @endphp

                        <section aria-labelledby="planning-tech-{{ $technicianUser->id }}" class="admin-card flex min-w-0 flex-col">
                            <div class="admin-card-header flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <h3 id="planning-tech-{{ $technicianUser->id }}" class="admin-section-title">{{ $technicianUser->full_name }}</h3>
                                    <p class="mt-0.5 text-small text-fg-muted">
                                        <span class="tabular-nums">{{ $technician['count'] }}</span> {{ $technician['count'] > 1 ? 'tickets' : 'ticket' }}
                                        · Charge {{ $format($technician['charge_minutes']) }}
                                        @if ($technician['overdue_count'] > 0)
                                            · <span class="font-medium text-status-danger-strong">{{ $technician['overdue_count'] }} en retard</span>
                                        @endif
                                    </p>
                                </div>
                                <x-admin.badge :variant="$loadVariant">{{ $technician['load_label'] }}</x-admin.badge>
                            </div>

                            <div class="admin-card-body min-w-0 space-y-3">
                                @forelse ($technician['tickets'] as $plan)
                                    @php($ticket = $plan['ticket'])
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
                                @empty
                                    <p class="text-small text-fg-muted">Aucun ticket assigné.</p>
                                @endforelse
                            </div>
                        </section>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
@endsection
