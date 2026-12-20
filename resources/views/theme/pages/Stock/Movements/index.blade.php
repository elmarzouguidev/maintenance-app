{{--
    Stock movement history (admin:stock:movements.index): read-only, searchable, filterable by
    item, type and date range. Movements are never edited here.
--}}
@extends('layouts.admin')

@section('title', 'Mouvements de stock')

@section('content')
    @php
        $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',');
        $hasFilters = ($search !== '') || request()->filled('stock_item_id') || request()->filled('type') || request()->filled('from') || request()->filled('to');
    @endphp

    <div class="space-y-6">
        <x-admin.page-header title="Mouvements de stock" description="Historique complet et immuable des entrées, sorties, réservations et consommations.">
            <x-slot:actions>
                <x-admin.button href="{{ route('admin:stock:home') }}" variant="secondary" icon="squares">Tableau de bord</x-admin.button>
            </x-slot:actions>
        </x-admin.page-header>

        <form method="GET" action="{{ route('admin:stock:movements.index') }}" role="search" class="admin-card space-y-4 p-5">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
                <x-admin.form-input name="q" type="search" label="Rechercher" :value="$search" placeholder="Article ou motif" />
                <x-admin.form-select name="stock_item_id" label="Article" placeholder="Tous les articles"
                    :options="$items->mapWithKeys(fn ($i) => [$i->id => $i->reference.' — '.$i->name])->all()" :value="(string) request('stock_item_id')" />
                <x-admin.form-select name="type" label="Type" placeholder="Tous les types" :options="$types->all()" :value="(string) request('type')" />
                <x-admin.date-picker name="from" label="Du" :value="(string) request('from')" />
                <x-admin.date-picker name="to" label="Au" :value="(string) request('to')" />
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <x-admin.button type="submit" variant="secondary" icon="search">Filtrer</x-admin.button>
                @if ($hasFilters)
                    <x-admin.button href="{{ route('admin:stock:movements.index') }}" variant="ghost">Effacer</x-admin.button>
                @endif
            </div>
        </form>

        <section aria-labelledby="stock-movements-title" class="space-y-4">
            <h2 id="stock-movements-title" class="sr-only">Liste des mouvements</h2>

            @if ($movements->isEmpty())
                <div class="admin-card">
                    <x-admin.empty-state icon="arrows" title="Aucun mouvement" description="Aucun mouvement ne correspond à ces critères." />
                </div>
            @else
                <x-admin.table :headers="['Date', 'Article', 'Type', 'Sens', 'Quantité', 'Motif', 'Source', 'Par']">
                    @foreach ($movements as $movement)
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
                            <td class="tabular-nums">{{ $qty($movement->quantity) }}</td>
                            <td class="text-fg-muted">{{ $movement->note ?: '—' }}</td>
                            <td class="text-small text-fg-muted">
                                @if ($movement->source)
                                    {{ class_basename($movement->source_type) }} #{{ $movement->source_id }}
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ optional($movement->user)->full_name ?: '—' }}</td>
                        </tr>
                    @endforeach
                </x-admin.table>

                {{ $movements->links('pagination::admin') }}
            @endif
        </section>
    </div>
@endsection
