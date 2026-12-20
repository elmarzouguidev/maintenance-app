{{--
    Technician planning: active technicians' workload overview (charge, overdue count and load),
    suggested transfers and a paginated board of assigned open tickets grouped by technician.
    Repair time comes from the status history; the expected delivery date is the current stage's
    SLA deadline. Reassignment is inline: drag a ticket handle onto another technician or use the
    quick-select form; both submit the existing tickets.reassign endpoint and permission.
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

            <section id="planning-tickets" aria-labelledby="planning-tickets-title" class="space-y-4"
                @if ($canReassign)
                    x-data="{
                        draggingTicket: null,
                        dragOverTechnician: null,
                        submittingTicket: null,
                        startDrag(ticketId, technicianId, event) {
                            this.draggingTicket = { id: ticketId, from: technicianId };
                            this.dragOverTechnician = null;
                            this.submittingTicket = null;

                            if (event.dataTransfer) {
                                event.dataTransfer.effectAllowed = 'move';
                                event.dataTransfer.setData('text/plain', String(ticketId));
                            }
                        },
                        endDrag() {
                            this.draggingTicket = null;
                            this.dragOverTechnician = null;
                        },
                        canDrop(technicianId) {
                            return this.draggingTicket !== null
                                && this.draggingTicket.from !== technicianId
                                && this.submittingTicket === null;
                        },
                        overTarget(technicianId, event) {
                            if (! this.canDrop(technicianId)) {
                                this.dragOverTechnician = null;
                                return;
                            }

                            if (event.dataTransfer) {
                                event.dataTransfer.dropEffect = 'move';
                            }

                            if (this.dragOverTechnician !== technicianId) {
                                this.dragOverTechnician = technicianId;
                            }
                        },
                        leaveTarget(technicianId, event) {
                            if (this.dragOverTechnician !== technicianId) {
                                return;
                            }

                            const next = event.relatedTarget;

                            if (next instanceof Node && event.currentTarget.contains(next)) {
                                return;
                            }

                            this.dragOverTechnician = null;
                        },
                        dropOn(technicianId) {
                            if (! this.canDrop(technicianId)) {
                                this.endDrag();
                                return;
                            }

                            const ticketId = this.draggingTicket.id;
                            this.endDrag();
                            this.submitReassignment(ticketId, technicianId);
                        },
                        submitReassignment(ticketId, technicianId) {
                            if (this.submittingTicket !== null) {
                                return;
                            }

                            const form = document.getElementById('planning-reassign-' + ticketId);

                            if (! form) {
                                return;
                            }

                            const select = form.elements.namedItem('technicien_id');

                            if (! select) {
                                return;
                            }

                            select.value = String(technicianId);

                            if (select.value !== String(technicianId)) {
                                return;
                            }

                            this.submittingTicket = ticketId;

                            if (typeof form.requestSubmit === 'function') {
                                form.requestSubmit();
                            } else {
                                form.submit();
                            }
                        }
                    }"
                @endif>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="planning-tickets-title" class="admin-section-title">Tickets assignés</h2>
                    <p class="text-small text-fg-muted tabular-nums">
                        {{ $planning['tickets']->total() }} {{ $planning['tickets']->total() > 1 ? 'tickets' : 'ticket' }}
                        @if ($planning['selected_technician'])
                            · {{ $planning['selected_technician']->full_name }}
                        @endif
                    </p>
                </div>

                @if ($canReassign && $planning['groups'] !== [])
                    <p class="text-small text-fg-muted">Glissez un ticket vers un autre technicien ou utilisez le sélecteur « Déplacer vers » pour le réaffecter.</p>

                    <div x-show="draggingTicket !== null" x-cloak class="admin-card border-dashed p-4" aria-live="polite">
                        <p class="text-small font-medium text-fg">Déposer le ticket sur un technicien</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach ($planning['technicians'] as $technician)
                                @php
                                    $targetTechnician = $technician['user'];
                                @endphp
                                <div data-planning-drop-target="{{ $targetTechnician->id }}"
                                    @dragenter.prevent="overTarget({{ $targetTechnician->id }}, $event)"
                                    @dragover.prevent="overTarget({{ $targetTechnician->id }}, $event)"
                                    @dragleave="leaveTarget({{ $targetTechnician->id }}, $event)"
                                    @drop.prevent="dropOn({{ $targetTechnician->id }})"
                                    :class="dragOverTechnician === {{ $targetTechnician->id }}
                                        ? 'border-accent bg-accent-soft text-accent-strong'
                                        : (canDrop({{ $targetTechnician->id }})
                                            ? 'border-line-strong bg-surface text-fg'
                                            : 'border-line bg-surface-muted text-fg-muted opacity-60')"
                                    class="inline-flex min-h-10 items-center rounded-control border px-3 text-small font-medium">
                                    {{ $targetTechnician->full_name }}
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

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

                            <section aria-labelledby="planning-tech-{{ $technician->id }}" data-planning-drop-group="{{ $technician->id }}" class="space-y-3"
                                @if ($canReassign)
                                    @dragenter.prevent="overTarget({{ $technician->id }}, $event)"
                                    @dragover.prevent="overTarget({{ $technician->id }}, $event)"
                                    @dragleave="leaveTarget({{ $technician->id }}, $event)"
                                    @drop.prevent="dropOn({{ $technician->id }})"
                                    :class="dragOverTechnician === {{ $technician->id }}
                                        ? 'rounded-panel outline-2 outline-offset-4 outline-accent'
                                        : (canDrop({{ $technician->id }})
                                            ? 'rounded-panel outline-1 outline-offset-4 outline-dashed outline-line-strong'
                                            : '')"
                                @endif>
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

                                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3 ">
                                    @foreach ($group['tickets'] as $plan)
                                        @php
                                            $ticket = $plan['ticket'];
                                            $canMove = $canReassign && $targets !== [];
                                        @endphp
                                        <article class="min-w-0 space-y-2 rounded-control border border-line p-3 bg-accent-soft"
                                            @if ($canMove)
                                                :class="draggingTicket && draggingTicket.id === {{ $ticket->id }} ? 'opacity-60' : ''"
                                            @endif>
                                            <div class="flex items-start justify-between gap-2">
                                                <div class="flex min-w-0 items-start gap-2">
                                                    @if ($canMove)
                                                        <span data-planning-drag-handle="{{ $ticket->id }}" draggable="true" title="Glisser pour réaffecter" aria-hidden="true"
                                                            @dragstart="startDrag({{ $ticket->id }}, {{ $technician->id }}, $event)"
                                                            @dragend="endDrag()"
                                                            class="inline-flex size-8 shrink-0 cursor-grab items-center justify-center rounded-control border border-line bg-surface text-fg-muted hover:bg-surface-muted active:cursor-grabbing">
                                                            <x-admin.icon name="arrows" class="size-4" />
                                                        </span>
                                                    @endif
                                                    <div class="min-w-0">
                                                        <a href="{{ $ticket->url }}" class="font-medium tabular-nums text-accent hover:underline focus-visible:outline-2 focus-visible:outline-focus">{{ $ticket->code }}</a>
                                                        <p class="truncate text-small text-fg-muted">{{ optional($ticket->client)->entreprise }}</p>
                                                    </div>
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

                                            @if ($canMove)
                                                <form id="planning-reassign-{{ $ticket->id }}"
                                                    method="POST"
                                                    action="{{ route('admin:tickets.reassign', $ticket->uuid) }}"
                                                    class="flex flex-wrap items-end gap-2 border-t border-line pt-3"
                                                    @submit="submittingTicket = {{ $ticket->id }}">
                                                    @csrf
                                                    <input type="hidden" name="reassignment_reason" value="Rééquilibrage de charge depuis le planning">
                                                    <x-admin.form-select name="technicien_id" :id="'planning-move-'.$ticket->id" label="Déplacer vers" :options="$targets" placeholder="Choisir un technicien" required class="min-w-40 flex-1" />
                                                    <x-admin.button type="submit" size="sm" variant="secondary" icon="arrows" x-bind:disabled="submittingTicket === {{ $ticket->id }}">Déplacer le ticket</x-admin.button>
                                                </form>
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
