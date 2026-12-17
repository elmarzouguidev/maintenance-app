{{--
    Stock item detail (admin:stock:items.show): figures, an adjustment form (in / out, a reason is
    mandatory) and the movement history. Adjustments post to admin:stock:items.adjust and write an
    immutable ledger row; this page just displays the result.
--}}
@extends('layouts.admin')

@section('title', 'Article '.$item->reference)

@section('content')
    @php
        $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',');
        $photos = $item->getMedia(\App\Models\Stock\StockItem::PHOTO_COLLECTION);
    @endphp

    <div class="mx-auto w-full max-w-7xl space-y-6">
        <x-admin.page-header :title="$item->name" :eyebrow="'Article '.$item->reference"
            :breadcrumbs="[['label' => 'Stock', 'href' => route('admin:stock:items.index')], ['label' => $item->reference]]">
            <x-slot:actions>
                @if ($item->isOutOfStock())
                    <x-admin.badge variant="danger">Rupture</x-admin.badge>
                @else
                    <x-admin.badge variant="success">En stock</x-admin.badge>
                @endif
                @can('stock.items.manage')
                    <x-admin.button href="{{ $item->edit_url }}" variant="secondary" icon="pencil">Modifier</x-admin.button>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.stats-grid>
            <x-admin.stats-card title="Stock physique" :value="$qty($item->quantity).' '.$item->unit" icon="squares" />
            <x-admin.stats-card title="Réservé" :value="$qty($item->reserved_quantity)" variant="warning" icon="inbox" />
            <x-admin.stats-card title="Disponible" :value="$qty($item->availableQuantity())" variant="info" icon="check-circle" />
        </x-admin.stats-grid>

        <x-admin.detail-page>
            <div class="admin-card p-5 sm:p-6">
                @if ($photos->isNotEmpty())
                    <x-admin.detail-section title="Photos" :description="$photos->count().' photo(s)'">
                        <x-photo-gallery :photos="$photos" thumb-conversion="thumb">
                            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ($photos as $index => $photo)
                                    <li class="overflow-hidden rounded-panel border border-line bg-surface-muted">
                                        <a href="{{ $photo->getFullUrl() }}" target="_blank" rel="noopener"
                                            x-on:click.prevent="open({{ $index }})"
                                            aria-label="Ouvrir la photo {{ $loop->iteration }} sur {{ $loop->count }} : {{ $photo->name }}"
                                            class="group block focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus">
                                            <img src="{{ $photo->getUrl('thumb') }}" alt="{{ $photo->name }}" class="aspect-square w-full object-cover transition-opacity duration-150 group-hover:opacity-90" loading="lazy">
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </x-photo-gallery>
                    </x-admin.detail-section>
                @endif

                <x-admin.detail-section title="Informations">
                    <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <x-admin.detail-item label="Référence"><span class="tabular-nums">{{ $item->reference }}</span></x-admin.detail-item>
                        <x-admin.detail-item label="Code-barres"><span class="tabular-nums">{{ $item->barcode ?: '—' }}</span></x-admin.detail-item>
                        <x-admin.detail-item label="Catégorie">{{ optional($item->category)->name ?: '—' }}</x-admin.detail-item>
                        <x-admin.detail-item label="Fournisseur habituel">{{ optional($item->provider)->entreprise ?: '—' }}</x-admin.detail-item>
                        <x-admin.detail-item label="Prix d’achat"><x-admin.amount :value="$item->purchase_price" /></x-admin.detail-item>
                        <x-admin.detail-item label="État">{{ $item->active ? 'Actif' : 'Inactif' }}</x-admin.detail-item>
                    </dl>
                    @if ($item->description)
                        <div class="mt-4 space-y-1">
                            <h3 class="admin-form-label">Description</h3>
                            <p class="text-body text-fg">{{ $item->description }}</p>
                        </div>
                    @endif
                </x-admin.detail-section>

                @can('stock.adjust')
                    <x-admin.detail-section title="Ajustement manuel" description="Chaque ajustement crée un mouvement permanent avec son motif.">
                        <form method="POST" action="{{ route('admin:stock:items.adjust', $item->uuid) }}" class="grid gap-4 sm:grid-cols-12 sm:items-end">
                            @csrf
                            <div class="sm:col-span-3">
                                <x-admin.form-select name="direction" label="Sens" :placeholder="null" required
                                    :options="['in' => 'Entrée (+)', 'out' => 'Sortie (−)']" />
                            </div>
                            <div class="sm:col-span-3">
                                <x-admin.form-input name="quantity" type="number" step="0.01" min="0.01" label="Quantité" required />
                            </div>
                            <div class="sm:col-span-5">
                                <x-admin.form-input name="note" label="Motif" required placeholder="Ex. inventaire, casse, retour fournisseur" />
                            </div>
                            <div class="sm:col-span-1">
                                <x-admin.button type="submit" variant="secondary" class="w-full">OK</x-admin.button>
                            </div>
                        </form>
                    </x-admin.detail-section>
                @endcan

                <x-admin.detail-section title="Mouvements" description="Les 50 derniers mouvements de cet article.">
                    @if ($movements->isEmpty())
                        <p class="text-small text-fg-muted">Aucun mouvement enregistré.</p>
                    @else
                        <x-admin.table :headers="['Date', 'Type', 'Sens', 'Quantité', 'Motif / référence', 'Par']">
                            @foreach ($movements as $movement)
                                <tr>
                                    <td><x-admin.date :value="$movement->occurred_at" /></td>
                                    <td><x-admin.status-badge :status="$movement->type" /></td>
                                    <td>
                                        @if ($movement->is_reservation)
                                            <x-admin.badge variant="warning">{{ $movement->isIncoming() ? 'Réservé' : 'Libéré' }}</x-admin.badge>
                                        @else
                                            <x-admin.badge :variant="$movement->isIncoming() ? 'success' : 'danger'">{{ $movement->isIncoming() ? 'Entrée' : 'Sortie' }}</x-admin.badge>
                                        @endif
                                    </td>
                                    <td class="tabular-nums">{{ $qty($movement->quantity) }}</td>
                                    <td>
                                        {{ $movement->note ?: '—' }}
                                        @if ($movement->source)
                                            <span class="block text-small text-fg-muted">{{ class_basename($movement->source_type) }} #{{ $movement->source_id }}</span>
                                        @endif
                                    </td>
                                    <td>{{ optional($movement->user)->full_name ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </x-admin.table>
                    @endif
                </x-admin.detail-section>

                <x-admin.detail-section title="Tickets liés" description="Tickets de réparation ayant utilisé ou réservé cet article.">
                    @if ($tickets->isEmpty())
                        <p class="text-small text-fg-muted">Aucun ticket lié.</p>
                    @else
                        <x-admin.table :headers="['Ticket', 'Client', 'Demandée', 'Réservée', 'Consommée', 'Retournée']">
                            @foreach ($tickets as $ticket)
                                <tr>
                                    <td class="font-medium tabular-nums">{{ $ticket->code }}</td>
                                    <td>{{ optional($ticket->client)->entreprise ?: '—' }}</td>
                                    <td class="tabular-nums">{{ $qty($ticket->pivot->requested_quantity) }}</td>
                                    <td class="tabular-nums">{{ $qty($ticket->pivot->reserved_quantity) }}</td>
                                    <td class="tabular-nums">{{ $qty($ticket->pivot->consumed_quantity) }}</td>
                                    <td class="tabular-nums">{{ $qty($ticket->pivot->returned_quantity) }}</td>
                                </tr>
                            @endforeach
                        </x-admin.table>
                    @endif
                </x-admin.detail-section>
            </div>
        </x-admin.detail-page>
    </div>
@endsection
