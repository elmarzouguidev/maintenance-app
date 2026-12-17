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

        <form method="POST" action="{{ route('admin:stock:items.update', $item->uuid) }}" enctype="multipart/form-data" class="admin-card space-y-6 p-5 sm:p-6">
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
                <x-admin.textarea name="description" label="Description" :value="(string) $item->description" rows="3" class="md:col-span-2" />
                <div class="md:col-span-2">
                    <x-admin.file-upload name="photos[]" label="Ajouter des photos" accept="image/jpeg,image/png,image/webp" multiple max-size="5 Mo"
                        hint="PNG, JPG ou WebP, 5 Mo au plus par photo (5 photos maximum)." />
                </div>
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

        @php($photos = $item->getMedia(\App\Models\Stock\StockItem::PHOTO_COLLECTION))

        <section aria-labelledby="item-photos-title" class="space-y-4">
            <div>
                <h2 id="item-photos-title" class="admin-section-title">Photos existantes</h2>
                <p class="mt-1 text-small text-fg-muted">
                    @if ($photos->isEmpty())
                        Aucune photo pour cet article.
                    @else
                        {{ $photos->count() }} photo(s). Ajoutez-en de nouvelles avec le formulaire ci-dessus.
                    @endif
                </p>
            </div>

            @if ($photos->isNotEmpty())
                <x-photo-gallery :photos="$photos" thumb-conversion="thumb">
                    <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($photos as $index => $photo)
                            <li class="admin-card overflow-hidden">
                                <a href="{{ $photo->getFullUrl() }}" target="_blank" rel="noopener"
                                    x-on:click.prevent="open({{ $index }})"
                                    aria-label="Ouvrir la photo {{ $loop->iteration }} sur {{ $loop->count }} : {{ $photo->name }}"
                                    class="group block focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus">
                                    <img src="{{ $photo->getUrl('thumb') }}" alt="{{ $photo->name }}" class="aspect-video w-full object-cover transition-opacity duration-150 group-hover:opacity-90" loading="lazy">
                                </a>
                                <div class="flex items-start justify-between gap-3 p-4">
                                    <div class="min-w-0">
                                        <p class="truncate text-small font-medium text-fg">{{ $photo->name }}</p>
                                        <p class="text-caption text-fg-muted">{{ $photo->human_readable_size }}</p>
                                    </div>
                                    <x-admin.delete-action :action="route('admin:stock:items.photos.destroy', ['item' => $item->uuid, 'photo' => $photo->id])"
                                        :confirm="'Supprimer la photo '.$photo->name.' ?'" />
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </x-photo-gallery>
            @endif
        </section>
    </div>
@endsection
