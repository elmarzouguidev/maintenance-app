{{--
    Tickets ready to leave: tickets.livrable, one step at a time (App\Support\DeliveryBoard:
    repaired, not repairable, estimate refused) as kit filter cards with their count, the
    selected step paginated, newest first. A SuperAdmin or an admin releases a ticket
    (tickets.livrablePostAdmin); the delivery agent (User::confirmsDeliveries(): Reception or the
    permission, never a SuperAdmin as such) then records the delivery in one shared dialog
    (tickets.livrablePost: date, mode, customer's name, note). One form: the search (?q=: number, device, reference or client),
    client, d-m-Y dates (converted on submit); periods. A search or filter opens the first step
    with results.
--}}
@extends('layouts.admin')

@section('title', 'Tickets à livrer')

@section('content')
    @php
        $user = auth()->user();
        $confirmsDelivery = $user->confirmsDeliveries();
        $releasesDelivery = $user->can('ticket.delivery.admin_confirm');
        $filters = (array) request()->input('appFilter', []);
        $kept = array_filter(\Illuminate\Support\Arr::only($filters, ['GetClient']), fn ($value) => $value !== null && $value !== '');
        $toPicker = fn (?string $date): string => $date && \Illuminate\Support\Carbon::hasFormat($date, 'd-m-Y') ? \Illuminate\Support\Carbon::createFromFormat('d-m-Y', $date)->format('Y-m-d') : '';
        $range = fn ($start, $end): array => ['GetStartDate' => $start->format('d-m-Y'), 'GetEndDate' => $end->format('d-m-Y')];
        $periods = [
            ['label' => 'Trimestre 1', 'filter' => ['GetPeriod' => 1]],
            ['label' => 'Trimestre 2', 'filter' => ['GetPeriod' => 2]],
            ['label' => 'Trimestre 3', 'filter' => ['GetPeriod' => 3]],
            ['label' => 'Trimestre 4', 'filter' => ['GetPeriod' => 4]],
            ['label' => 'Ce mois', 'filter' => $range(now()->startOfMonth(), now()->endOfMonth())],
            ['label' => 'Année en cours', 'filter' => $range(now()->startOfYear(), now()->endOfYear())],
        ];
        $hasFilters = $filters !== [] || $search !== '';
        $listUrl = route('admin:tickets.livrable');
        $stepUrl = route('admin:tickets.livrable', ['etape' => $step['key']]);
        $total = $tickets->total();
    @endphp

    <div class="space-y-6" x-data="{ delivery: { ticket: '', code: '' }, openDelivery(ticket, code) { this.delivery = { ticket, code }; document.getElementById('confirm-delivery').showModal(); } }">
        <x-admin.page-header title="Tickets à livrer" description="Les tickets réparés, non réparables ou dont le devis a été refusé, prêts à sortir." />

        <section aria-labelledby="delivery-filters-title" class="admin-card space-y-4 p-5">
            <h2 id="delivery-filters-title" class="sr-only">Recherche et filtres</h2>

            <form method="GET" action="{{ $listUrl }}" role="search" class="space-y-4"
                x-on:submit="
                    const toFilter = (value) => value ? value.split('-').reverse().join('-') : '';
                    $refs.startDate.value = toFilter($el.elements.namedItem('start')?.value);
                    $refs.endDate.value = toFilter($el.elements.namedItem('end')?.value);
                    for (const field of $el.elements) {
                        if (field.name && (field.value === '' || field.name === 'start' || field.name === 'end')) {
                            field.disabled = true;
                        }
                    }
                ">
                <input type="hidden" name="appFilter[GetStartDate]" x-ref="startDate">
                <input type="hidden" name="appFilter[GetEndDate]" x-ref="endDate">
                <x-admin.form-input name="q" type="search" label="Rechercher un ticket" :value="$search" placeholder="Numéro, appareil, référence ou client" class="sm:w-96" />
                <div class="grid gap-4 md:grid-cols-3">
                    <x-admin.form-select2 name="appFilter[GetClient]" label="Client" :options="$clients->pluck('entreprise', 'id')->all()" :value="(string) ($filters['GetClient'] ?? '')" placeholder="Tous les clients" />
                    <x-admin.date-picker name="start" label="Du" :value="$toPicker($filters['GetStartDate'] ?? null)" />
                    <x-admin.date-picker name="end" label="Au" :value="$toPicker($filters['GetEndDate'] ?? null)" />
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <x-admin.button type="submit" variant="secondary" icon="search">Rechercher</x-admin.button>
                    @if ($hasFilters)
                        <x-admin.button href="{{ $stepUrl }}" variant="ghost">Effacer</x-admin.button>
                    @endif
                </div>
            </form>

            <nav class="flex flex-wrap gap-2 border-t border-line pt-4" aria-label="Périodes">
                @foreach ($periods as $period)
                    @php($isActive = array_intersect_assoc(array_map('strval', $period['filter']), array_map('strval', $filters)) === array_map('strval', $period['filter']))
                    <x-admin.button href="{{ $listUrl.'?'.http_build_query(array_filter(['q' => $search, 'appFilter' => [...$kept, ...$period['filter']]])) }}" size="sm" :variant="$isActive ? 'primary' : 'secondary'" :aria-current="$isActive ? 'true' : null">{{ $period['label'] }}</x-admin.button>
                @endforeach
            </nav>
        </section>

        <x-tickets.step-cards :steps="$steps" :step="$step" route="admin:tickets.livrable" />

        <section aria-labelledby="delivery-list-title" class="space-y-4">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="delivery-list-title" class="admin-section-title">{{ $step['label'] }}</h2>
                <p class="text-small text-fg-muted"><span class="tabular-nums">{{ $total }}</span> {{ $total > 1 ? 'tickets' : 'ticket' }}</p>
            </div>

            @if ($tickets->isEmpty())
                <div class="admin-card">
                    @if ($hasFilters)
                        <x-admin.empty-state icon="search" title="Aucun résultat" description="Aucun ticket de cette étape ne correspond à votre recherche.">
                            <x-admin.button href="{{ $stepUrl }}" variant="secondary">Tout afficher</x-admin.button>
                        </x-admin.empty-state>
                    @else
                        <x-admin.empty-state icon="truck" title="Aucun ticket à livrer" description="Aucun ticket n’attend de sortie à cette étape." />
                    @endif
                </div>
            @else
                <x-admin.table :headers="['Ticket', 'Appareil', 'Technicien', 'Entrée', 'Délai', '']">
                    @foreach ($tickets as $ticket)
                        @php($sla = \App\Support\TicketSla::current($ticket))
                        <tr @class(['bg-status-danger-soft' => $sla['overdue'] ?? false])>
                            <td><a href="{{ $ticket->url }}" class="font-medium tabular-nums hover:underline">{{ $ticket->code }}</a></td>
                            <td class="whitespace-normal">
                                <span class="block font-medium text-fg">{{ $ticket->article }}</span>
                                <span class="block text-small text-fg-muted">{{ optional($ticket->client)->entreprise }}</span>
                            </td>
                            <td>{{ optional($ticket->technicien)->full_name }}</td>
                            <td><x-admin.date :value="$ticket->created_at" /></td>
                            <td><x-tickets.sla :sla="$sla" compact /></td>
                            <td class="text-end">
                                <div class="flex items-center justify-end gap-2">
                                    @if ($ticket->delivery_count)
                                        <x-admin.badge variant="neutral">Livré</x-admin.badge>
                                    @elseif ($ticket->livrable)
                                        @if ($confirmsDelivery)
                                            <x-admin.button size="sm" icon="truck" x-on:click="openDelivery({{ \Illuminate\Support\Js::from($ticket->uuid) }}, {{ \Illuminate\Support\Js::from((string) $ticket->code) }})">Confirmer la livraison</x-admin.button>
                                        @else
                                            <span class="text-caption text-fg-muted">Livraison autorisée</span>
                                        @endif
                                    @elseif ($releasesDelivery)
                                        <form method="POST" action="{{ route('admin:tickets.livrablePostAdmin') }}" onsubmit="return confirm(@js('Autoriser la livraison du ticket '.$ticket->code.' ?'))">
                                            @csrf
                                            <input type="hidden" name="ticket" value="{{ $ticket->uuid }}">
                                            <x-admin.button type="submit" size="sm" variant="secondary" icon="check">Autoriser la livraison</x-admin.button>
                                        </form>
                                    @else
                                        <span class="text-caption text-fg-muted">En attente d’autorisation</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </x-admin.table>

                {{ $tickets->links('pagination::admin') }}
            @endif
        </section>

        @if ($confirmsDelivery)
            <x-admin.modal id="confirm-delivery" title="Confirmer la livraison" description="Le ticket passe à « Livré » ; un appareil réparé reçoit une garantie de 3 mois.">
                <form id="confirm-delivery-form" method="POST" action="{{ route('admin:tickets.livrablePost') }}" class="grid gap-4">
                    @csrf
                    <input type="hidden" name="ticket" :value="delivery.ticket">
                    <p class="text-small text-fg">Ticket <span class="font-medium tabular-nums" x-text="delivery.code"></span></p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-admin.form-input name="date_end" type="date" label="Date de sortie" :value="now()->format('Y-m-d')" required />
                        <x-admin.form-select name="mode" label="Mode de sortie" :options="['parmoi' => 'Par moi', 'parclient' => 'Par le client']" placeholder="Choisir" required />
                    </div>
                    <x-admin.form-input name="info_client" label="Nom de la personne qui récupère" help="Si le client vient récupérer l’appareil." />
                    <x-admin.textarea name="notes" label="Note" rows="2" />
                </form>
                <x-slot:footer>
                    <x-admin.button variant="secondary" onclick="this.closest('dialog').close()">Annuler</x-admin.button>
                    <x-admin.button type="submit" form="confirm-delivery-form" icon="truck">Confirmer la livraison</x-admin.button>
                </x-slot:footer>
            </x-admin.modal>
        @endif
    </div>
@endsection
