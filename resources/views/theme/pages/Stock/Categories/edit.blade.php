{{-- Edit a stock category. --}}
@extends('layouts.admin')

@section('title', 'Modifier '.$category->name)

@section('content')
    <div class="mx-auto w-full max-w-2xl space-y-6">
        <x-admin.page-header :title="$category->name"
            :breadcrumbs="[['label' => 'Catégories de stock', 'href' => route('admin:stock:categories.index')], ['label' => $category->name]]" />

        <form method="POST" action="{{ route('admin:stock:categories.update', $category->uuid) }}" class="admin-card space-y-6 p-5 sm:p-6">
            @csrf
            <x-messages.errors />

            <div class="grid gap-4">
                <x-admin.form-input name="name" label="Nom" :value="$category->name" required />
                <x-admin.form-input name="description" label="Description" :value="(string) $category->description" />
                <label class="flex items-center gap-2 text-body text-fg">
                    <input type="checkbox" name="active" value="1" @checked($category->active) class="size-4 rounded border-line-strong">
                    Catégorie active
                </label>
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-line pt-6 sm:flex-row sm:justify-end">
                <x-admin.button href="{{ route('admin:stock:categories.index') }}" variant="secondary">Retour</x-admin.button>
                <x-admin.button type="submit">Enregistrer</x-admin.button>
            </div>
        </form>
    </div>
@endsection
