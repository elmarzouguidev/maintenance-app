{{--
    Diagnostic board: the steps of App\Support\DiagnosticBoard as kit filter cards (stats cards
    with href) grouped by phase, then the selected step's tickets, paginated on the server. Step
    links keep the filters and go back to page 1. $technician: "column" shows the technician,
    "me" also writes "Moi" for the current user's tickets. $filtered: filters are applied (the
    empty state then offers to clear them).
--}}
@props(['steps', 'step', 'tickets', 'technician' => null, 'filtered' => false])

@php
    $keptQuery = request()->except('page', 'etape');
    $phases = collect($steps)->groupBy(fn (array $item): string => (string) $item['phase']);
    $headers = array_merge(['Ticket', 'Appareil'], $technician ? ['Technicien'] : [], ['Entrée', '']);
    $total = $tickets->total();
@endphp

<div class="space-y-6">
    <nav aria-label="Étapes" class="space-y-5">
        @foreach ($phases as $phase => $phaseSteps)
            <div class="space-y-3">
                @if ($phase !== '')
                    <h2 class="admin-section-title">{{ $phase }}</h2>
                @endif
                <x-admin.stats-grid>
                    @foreach ($phaseSteps as $item)
                        <x-admin.stats-card :title="$item['label']" :value="$item['count']" :icon="$item['icon']" :variant="$item['variant']"
                            href="{{ route('admin:diagnostic.index', [...$keptQuery, 'etape' => $item['key']]) }}" :selected="$item['key'] === $step['key']" />
                    @endforeach
                </x-admin.stats-grid>
            </div>
        @endforeach
    </nav>

    <section aria-labelledby="diagnostic-step-title" class="space-y-4">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="diagnostic-step-title" class="admin-section-title">{{ $step['phase'] ? $step['phase'].' : ' : '' }}{{ $step['label'] }}</h2>
            <p class="text-small text-fg-muted"><span class="tabular-nums">{{ $total }}</span> {{ $total > 1 ? 'tickets' : 'ticket' }}</p>
        </div>

        @if ($tickets->isEmpty())
            <div class="admin-card">
                @if ($filtered)
                    <x-admin.empty-state icon="filter" title="Aucun résultat" description="Aucun ticket de cette étape ne correspond à ces filtres.">
                        <x-admin.button href="{{ route('admin:diagnostic.index', ['etape' => $step['key']]) }}" variant="secondary">Effacer les filtres</x-admin.button>
                    </x-admin.empty-state>
                @else
                    <x-admin.empty-state icon="inbox" title="Aucun ticket" description="Rien à traiter à cette étape." />
                @endif
            </div>
        @else
            <x-admin.table :headers="$headers">
                @foreach ($tickets as $ticket)
                    @php($url = $ticket->{$step['url']})
                    <tr>
                        <td><a href="{{ $url }}" class="font-medium tabular-nums hover:underline">{{ $ticket->code }}</a></td>
                        <td class="whitespace-normal">
                            <span class="block font-medium text-fg">{{ $ticket->article }}</span>
                            <span class="block text-small text-fg-muted">{{ optional($ticket->client)->entreprise }}</span>
                        </td>
                        @if ($technician)
                            <td>{{ $technician === 'me' && $ticket->user_id === auth()->id() ? 'Moi' : optional($ticket->technicien)->full_name }}</td>
                        @endif
                        <td><x-admin.date :value="$ticket->created_at" /></td>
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
