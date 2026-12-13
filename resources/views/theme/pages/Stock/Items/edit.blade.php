{{--
    Edit a stock item (admin:stock:items.edit). Counters are read-only here: quantity only moves
    through movements (adjustments on the item page, ticket parts, receipts).
--}}
@extends('layouts.admin')

@section('title', 'Modifier '.$item->name)

@section('content')
    <div class="mx-auto w-full max-w-3xl space-y-6">
        <x-admin.page-header :title="$item->name" :eyebrow="'Article '.$item->reference"
            :breadcrumbs="[['label' => 'Stock', 'href' => route('admin:stock:items.index')], ['label' => $item->name]]" />

        <form method="POST" action="{{ route('admin:stock:items.update', $item->uuid) }}" class="admin-card space-y-6 p-5 sm:p-6">
            @csrf
            <x-messages.errors />

            <div class="grid gap-4 md:grid-cols-2">
                <x-admin.form-input name="reference" label="Référence" :value="(string) $item->reference" />
                <x-admin.form-input name="barcode" label="Code-barres" :value="(string) $item->barcode" />
                <x-admin.form-input name="name" label="Désignation" :value="$item->name" required class="md:col-span-2" />
                <x-admin.form-select name="stock_category_id" label="Catégorie" placeholder="Sans catégorie" :options="$categories->all()" :value="(string) $item->stock_category_id" />
                <x-admin.form-select name="provider_id" label="Fournisseur habituel" placeholder="Aucun" :options="$providers->all()" :value="(string) $item->provider_id" />
                <x-admin.form-input name="unit" label="Unité" :value="$item->unit" required />
                <x-admin.form-input name="purchase_price" type="number" step="0.01" min="0" label="Prix d’achat" :value="(string) $item->purchase_price" required />
                <x-admin.form-input name="selling_price" type="number" step="0.01" min="0" label="Prix de vente" :value="(string) $item->selling_price" required />
                <x-admin.form-input name="minimum_stock" type="number" step="0.01" min="0" label="Seuil minimum" :value="(string) $item->minimum_stock" required />
                <x-admin.textarea name="description" label="Description" :value="(string) $item->description" rows="3" class="md:col-span-2" />
                <label class="md:col-span-2 flex items-center gap-2 text-body text-fg">
                    <input type="checkbox" name="active" value="1" @checked($item->active) class="size-4 rounded border-line-strong">
                    Article actif
                </label>
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-line pt-6 sm:flex-row sm:justify-end">
                <x-admin.button href="{{ $item->url }}" variant="secondary">Retour à l’article</x-admin.button>
                <x-admin.button type="submit">Enregistrer</x-admin.button>
            </div>
        </form>
    </div>
@endsection
