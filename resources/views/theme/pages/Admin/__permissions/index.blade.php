{{--
    A user's permissions (admin.permissions.manage), on their own page so the account form stays
    short. Checkboxes grouped by module (App\Support\PermissionGroups), each group with "Tout" and
    "Aucune" shortcuts; saving makes the ticked permissions exactly the user's (no roles since
    2026-12-01). A SuperAdmin also sees the "Super administrateur" switch, except on their own
    account (the server ignores it there too).
--}}
@extends('layouts.admin')

@section('title', 'Permissions de '.$admin->full_name)

@section('content')
    @php
        use App\Http\Controllers\Administration\Admin\AdminController;

        $viewer = auth()->user();
        $checked = old('permissions', $granted);
        $showsSuperAdminSwitch = $viewer->hasRole(AdminController::SUPER_ADMIN);
        $isOwnAccount = $admin->is($viewer);
    @endphp

    <div class="mx-auto w-full max-w-6xl space-y-6">
        <x-admin.page-header :title="$admin->full_name" eyebrow="Permissions" description="Cochez ce que cet utilisateur peut faire : seules ces permissions comptent."
            :breadcrumbs="[['label' => 'Utilisateurs', 'href' => route('admin:admins')], ['label' => $admin->full_name], ['label' => 'Permissions']]">
            @can('admin.edit')
                <x-slot:actions>
                    <x-admin.button href="{{ route('admin:admins.edit', $admin->uuid) }}" variant="secondary" icon="pencil">Modifier le compte</x-admin.button>
                </x-slot:actions>
            @endcan
        </x-admin.page-header>

        <x-messages.errors />

        <form method="POST" action="{{ route('admin:admins.syncPermissions', $admin->uuid) }}" class="space-y-6">
            @csrf
            @method('PUT')

            @if ($showsSuperAdminSwitch)
                <section class="admin-card p-5 sm:p-6" aria-label="Super administrateur">
                    <label @class(['flex items-start gap-3', 'cursor-pointer' => ! $isOwnAccount])>
                        <input type="checkbox" name="super_admin" value="1" class="peer sr-only" @checked(old('super_admin', $admin->hasRole(AdminController::SUPER_ADMIN))) @disabled($isOwnAccount)>
                        <span class="admin-switch mt-0.5" aria-hidden="true"></span>
                        <span>
                            <span class="block text-body font-medium text-fg">Super administrateur</span>
                            <span class="block text-small text-fg-muted">
                                @if ($isOwnAccount)
                                    Votre propre compte : vous ne pouvez pas retirer ce statut vous-même.
                                @else
                                    Accès à tout, quelles que soient les permissions cochées ci-dessous.
                                @endif
                            </span>
                        </span>
                    </label>
                </section>
            @endif

            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($groups as $label => $permissions)
                    <fieldset class="admin-card min-w-0 space-y-3 p-5" x-data>
                        <legend class="sr-only">{{ $label }}</legend>
                        <div class="flex items-center justify-between gap-3">
                            <h2 class="admin-section-title" aria-hidden="true">{{ $label }}</h2>
                            <div class="flex gap-1">
                                <x-admin.button type="button" size="sm" variant="ghost" aria-label="Tout cocher : {{ $label }}" x-on:click="$root.querySelectorAll('input[type=checkbox]').forEach((box) => box.checked = true)">Tout</x-admin.button>
                                <x-admin.button type="button" size="sm" variant="ghost" aria-label="Tout décocher : {{ $label }}" x-on:click="$root.querySelectorAll('input[type=checkbox]').forEach((box) => box.checked = false)">Aucune</x-admin.button>
                            </div>
                        </div>
                        @foreach ($permissions as $permission)
                            <label class="flex items-start gap-2 text-body">
                                <input type="checkbox" name="permissions[]" value="{{ $permission->name }}" class="admin-checkbox mt-0.5" @checked(in_array($permission->name, $checked, true))>
                                <span>{{ $permission->public_name ?: $permission->name }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                @endforeach
            </div>

            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <x-admin.button href="{{ route('admin:admins') }}" variant="secondary">Retour à la liste</x-admin.button>
                <x-admin.button type="submit" icon="check">Enregistrer les permissions</x-admin.button>
            </div>
        </form>
    </div>
@endsection
