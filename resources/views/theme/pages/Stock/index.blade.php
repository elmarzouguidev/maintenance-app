{{--
    Stock dashboard (admin:stock:home): headline figures, low/out-of-stock, recent movements.
    Uses the UI kit stat cards and tables; figures come from StockDashboardController, already
    computed in SQL.
--}}
@extends('layouts.admin')

@section('title', 'Stock')

@section('content')
    <div class="space-y-6">
        <x-admin.page-header title="Stock" description="Vue d’ensemble des pièces de rechange et des mouvements récents.">
            <x-slot:actions>
                @can('stock.items.manage')
                    <x-admin.button href="{{ route('admin:stock:items.create') }}" icon="plus">Nouvel article</x-admin.button>
                @endcan
                @can('stock.movements.browse')
                    <x-admin.button href="{{ route('admin:stock:movements.index') }}" variant="secondary" icon="arrows">Mouvements</x-admin.button>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.stats-grid>
            <x-admin.stats-card title="Articles" :value="$stats['items']" icon="squares" href="{{ route('admin:stock:items.index') }}" />
            <x-admin.stats-card title="Rupture de stock" :value="$stats['out']" variant="danger" icon="x-circle" href="{{ route('admin:stock:items.index', ['state' => 'out']) }}" />
            <x-admin.stats-card title="Stock faible" :value="$stats['low']" variant="warning" icon="warning" href="{{ route('admin:stock:items.index', ['state' => 'low']) }}" />
            <x-admin.stats-card title="Valeur du stock (achat)" :value="\App\Support\UiKit\Format::money($stats['value'])" variant="info" icon="banknotes" />
        </x-admin.stats-grid>

        <div class="grid gap-6 lg:grid-cols-2">
            <section aria-labelledby="stock-low-title" class="admin-card">
                <div class="admin-card-header">
                    <h2 id="stock-low-title" class="admin-section-title">Stock faible</h2>
                </div>
                <div class="admin-card-body">
                    @if ($lowStock->isEmpty())
                        <p class="text-small text-fg-muted">Aucun article sous le seuil minimum.</p>
                    @else
                        <ul class="divide-y divide-line">
                            @foreach ($lowStock as $item)
                                <li class="flex items-center justify-between gap-3 py-2.5">
                                    <a href="{{ $item->url }}" class="min-w-0">
                                        <p class="truncate font-medium text-fg hover:underline">{{ $item->name }}</p>
                                        <p class="text-small text-fg-muted tabular-nums">{{ $item->reference }} · {{ optional($item->category)->name }}</p>
                                    </a>
                                    <x-admin.badge variant="warning">{{ rtrim(rtrim(number_format((float) $item->quantity, 2, ',', ' '), '0'), ',') }} / {{ rtrim(rtrim(number_format((float) $item->minimum_stock, 2, ',', ' '), '0'), ',') }}</x-admin.badge>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>

            <section aria-labelledby="stock-out-title" class="admin-card">
                <div class="admin-card-header">
                    <h2 id="stock-out-title" class="admin-section-title">Rupture de stock</h2>
                </div>
                <div class="admin-card-body">
                    @if ($outOfStock->isEmpty())
                        <p class="text-small text-fg-muted">Aucun article en rupture.</p>
                    @else
                        <ul class="divide-y divide-line">
                            @foreach ($outOfStock as $item)
                                <li class="flex items-center justify-between gap-3 py-2.5">
                                    <a href="{{ $item->url }}" class="min-w-0">
                                        <p class="truncate font-medium text-fg hover:underline">{{ $item->name }}</p>
                                        <p class="text-small text-fg-muted tabular-nums">{{ $item->reference }} · {{ optional($item->category)->name }}</p>
                                    </a>
                                    <x-admin.badge variant="danger">0</x-admin.badge>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>
        </div>

        <section aria-labelledby="stock-recent-title" class="space-y-4">
            <h2 id="stock-recent-title" class="admin-section-title">Mouvements récents</h2>

            @if ($recentMovements->isEmpty())
                <div class="admin-card">
                    <x-admin.empty-state icon="arrows" title="Aucun mouvement" description="Les mouvements de stock apparaîtront ici." />
                </div>
            @else
                <x-admin.table :headers="['Date', 'Article', 'Type', 'Sens', 'Quantité', 'Par']">
                    @foreach ($recentMovements as $movement)
                        <tr>
                            <td><x-admin.date :value="$movement->occurred_at" /></td>
                            <td>
                                <a href="{{ $movement->item?->url ?? '#' }}" class="font-medium text-fg hover:underline">{{ $movement->item?->name ?? '—' }}</a>
                                <span class="block text-small text-fg-muted tabular-nums">{{ $movement->item?->reference }}</span>
                            </td>
                            <td><x-admin.status-badge :status="$movement->type" /></td>
                            <td>
                                @if ($movement->is_reservation)
                                    <x-admin.badge variant="warning">{{ $movement->isIncoming() ? 'Réservé' : 'Libéré' }}</x-admin.badge>
                                @else
                                    <x-admin.badge :variant="$movement->isIncoming() ? 'success' : 'danger'">{{ $movement->isIncoming() ? 'Entrée' : 'Sortie' }}</x-admin.badge>
                                @endif
                            </td>
                            <td class="tabular-nums">{{ rtrim(rtrim(number_format((float) $movement->quantity, 2, ',', ' '), '0'), ',') }}</td>
                            <td>{{ optional($movement->user)->full_name ?: '—' }}</td>
                        </tr>
                    @endforeach
                </x-admin.table>
            @endif
        </section>
    </div>
@endsection
