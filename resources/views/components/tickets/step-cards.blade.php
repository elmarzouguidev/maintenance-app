{{--
    The steps of a ticket board (App\Support\TicketBoard) as kit filter cards: stats cards with
    href, the selected one marked, grouped under their phase heading when they have one. Each
    link opens the step on $route, keeping the search and filters and going back to page 1.
--}}
@props(['steps', 'step', 'route'])

@php
    $keptQuery = request()->except('page', 'etape');
    $phases = collect($steps)->groupBy(fn (array $item): string => (string) ($item['phase'] ?? ''));
@endphp

<nav aria-label="Étapes" {{ $attributes->class(['space-y-5']) }}>
    @foreach ($phases as $phase => $phaseSteps)
        <div class="space-y-3">
            @if ($phase !== '')
                <h2 class="admin-section-title">{{ $phase }}</h2>
            @endif
            <x-admin.stats-grid>
                @foreach ($phaseSteps as $item)
                    <x-admin.stats-card :title="$item['label']" :value="$item['count']" :icon="$item['icon']" :variant="$item['variant']"
                        href="{{ route($route, [...$keptQuery, 'etape' => $item['key']]) }}" :selected="$item['key'] === $step['key']" />
                @endforeach
            </x-admin.stats-grid>
        </div>
    @endforeach
</nav>
