<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * The permissions pages (theme/pages/PermissionRole) on the UI kit layout. The roles pages were
 * removed on 2026-12-01 (permissions only; SuperAdmin is the one role left).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    useFakeViteServer();

    $user = User::factory()->create();
    $user->assignRole(Role::create(['name' => 'SuperAdmin', 'guard_name' => $user->guard_name]));

    $this->actingAs($user);
});

it('renders the permissions page on the kit layout', function () {
    Permission::create(['name' => 'invoices.browse', 'guard_name' => 'admin']);

    $this->get(route('admin:permissions-roles.permissions'))
        ->assertOk()
        ->assertSee('<title>Permissions - CASAMAINTENANCE</title>', false)
        ->assertSee('http://vite.test/resources/css/ui-kit.css', false)
        ->assertDontSee('legacy', false)
        ->assertSee('invoices.browse')
        ->assertSee('Ajouter une permission')
        ->assertSee('action="'.route('admin:permissions-roles.add.permissions').'"', false);
});

it('shows the validation error next to the permission name', function () {
    $permissions = Permission::count();

    $this->followingRedirects()
        ->from(route('admin:permissions-roles.permissions'))
        ->post(route('admin:permissions-roles.add.permissions'), ['name' => ''])
        ->assertOk()
        ->assertSee('aria-invalid="true"', false);

    expect(Permission::count())->toBe($permissions);
});

it('paginates the permissions ten per page with the kit pager', function () {
    foreach (range(1, 11) as $number) {
        Permission::findOrCreate("module{$number}.browse", 'admin');
    }

    $this->get(route('admin:permissions-roles.permissions'))
        ->assertOk()
        ->assertSee('aria-current="page"', false)
        ->assertSee(route('admin:permissions-roles.permissions').'?page=2', false);
});

it('has no roles page any more', function () {
    expect(Route::has('admin:permissions-roles.index'))->toBeFalse();
});

it('shows the empty state when there is no permission', function () {
    Permission::query()->delete();

    $this->get(route('admin:permissions-roles.permissions'))
        ->assertOk()
        ->assertSee('Aucune permission')
        ->assertDontSee('admin-table', false);
});
