{{--
    Stock items list (admin:stock:items.index): search (?q=) on reference/name/barcode, filters
    (category, state), 30 per page. The state links map to the dashboard cards.
--}}
@extends('layouts.admin')

@section('title', 'Articles de stock')

@section('content')
    @php
        $filters = [
            'state' => request('state'),
            'stock_category_id' => request('stock_category_id'),
        ];
        $hasFilters = ($search !== '') || filled($filters['state']) || filled($filters['stock_category_id']);
    @endphp

    <div class="space-y-6">
        <x-admin.page-header title="Articles de stock" description="Les pièces de rechange et produits, par ordre alphabétique.">
            <x-slot:actions>
                @can('stock.movements.browse')
                    <x-admin.button href="{{ route('admin:stock:movements.index') }}" variant="secondary" icon="arrows">Mouvements</x-admin.button>
                @endcan
                @can('stock.items.manage')
                    <x-admin.button href="{{ route('admin:stock:items.create') }}" icon="plus">Nouvel article</x-admin.button>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <form method="GET" action="{{ route('admin:stock:items.index') }}" role="search" class="admin-card space-y-4 p-5">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <x-admin.form-input name="q" type="search" label="Rechercher" :value="$search" placeholder="Référence, désignation, code-barres" />
                <x-admin.form-select name="stock_category_id" label="Catégorie" :placeholder="'Toutes les catégories'"
                    :options="$categories->pluck('name', 'id')->all()" :value="(string) $filters['stock_category_id']" />
                <x-admin.form-select name="state" label="État" :placeholder="'Tous les états'"
                    :options="['out' => 'Rupture de stock']" :value="(string) $filters['state']" />
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <x-admin.button type="submit" variant="secondary" icon="search">Rechercher</x-admin.button>
                @if ($hasFilters)
                    <x-admin.button href="{{ route('admin:stock:items.index') }}" variant="ghost">Effacer</x-admin.button>
                @endif
            </div>
        </form>

        <section aria-labelledby="stock-items-title" class="space-y-4">
            <h2 id="stock-items-title" class="sr-only">Liste des articles</h2>

            @if ($items->isEmpty())
                <div class="admin-card">
                    @if ($hasFilters)
                        <x-admin.empty-state icon="filter" title="Aucun résultat" description="Aucun article ne correspond à ces critères.">
                            <x-admin.button href="{{ route('admin:stock:items.index') }}" variant="secondary">Effacer les filtres</x-admin.button>
                        </x-admin.empty-state>
                    @else
                        <x-admin.empty-state icon="squares" title="Aucun article" description="Ajoutez le premier article de stock.">
                            @can('stock.items.manage')
                                <x-admin.button href="{{ route('admin:stock:items.create') }}" icon="plus">Nouvel article</x-admin.button>
                            @endcan
                        </x-admin.empty-state>
                    @endif
                </div>
            @else
                <x-admin.table :headers="['Référence', 'Désignation', 'Catégorie', 'Stock', 'Disponible', 'État', '']">
                    @foreach ($items as $item)
                        <tr>
                            <td class="font-medium tabular-nums">{{ $item->reference }}</td>
                            <td>
                                @php($thumb = $item->getFirstMediaUrl(\App\Models\Stock\StockItem::PHOTO_COLLECTION, 'thumb'))
                                <div class="flex items-center gap-3">
                                    @if ($thumb !== '')
                                        <img src="{{ $thumb }}" alt="Photo de {{ $item->name }}" class="size-10 shrink-0 rounded-control border border-line bg-surface-muted object-cover" loading="lazy">
                                    @endif
                                    <a href="{{ $item->url }}" class="font-medium text-fg hover:underline">{{ $item->name }}</a>
                                </div>
                            </td>
                            <td>{{ optional($item->category)->name ?: '—' }}</td>
                            <td class="tabular-nums">{{ rtrim(rtrim(number_format((float) $item->quantity, 2, ',', ' '), '0'), ',') }} {{ $item->unit }}</td>
                            <td class="tabular-nums">{{ rtrim(rtrim(number_format($item->availableQuantity(), 2, ',', ' '), '0'), ',') }}</td>
                            <td>
                                @if ($item->isOutOfStock())
                                    <x-admin.badge variant="danger">Rupture</x-admin.badge>
                                @else
                                    <x-admin.badge variant="success">OK</x-admin.badge>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="flex items-center justify-end gap-2">
                                    <x-admin.icon-button icon="eye" :label="'Voir '.$item->name" href="{{ $item->url }}" size="sm" />
                                    @can('stock.items.manage')
                                        <x-admin.icon-button icon="pencil" :label="'Modifier '.$item->name" href="{{ $item->edit_url }}" size="sm" />
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </x-admin.table>

                {{ $items->links('pagination::admin') }}
            @endif
        </section>
    </div>
@endsection
