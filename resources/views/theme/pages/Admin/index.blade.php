{{--
    Users (admin.browse): the kit list pattern. Each user shows "Super administrateur" or the
    number of their permissions (no roles since 2026-12-01). The password column (BL-61: kept in
    clear, a client requirement) is shown to SuperAdmins only, as when the page was theirs alone.
    Actions follow the permissions: account (admin.edit), permissions (admin.permissions.manage),
    delete (SuperAdmin; still does nothing on the server, BL-65). A SuperAdmin's account is only
    changed by a SuperAdmin; the developer's account has no action and a masked e-mail.
--}}
@extends('layouts.admin')

@section('title', 'Utilisateurs')

@section('content')
    @php
        use App\Http\Controllers\Administration\Admin\AdminController;

        $viewer = auth()->user();
        $viewerIsSuperAdmin = $viewer->hasRole(AdminController::SUPER_ADMIN);
        $canCreate = $viewer->can('admin.create');
        $canEdit = $viewer->can('admin.edit');
        $canManagePermissions = $viewer->can('admin.permissions.manage');
        $headers = array_merge(['Utilisateur', 'Statut', 'E-mail'], $viewerIsSuperAdmin ? ['Mot de passe'] : [], ['Ajouté le', '']);
    @endphp

    <div class="space-y-6">
        <x-admin.page-header title="Utilisateurs" description="Les comptes qui accèdent à l’application, avec leurs permissions.">
            @if ($canCreate)
                <x-slot:actions>
                    <x-admin.button href="{{ route('admin:admins.create') }}" icon="plus">Ajouter un utilisateur</x-admin.button>
                </x-slot:actions>
            @endif
        </x-admin.page-header>

        @if ($admins->isEmpty())
            <div class="admin-card">
                <x-admin.empty-state icon="users" title="Aucun utilisateur" description="Ajoutez le premier utilisateur." />
            </div>
        @else
            <x-admin.table :headers="$headers">
                @foreach ($admins as $admin)
                    @php
                        $isSuperAdmin = $admin->roles->contains('name', AdminController::SUPER_ADMIN);
                        $isProtected = $admin->email === AdminController::PROTECTED_EMAIL;
                        $isManageable = ! $isProtected && (! $isSuperAdmin || $viewerIsSuperAdmin);
                    @endphp
                    <tr>
                        <td>
                            <p class="font-medium text-fg">
                                @if ($isManageable && $canEdit)
                                    <a href="{{ route('admin:admins.edit', $admin->uuid) }}" class="hover:underline">{{ $admin->full_name }}</a>
                                @else
                                    {{ $admin->full_name }}
                                @endif
                            </p>
                            <p class="mt-1">
                                @if ($isSuperAdmin)
                                    <x-admin.badge>Super administrateur</x-admin.badge>
                                @else
                                    <span class="text-small text-fg-muted"><span class="tabular-nums">{{ $admin->permissions_count }}</span> {{ $admin->permissions_count > 1 ? 'permissions' : 'permission' }}</span>
                                @endif
                            </p>
                        </td>
                        <td>
                            @if ($admin->active)
                                Actif
                            @else
                                <span class="text-fg-muted">Désactivé (ne peut pas se connecter)</span>
                            @endif
                        </td>
                        <td>{{ $isProtected ? \Illuminate\Support\Str::mask($admin->email, '*', 2, 9) : $admin->email }}</td>
                        @if ($viewerIsSuperAdmin)
                            <td class="tabular-nums">{{ $admin->public_password }}</td>
                        @endif
                        <td><x-admin.date :value="$admin->created_at" /></td>
                        <td class="text-end">
                            @if ($isManageable)
                                <div class="flex items-center justify-end gap-2">
                                    @if ($canManagePermissions)
                                        <x-admin.icon-button icon="key" :label="'Permissions de '.$admin->full_name" href="{{ route('admin:admins.permissions', $admin->uuid) }}" size="sm" />
                                    @endif
                                    @if ($canEdit)
                                        <x-admin.icon-button icon="pencil" :label="'Modifier '.$admin->full_name" href="{{ route('admin:admins.edit', $admin->uuid) }}" size="sm" />
                                    @endif
                                    @if ($viewerIsSuperAdmin)
                                        <x-admin.delete-action :action="route('admin:admins.delete', ['adminId' => $admin->uuid])"
                                            :confirm="'Supprimer le compte de '.$admin->full_name.' ?'" />
                                    @endif
                                </div>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        @endif
    </div>
@endsection
