{{--
    Required-parts panel on a repair ticket (App\Services\Stock\TicketPartService). Shows the
    requested / reserved / consumed / returned roll-up per part, then a small form to add a part
    and one action row per part (réserver, libérer, consommer, retourner, retirer). Every action
    posts to admin:stock:tickets.parts.store with an `action` value; the service writes the
    stock movement and this panel never fabricates quantities.
--}}
@props(['ticket', 'items', 'manage' => false])

@php
    $parts = $ticket->stockParts()->get();
    // `manage` is passed from the ticket view as the policy result (TicketPolicy::manageStockParts);
    // fall back to the same policy here so the panel is never actionable without authorization.
    $canManage = $manage || auth()->user()->can('manageStockParts', $ticket);
    $movementUrl = route('admin:stock:tickets.parts.store', $ticket->uuid);
@endphp

<x-admin.detail-section title="Pièces de rechange" description="Pièces demandées, réservées, consommées et retournées pour ce ticket.">
    @if ($parts->isEmpty())
        <p class="text-small text-fg-muted">Aucune pièce associée à ce ticket.</p>
    @else
        <x-admin.table :headers="['Article', 'Demandée', 'Réservée', 'Consommée', 'Retournée', 'Disponible', '']">
            @foreach ($parts as $part)
                @php($pivot = $part->pivot)
                <tr>
                    <td>
                        <p class="font-medium text-fg">{{ $part->name }}</p>
                        <p class="text-small text-fg-muted tabular-nums">{{ $part->reference }}</p>
                    </td>
                    <td class="tabular-nums">{{ rtrim(rtrim(number_format((float) $pivot->requested_quantity, 2, ',', ' '), '0'), ',') }}</td>
                    <td class="tabular-nums">{{ rtrim(rtrim(number_format((float) $pivot->reserved_quantity, 2, ',', ' '), '0'), ',') }}</td>
                    <td class="tabular-nums">{{ rtrim(rtrim(number_format((float) $pivot->consumed_quantity, 2, ',', ' '), '0'), ',') }}</td>
                    <td class="tabular-nums">{{ rtrim(rtrim(number_format((float) $pivot->returned_quantity, 2, ',', ' '), '0'), ',') }}</td>
                    <td class="tabular-nums">{{ rtrim(rtrim(number_format($part->availableQuantity(), 2, ',', ' '), '0'), ',') }}</td>
                    <td class="text-end">
                        @if ($canManage)
                            <div class="flex flex-wrap items-center justify-end gap-1.5">
                                @php($outstanding = (float) $pivot->reserved_quantity)
                                @php($consumed = (float) $pivot->consumed_quantity)
                                @if ($outstanding > 0)
                                    <form method="POST" action="{{ $movementUrl }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="action" value="consume">
                                        <input type="hidden" name="stock_item_id" value="{{ $part->id }}">
                                        <input type="hidden" name="quantity" value="{{ $outstanding }}">
                                        <x-admin.button type="submit" size="sm" variant="secondary">Consommer</x-admin.button>
                                    </form>
                                    <form method="POST" action="{{ $movementUrl }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="action" value="release">
                                        <input type="hidden" name="stock_item_id" value="{{ $part->id }}">
                                        <input type="hidden" name="quantity" value="{{ $outstanding }}">
                                        <x-admin.button type="submit" size="sm" variant="ghost">Libérer</x-admin.button>
                                    </form>
                                @endif
                                @if ($consumed > 0)
                                    <form method="POST" action="{{ $movementUrl }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="action" value="return">
                                        <input type="hidden" name="stock_item_id" value="{{ $part->id }}">
                                        <input type="hidden" name="quantity" value="{{ $consumed }}">
                                        <x-admin.button type="submit" size="sm" variant="ghost">Retourner</x-admin.button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ $movementUrl }}" class="inline" onsubmit="return confirm(@js('Retirer cette pièce de la demande du ticket ?'));">
                                    @csrf
                                    <input type="hidden" name="action" value="forget">
                                    <input type="hidden" name="stock_item_id" value="{{ $part->id }}">
                                    <x-admin.button type="submit" size="sm" variant="ghost">Retirer</x-admin.button>
                                </form>
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    @endif

    @if ($canManage)
        <form method="POST" action="{{ $movementUrl }}" class="mt-5 grid gap-3 border-t border-line pt-5 sm:grid-cols-12 sm:items-end">
            @csrf
            <div class="sm:col-span-4">
                <x-admin.form-select name="stock_item_id" label="Ajouter une pièce" :placeholder="null" required
                    :options="$items->mapWithKeys(fn ($i) => [$i->id => $i->reference.' — '.$i->name])->all()" />
            </div>
            <div class="sm:col-span-2">
                <x-admin.form-input name="quantity" type="number" step="0.01" min="0.01" label="Quantité" value="1" required />
            </div>
            <div class="sm:col-span-3">
                <x-admin.form-select name="action" label="Action" :placeholder="null" required
                    :options="['request' => 'Demander', 'reserve' => 'Réserver', 'consume' => 'Consommer', 'release' => 'Libérer', 'return' => 'Retourner']" />
            </div>
            <div class="sm:col-span-2">
                <x-admin.form-input name="note" label="Note" />
            </div>
            <div class="sm:col-span-1">
                <x-admin.button type="submit" class="w-full">OK</x-admin.button>
            </div>
        </form>
        <p class="mt-2 text-small text-fg-muted">Demander n’agit pas sur le stock. Réserver immobilise une quantité disponible. Consommer déduit le stock physique.</p>
    @endif
</x-admin.detail-section>
