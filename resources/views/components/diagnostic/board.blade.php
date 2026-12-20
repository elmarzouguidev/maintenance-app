{{--
    Diagnostic board: the steps of App\Support\DiagnosticBoard (x-tickets.step-cards), then the
    selected step's tickets, paginated on the server. $technician: "column" shows the technician,
    "me" also writes "Moi" for the current user's tickets. $filtered: a search or filters are
    applied (the empty state then offers to show everything).
--}}
@props(['steps', 'step', 'tickets', 'technician' => null, 'filtered' => false])

@php
    $headers = array_merge(['Ticket', 'Appareil'], $technician ? ['Technicien'] : [], ['Entrée', 'Délai', '']);
    $total = $tickets->total();
@endphp

<div class="space-y-6">
    <x-tickets.step-cards :steps="$steps" :step="$step" route="admin:diagnostic.index" />

    <section aria-labelledby="diagnostic-step-title" class="space-y-4">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="diagnostic-step-title" class="admin-section-title">{{ $step['phase'] ? $step['phase'].' : ' : '' }}{{ $step['label'] }}</h2>
            <p class="text-small text-fg-muted"><span class="tabular-nums">{{ $total }}</span> {{ $total > 1 ? 'tickets' : 'ticket' }}</p>
        </div>

        @if ($tickets->isEmpty())
            <div class="admin-card">
                @if ($filtered)
                    <x-admin.empty-state icon="search" title="Aucun résultat" description="Aucun ticket de cette étape ne correspond à votre recherche.">
                        <x-admin.button href="{{ route('admin:diagnostic.index', ['etape' => $step['key']]) }}" variant="secondary">Tout afficher</x-admin.button>
                    </x-admin.empty-state>
                @else
                    <x-admin.empty-state icon="inbox" title="Aucun ticket" description="Rien à traiter à cette étape." />
                @endif
            </div>
        @else
            <x-admin.table :headers="$headers">
                @foreach ($tickets as $ticket)
                    @php
                        $url = $ticket->{$step['url']};
                        $sla = \App\Support\TicketSla::current($ticket);
                    @endphp
                    <tr @class(['bg-status-danger-soft' => $sla['overdue'] ?? false])>
                        <td><a href="{{ $url }}" class="font-medium tabular-nums hover:underline">{{ $ticket->code }}</a></td>
                        <td class="whitespace-normal">
                            <span class="block font-medium text-fg">{{ $ticket->article }}</span>
                            <span class="block text-small text-fg-muted">{{ optional($ticket->client)->entreprise }}</span>
                        </td>
                        @if ($technician)
                            <td>{{ $technician === 'me' && $ticket->user_id === auth()->id() ? 'Moi' : optional($ticket->technicien)->full_name }}</td>
                        @endif
                        <td><x-admin.date :value="$ticket->created_at" /></td>
                        <td><x-tickets.sla :sla="$sla" compact /></td>
                        <td class="text-end">
                            @if ($step['action'])
                                <x-admin.button href="{{ $url }}" size="sm" variant="secondary">{{ $step['action'] }}</x-admin.button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>

            {{ $tickets->links('pagination::admin') }}
        @endif
    </section>
</div>
