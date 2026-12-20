{{-- Create a stock item (admin:stock:items.create). Optional opening balance = a StockService movement. --}}
@extends('layouts.admin')

@section('title', 'Nouvel article de stock')

@section('content')
    <div class="mx-auto w-full max-w-3xl space-y-6">
        <x-admin.page-header title="Nouvel article de stock"
            :breadcrumbs="[['label' => 'Stock', 'href' => route('admin:stock:items.index')], ['label' => 'Nouvel article']]" />

        <form method="POST" action="{{ route('admin:stock:items.store') }}" enctype="multipart/form-data" class="admin-card space-y-6 p-5 sm:p-6">
            @csrf
            <x-messages.errors />

            <div class="grid gap-4 md:grid-cols-2">
                <x-admin.form-input name="reference" label="Référence" help="Laisser vide pour une référence automatique (ART-00001)." />
                <x-admin.form-input name="barcode" label="Code-barres" />
                <x-admin.form-input name="name" label="Désignation" required class="md:col-span-2" />
                <x-admin.form-select name="stock_category_id" label="Catégorie" placeholder="Sans catégorie" :options="$categories->all()" />
                <x-admin.form-select name="provider_id" label="Fournisseur habituel" placeholder="Aucun" :options="$providers->all()" />
                <x-admin.form-input name="unit" label="Unité" value="unité" required />
                <x-admin.form-input name="initial_quantity" type="number" step="0.01" min="0" label="Stock initial" value="0" help="Enregistré comme mouvement « stock initial »." />
                <x-admin.form-input name="purchase_price" type="number" step="0.01" min="0" label="Prix d’achat" value="0" required />
                <x-admin.textarea name="description" label="Description" rows="3" class="md:col-span-2" />
                <div class="md:col-span-2">
                    <x-admin.file-upload name="photos[]" label="Photos" accept="image/jpeg,image/png,image/webp" multiple max-size="5 Mo"
                        hint="PNG, JPG ou WebP, 5 Mo au plus par photo (5 photos maximum)." />
                </div>
                <label class="md:col-span-2 flex items-center gap-2 text-body text-fg">
                    <input type="checkbox" name="active" value="1" checked class="size-4 rounded border-line-strong">
                    Article actif
                </label>
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-line pt-6 sm:flex-row sm:justify-end">
                <x-admin.button href="{{ route('admin:stock:items.index') }}" variant="secondary">Annuler</x-admin.button>
                <x-admin.button type="submit">Enregistrer l’article</x-admin.button>
            </div>
        </form>
    </div>
@endsection
