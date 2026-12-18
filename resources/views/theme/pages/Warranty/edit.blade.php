{{--
    Edit a warranty: period, description, flags, and the links to the original ticket and its
    invoices. The covered ticket is fixed; editing never moves the warranty.
--}}
@extends('layouts.admin')

@section('title', 'Modifier la garantie')

@section('content')
    @php($ticket = $warranty->ticket)

    <div class="mx-auto w-full max-w-3xl space-y-6">
        <x-admin.page-header :title="'Garantie '.(optional($ticket)->code ?? '')"
            :breadcrumbs="[['label' => 'Garanties', 'href' => route('admin:warranty.index')], ['label' => optional($ticket)->code ?? 'Modifier']]">
            <x-slot:actions>
                <x-admin.status-badge :status="$warranty->state()" />
                @can('warranty.delete')
                    <x-admin.delete-action :action="route('admin:warranty.destroy', $warranty->uuid)"
                        :confirm="'Supprimer la garantie du ticket '.optional($ticket)->code.' ?'" />
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <section aria-labelledby="warranty-origin-title" class="admin-card space-y-4 p-5 sm:p-6">
            <h2 id="warranty-origin-title" class="admin-section-title">Ticket et facture d’origine</h2>

            @if ($ticket)
                <dl class="grid gap-4 sm:grid-cols-2">
                    <x-admin.detail-item label="Ticket">
                        <a href="{{ $ticket->url }}" class="font-medium tabular-nums text-accent hover:underline">{{ $ticket->code }}</a>
                    </x-admin.detail-item>
                    <x-admin.detail-item label="Client">{{ optional($ticket->client)->entreprise ?: '—' }}</x-admin.detail-item>
                    <x-admin.detail-item label="Article">{{ $ticket->article ?: '—' }}</x-admin.detail-item>
                    <x-admin.detail-item label="Facture(s)">
                        @forelse ($ticket->invoices as $invoice)
                            <a href="{{ $invoice->url }}" class="font-medium text-accent hover:underline">{{ $invoice->full_number }}</a>@if (! $loop->last)<span class="text-fg-muted">, </span>@endif
                        @empty
                            <span class="text-fg-muted">Aucune facture liée</span>
                        @endforelse
                    </x-admin.detail-item>
                </dl>
            @else
                <p class="text-small text-fg-muted">Le ticket d’origine n’existe plus.</p>
            @endif
        </section>

        <form method="POST" action="{{ route('admin:warranty.update', $warranty->uuid) }}" class="admin-card space-y-6 p-5 sm:p-6">
            @csrf
            @method('PUT')
            <x-messages.errors />

            <div class="grid gap-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-admin.date-picker name="start_at" label="Date de début" :value="$warranty->start_at?->format('Y-m-d')" required />
                    <x-admin.date-picker name="end_at" label="Date de fin" :value="$warranty->end_at?->format('Y-m-d')" required />
                </div>
                <x-admin.textarea name="description" label="Description" :value="(string) $warranty->description" rows="3" placeholder="Conditions ou remarques sur la garantie" />

                <fieldset class="grid gap-3 rounded-panel border border-line p-4">
                    <legend class="px-1 text-small font-medium text-fg">Options</legend>
                    <input type="hidden" name="active" value="0">
                    <label class="flex items-center gap-2 text-body text-fg">
                        <input type="checkbox" name="active" value="1" class="admin-checkbox" @checked(filter_var(old('active', $warranty->active), FILTER_VALIDATE_BOOLEAN))>
                        Garantie active
                    </label>
                    <input type="hidden" name="notify_admin" value="0">
                    <label class="flex items-center gap-2 text-body text-fg">
                        <input type="checkbox" name="notify_admin" value="1" class="admin-checkbox" @checked(filter_var(old('notify_admin', $warranty->notify_admin), FILTER_VALIDATE_BOOLEAN))>
                        Alerter l’administration avant l’échéance
                    </label>
                    <input type="hidden" name="notify_client" value="0">
                    <label class="flex items-center gap-2 text-body text-fg">
                        <input type="checkbox" name="notify_client" value="1" class="admin-checkbox" @checked(filter_var(old('notify_client', $warranty->notify_client), FILTER_VALIDATE_BOOLEAN))>
                        Notifier le client avant l’échéance
                    </label>
                </fieldset>
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-line pt-6 sm:flex-row sm:justify-end">
                <x-admin.button href="{{ route('admin:warranty.index') }}" variant="secondary">Retour</x-admin.button>
                <x-admin.button type="submit">Enregistrer</x-admin.button>
            </div>
        </form>
    </div>
@endsection
