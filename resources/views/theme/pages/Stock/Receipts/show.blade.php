{{--
    Receive a purchase order into stock (admin:stock:receipts.show). One row per order line that is
    linked to a stock item; the "à réceptionner" column caps the input so a partial or repeated
    receipt never exceeds the ordered quantity. Submitting records receipt lines and stock-in
    movements (PurchaseReceiptService).
--}}
@extends('layouts.admin')

@section('title', 'Réception '.$command->full_number)

@section('content')
    @php
        $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',');
    @endphp

    <div class="mx-auto w-full max-w-5xl space-y-6">
        <x-admin.page-header :title="'Réception '.$command->full_number" :eyebrow="optional($command->provider)->entreprise"
            :breadcrumbs="[['label' => 'Bons de commande', 'href' => route('commercial:bcommandes.index')], ['label' => $command->full_number], ['label' => 'Réception']]">
            <x-slot:actions>
                <x-admin.button href="{{ $command->url }}" variant="secondary" icon="arrow-left">Retour au bon</x-admin.button>
            </x-slot:actions>
        </x-admin.page-header>

        @if ($lines->isEmpty())
            <div class="admin-card">
                <x-admin.empty-state icon="truck" title="Aucune ligne réceptionnable"
                    description="Aucune ligne de ce bon de commande n’est liée à un article de stock. Associez un article de stock aux lignes concernées pour pouvoir les réceptionner." />
            </div>
        @else
            <form method="POST" action="{{ route('admin:stock:receipts.store', $command->uuid) }}" class="admin-card space-y-5 p-5 sm:p-6">
                @csrf
                <x-messages.errors />

                <x-admin.table :headers="['Article', 'Commandé', 'Déjà reçu', 'À réceptionner', 'Quantité à recevoir']">
                    @foreach ($lines as $line)
                        @php($remaining = $remaining[$line->id] ?? 0.0)
                        <tr>
                            <td>
                                <p class="font-medium text-fg">{{ $line->stockItem?->name ?? '—' }}</p>
                                <p class="text-small text-fg-muted tabular-nums">{{ $line->stockItem?->reference }} · {{ $line->designation }}</p>
                            </td>
                            <td class="tabular-nums">{{ $qty($line->quantity) }}</td>
                            <td class="tabular-nums">{{ $qty($received[$line->id] ?? 0) }}</td>
                            <td class="tabular-nums font-medium">{{ $qty($remaining) }}</td>
                            <td class="w-40">
                                @if ($remaining > 0)
                                    <input type="number" name="quantities[{{ $line->id }}]" step="0.01" min="0" max="{{ $remaining }}" value="{{ $remaining }}"
                                        class="admin-form-input">
                                @else
                                    <x-admin.badge variant="success">Soldé</x-admin.badge>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-admin.table>

                <div class="grid gap-4 sm:grid-cols-12 sm:items-end">
                    <div class="sm:col-span-9">
                        <x-admin.form-input name="note" label="Note de réception" placeholder="Ex. bon de livraison fournisseur n°…" />
                    </div>
                    <div class="sm:col-span-3">
                        <x-admin.button type="submit" class="w-full" icon="truck">Réceptionner en stock</x-admin.button>
                    </div>
                </div>
                <p class="text-small text-fg-muted">La réception augmente le stock pour les quantités saisies. Une réception partielle est possible ; le reste demeure à recevoir.</p>
            </form>
        @endif
    </div>
@endsection
