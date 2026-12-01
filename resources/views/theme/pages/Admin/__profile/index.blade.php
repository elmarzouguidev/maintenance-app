{{--
    Edit a user's account (admin.edit): identity, password, "active" switch. The permissions have
    their own page (admins.permissions), linked from the header for admin.permissions.manage.
--}}
@extends('layouts.admin')

@section('title', 'Modifier '.$admin->full_name)

@section('content')
    <div class="mx-auto w-full max-w-3xl space-y-6">
        <x-admin.page-header :title="$admin->full_name" eyebrow="Modifier l’utilisateur"
            :breadcrumbs="[['label' => 'Utilisateurs', 'href' => route('admin:admins')], ['label' => $admin->full_name]]">
            @can('admin.permissions.manage')
                <x-slot:actions>
                    <x-admin.button href="{{ route('admin:admins.permissions', $admin->uuid) }}" variant="secondary" icon="key">Permissions</x-admin.button>
                </x-slot:actions>
            @endcan
        </x-admin.page-header>

        <form method="POST" action="{{ route('admin:admins.update', $admin->uuid) }}" class="admin-card space-y-6 p-5 sm:p-6">
            @csrf

            <h2 class="admin-section-title">Compte</h2>

            <div class="grid gap-4 md:grid-cols-2">
                <x-admin.form-input name="prenom" label="Prénom" :value="$admin->prenom" required autocomplete="off" />
                <x-admin.form-input name="nom" label="Nom" :value="$admin->nom" required autocomplete="off" />
                <x-admin.form-input name="email" type="email" label="E-mail" :value="$admin->email" required inputmode="email" autocomplete="off" />
                <x-admin.form-input name="telephone" type="tel" label="Téléphone" :value="(string) $admin->telephone" required inputmode="tel" autocomplete="off" help="Numéro marocain, ex. 0612345678." />
                <x-admin.form-input name="password" label="Nouveau mot de passe" autocomplete="off" help="Laissez vide pour garder le mot de passe actuel." />

                <label class="flex min-h-10 cursor-pointer items-center gap-3 self-end text-body font-medium text-fg">
                    <input type="checkbox" name="active" value="1" class="peer sr-only" @checked(old('active', $admin->active))>
                    <span class="admin-switch" aria-hidden="true"></span>
                    Compte actif (peut se connecter)
                </label>
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-line pt-6 sm:flex-row sm:justify-end">
                <x-admin.button href="{{ route('admin:admins') }}" variant="secondary">Retour à la liste</x-admin.button>
                <x-admin.button type="submit">Enregistrer</x-admin.button>
            </div>
        </form>
    </div>
@endsection
