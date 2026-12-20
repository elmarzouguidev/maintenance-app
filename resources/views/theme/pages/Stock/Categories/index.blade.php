{{-- Stock categories list (admin:stock:categories.index). --}}
@extends('layouts.admin')

@section('title', 'Catégories de stock')

@section('content')
    <div class="space-y-6">
        <x-admin.page-header title="Catégories de stock" description="Organisation des pièces de rechange et produits.">
            <x-slot:actions>
                @can('stock.categories.manage')
                    <x-admin.button href="{{ route('admin:stock:categories.create') }}" icon="plus">Nouvelle catégorie</x-admin.button>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <form method="GET" action="{{ route('admin:stock:categories.index') }}" role="search" class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <x-admin.form-input name="q" type="search" label="Rechercher une catégorie" :value="$search" placeholder="Nom de la catégorie" class="sm:w-80" />
            <div class="flex gap-3">
                <x-admin.button type="submit" variant="secondary" icon="search">Rechercher</x-admin.button>
                @if ($search !== '')
                    <x-admin.button href="{{ route('admin:stock:categories.index') }}" variant="ghost">Effacer</x-admin.button>
                @endif
            </div>
        </form>

        <section aria-labelledby="stock-categories-title" class="space-y-4">
            <h2 id="stock-categories-title" class="sr-only">Liste des catégories</h2>

            @if ($categories->isEmpty())
                <div class="admin-card">
                    <x-admin.empty-state icon="filter" title="Aucune catégorie" description="Créez une première catégorie de stock.">
                        @can('stock.categories.manage')
                            <x-admin.button href="{{ route('admin:stock:categories.create') }}" icon="plus">Nouvelle catégorie</x-admin.button>
                        @endcan
                    </x-admin.empty-state>
                </div>
            @else
                <x-admin.table :headers="['Nom', 'Description', 'Articles', 'Actif', '']">
                    @foreach ($categories as $category)
                        <tr>
                            <td class="font-medium">{{ $category->name }}</td>
                            <td class="text-fg-muted">{{ $category->description ?: '—' }}</td>
                            <td class="tabular-nums">{{ $category->items_count }}</td>
                            <td>
                                @if ($category->active)
                                    <x-admin.badge variant="success">Actif</x-admin.badge>
                                @else
                                    <x-admin.badge variant="neutral">Inactif</x-admin.badge>
                                @endif
                            </td>
                            <td class="text-end">
                                @can('stock.categories.manage')
                                    <div class="flex items-center justify-end gap-2">
                                        <x-admin.icon-button icon="pencil" :label="'Modifier '.$category->name" href="{{ $category->edit_url }}" size="sm" />
                                        <x-admin.delete-action :action="route('admin:stock:categories.destroy', $category->uuid)"
                                            :confirm="'Supprimer la catégorie '.$category->name.' ?'" />
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </x-admin.table>

                {{ $categories->links('pagination::admin') }}
            @endif
        </section>
    </div>
@endsection
