{{-- Create a stock category. --}}
@extends('layouts.admin')

@section('title', 'Nouvelle catégorie de stock')

@section('content')
    <div class="mx-auto w-full max-w-2xl space-y-6">
        <x-admin.page-header title="Nouvelle catégorie de stock"
            :breadcrumbs="[['label' => 'Catégories de stock', 'href' => route('admin:stock:categories.index')], ['label' => 'Nouvelle']]" />

        <form method="POST" action="{{ route('admin:stock:categories.store') }}" class="admin-card space-y-6 p-5 sm:p-6">
            @csrf
            <x-messages.errors />

            <div class="grid gap-4">
                <x-admin.form-input name="name" label="Nom" required />
                <x-admin.form-input name="description" label="Description" />
                <label class="flex items-center gap-2 text-body text-fg">
                    <input type="checkbox" name="active" value="1" checked class="size-4 rounded border-line-strong">
                    Catégorie active
                </label>
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-line pt-6 sm:flex-row sm:justify-end">
                <x-admin.button href="{{ route('admin:stock:categories.index') }}" variant="secondary">Annuler</x-admin.button>
                <x-admin.button type="submit">Enregistrer</x-admin.button>
            </div>
        </form>
    </div>
@endsection
