{{-- Create a warranty for a ticket that does not have one yet. --}}
@extends('layouts.admin')

@section('title', 'Nouvelle garantie')

@section('content')
    <div class="mx-auto w-full max-w-2xl space-y-6">
        <x-admin.page-header title="Nouvelle garantie"
            description="La garantie est rattachée à un ticket ; les tickets qui en ont déjà une ne sont pas proposés."
            :breadcrumbs="[['label' => 'Garanties', 'href' => route('admin:warranty.index')], ['label' => 'Nouvelle']]" />

        <form method="POST" action="{{ route('admin:warranty.store') }}" class="admin-card space-y-6 p-5 sm:p-6">
            @csrf
            <x-messages.errors />

            <div class="grid gap-4">
                <x-admin.form-select name="ticket" label="Ticket" required
                    :placeholder="count($tickets) ? 'Choisir le ticket' : 'Aucun ticket disponible'"
                    :options="$tickets" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-admin.date-picker name="start_at" label="Date de début" :value="old('start_at', now()->format('Y-m-d'))" required />
                    <x-admin.date-picker name="end_at" label="Date de fin" :value="old('end_at', now()->addMonths(3)->format('Y-m-d'))" required />
                </div>
                <x-admin.textarea name="description" label="Description" rows="3" placeholder="Conditions ou remarques sur la garantie" />

                <fieldset class="grid gap-3 rounded-panel border border-line p-4">
                    <legend class="px-1 text-small font-medium text-fg">Options</legend>
                    <input type="hidden" name="active" value="0">
                    <label class="flex items-center gap-2 text-body text-fg">
                        <input type="checkbox" name="active" value="1" class="admin-checkbox" @checked(filter_var(old('active', true), FILTER_VALIDATE_BOOLEAN))>
                        Garantie active
                    </label>
                    <input type="hidden" name="notify_admin" value="0">
                    <label class="flex items-center gap-2 text-body text-fg">
                        <input type="checkbox" name="notify_admin" value="1" class="admin-checkbox" @checked(filter_var(old('notify_admin', true), FILTER_VALIDATE_BOOLEAN))>
                        Alerter l’administration avant l’échéance
                    </label>
                    <input type="hidden" name="notify_client" value="0">
                    <label class="flex items-center gap-2 text-body text-fg">
                        <input type="checkbox" name="notify_client" value="1" class="admin-checkbox" @checked(filter_var(old('notify_client', false), FILTER_VALIDATE_BOOLEAN))>
                        Notifier le client avant l’échéance
                    </label>
                </fieldset>
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-line pt-6 sm:flex-row sm:justify-end">
                <x-admin.button href="{{ route('admin:warranty.index') }}" variant="secondary">Annuler</x-admin.button>
                <x-admin.button type="submit">Enregistrer</x-admin.button>
            </div>
        </form>
    </div>
@endsection
