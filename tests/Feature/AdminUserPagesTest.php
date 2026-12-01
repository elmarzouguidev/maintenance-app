<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * User management (theme/pages/Admin) with permissions only: the list (admin.browse), the account
 * (admin.create, admin.edit), the permissions on their own page (admin.permissions.manage),
 * delete for a SuperAdmin. A SuperAdmin's account is changed by a SuperAdmin only.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    useFakeViteServer();

    $this->superAdmin = User::factory()->create(['prenom' => 'Sara', 'nom' => 'Alaoui']);
    $this->superAdmin->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));
    Permission::findOrCreate('invoices.browse', 'admin')->update(['public_name' => 'Voir les factures']);
    Permission::findOrCreate('invoices.edit', 'admin')->update(['public_name' => 'Modifier les factures']);
});

function managedUser(array $permissions = ['invoices.browse'], array $attributes = []): User
{
    return userWithPermissions($permissions, ['prenom' => 'Karim', 'nom' => 'Tazi', 'telephone' => '0612345678', 'public_password' => 'secret-karim', ...$attributes]);
}

it('lists the users with their permission count, and every action and password for a SuperAdmin', function () {
    $karim = managedUser();

    $this->actingAs($this->superAdmin)
        ->get(route('admin:admins'))
        ->assertOk()
        ->assertSee('<title>Utilisateurs - CASAMAINTENANCE</title>', false)
        ->assertSee('Super administrateur')
        ->assertSee('1</span> permission', false)
        ->assertSee('secret-karim')
        ->assertSee('href="'.route('admin:admins.create').'"', false)
        ->assertSee('href="'.route('admin:admins.edit', $karim->uuid).'"', false)
        ->assertSee('href="'.route('admin:admins.permissions', $karim->uuid).'"', false)
        ->assertSee('action="'.route('admin:admins.delete', ['adminId' => $karim->uuid]).'"', false);
});

it('opens the list to admin.browse, without passwords or actions the user has no permission for', function () {
    $karim = managedUser();

    $this->actingAs(userWithPermissions(['admin.browse']))
        ->get(route('admin:admins'))
        ->assertOk()
        ->assertSee('Tazi Karim')
        ->assertDontSee('secret-karim')
        ->assertDontSee('href="'.route('admin:admins.create').'"', false)
        ->assertDontSee('href="'.route('admin:admins.edit', $karim->uuid).'"', false)
        ->assertDontSee('href="'.route('admin:admins.permissions', $karim->uuid).'"', false)
        ->assertDontSee('action="'.route('admin:admins.delete', ['adminId' => $karim->uuid]).'"', false);

    $this->actingAs(managedUser(attributes: ['email' => 'other@example.com', 'telephone' => '0611111111']))
        ->get(route('admin:admins'))
        ->assertForbidden();
});

it('masks the protected developer account and gives it no actions', function () {
    $developer = managedUser(attributes: ['email' => 'abdelgha4or@gmail.com']);

    $this->actingAs($this->superAdmin)
        ->get(route('admin:admins'))
        ->assertOk()
        ->assertDontSee('abdelgha4or@gmail.com')
        ->assertDontSee('href="'.route('admin:admins.edit', $developer->uuid).'"', false);

    $this->actingAs($this->superAdmin)->get(route('admin:admins.permissions', $developer->uuid))->assertForbidden();
});

it('creates a user without role or permission, then opens their permissions page', function () {
    $this->actingAs($this->superAdmin)
        ->get(route('admin:admins.create'))
        ->assertOk()
        ->assertDontSee('name="role"', false);

    $response = $this->actingAs($this->superAdmin)->post(route('admin:admins.createPost'), [
        'prenom' => 'Omar', 'nom' => 'Idrissi', 'email' => 'omar@example.com', 'telephone' => '0698765432', 'password' => 'secret-omar',
    ]);

    $omar = User::where('email', 'omar@example.com')->first();
    $response->assertRedirect(route('admin:admins.permissions', $omar->uuid));
    expect($omar->roles)->toBeEmpty()
        ->and($omar->permissions)->toBeEmpty();
});

it('edits the account on its own form, with a link to the permissions page', function () {
    $karim = managedUser();

    $this->actingAs($this->superAdmin)
        ->get(route('admin:admins.edit', $karim->uuid))
        ->assertOk()
        ->assertSee('<title>Modifier Tazi Karim - CASAMAINTENANCE</title>', false)
        ->assertSee('href="'.route('admin:admins.permissions', $karim->uuid).'"', false)
        ->assertDontSee('name="permissions[]"', false)
        ->assertDontSee('name="roles[]"', false);

    $this->actingAs($this->superAdmin)
        ->post(route('admin:admins.update', $karim->uuid), ['prenom' => 'Karim', 'nom' => 'Tazi', 'email' => 'karim@example.com', 'telephone' => '0612345678'])
        ->assertRedirect();

    expect($karim->fresh()->email)->toBe('karim@example.com')
        ->and($karim->fresh()->active)->toBeFalse()
        ->and($karim->fresh()->getPermissionNames()->all())->toBe(['invoices.browse']);
});

it('shows the permissions grouped by module and saves exactly the ticked ones', function () {
    $karim = managedUser();

    $this->actingAs($this->superAdmin)
        ->get(route('admin:admins.permissions', $karim->uuid))
        ->assertOk()
        ->assertSee('<title>Permissions de Tazi Karim - CASAMAINTENANCE</title>', false)
        ->assertSeeInOrder(['Factures et avoirs', 'Voir les factures', 'Modifier les factures'])
        ->assertSee('value="invoices.browse" class="admin-checkbox mt-0.5" checked', false)
        ->assertSee('name="super_admin"', false);

    $this->actingAs($this->superAdmin)
        ->put(route('admin:admins.syncPermissions', $karim->uuid), ['permissions' => ['invoices.edit']])
        ->assertRedirect()
        ->assertSessionHas('success');
    expect($karim->fresh()->getPermissionNames()->all())->toBe(['invoices.edit']);

    $this->actingAs($this->superAdmin)->put(route('admin:admins.syncPermissions', $karim->uuid), []);
    expect($karim->fresh()->getPermissionNames()->all())->toBe([]);
});

it('lets only a SuperAdmin make someone SuperAdmin, never undoing it on their own account', function () {
    $karim = managedUser();
    $manager = userWithPermissions(['admin.permissions.manage']);

    $this->actingAs($manager)
        ->get(route('admin:admins.permissions', $karim->uuid))
        ->assertOk()
        ->assertDontSee('name="super_admin"', false);
    $this->actingAs($manager)->put(route('admin:admins.syncPermissions', $karim->uuid), ['permissions' => ['invoices.browse'], 'super_admin' => '1']);
    expect($karim->fresh()->hasRole('SuperAdmin'))->toBeFalse();

    $this->actingAs($this->superAdmin)->put(route('admin:admins.syncPermissions', $karim->uuid), ['permissions' => ['invoices.browse'], 'super_admin' => '1']);
    expect($karim->fresh()->hasRole('SuperAdmin'))->toBeTrue();

    $this->actingAs($this->superAdmin)->put(route('admin:admins.syncPermissions', $this->superAdmin->uuid), ['permissions' => []]);
    expect($this->superAdmin->fresh()->hasRole('SuperAdmin'))->toBeTrue();
});

it('keeps a SuperAdmin account out of reach of a user who is not SuperAdmin', function () {
    $manager = userWithPermissions(['admin.browse', 'admin.edit', 'admin.permissions.manage']);
    $account = ['prenom' => 'Sara', 'nom' => 'Alaoui', 'email' => 'sara@example.com', 'telephone' => '0612345679', 'password' => 'Taken-over-1'];

    $this->actingAs($manager)->get(route('admin:admins.edit', $this->superAdmin->uuid))->assertForbidden();
    $this->actingAs($manager)->post(route('admin:admins.update', $this->superAdmin->uuid), $account)->assertForbidden();
    $this->actingAs($manager)->get(route('admin:admins.permissions', $this->superAdmin->uuid))->assertForbidden();
    $this->actingAs($manager)
        ->get(route('admin:admins'))
        ->assertDontSee('href="'.route('admin:admins.edit', $this->superAdmin->uuid).'"', false);
});

it('lets only a SuperAdmin call the delete action, which still keeps the user (BL-65)', function () {
    $karim = managedUser();

    $this->actingAs(userWithPermissions(['admin.browse', 'admin.delete']))
        ->delete(route('admin:admins.delete', ['adminId' => $karim->uuid]))
        ->assertForbidden();

    $this->actingAs($this->superAdmin)
        ->delete(route('admin:admins.delete', ['adminId' => $karim->uuid]))
        ->assertRedirect();

    expect($karim->fresh())->not->toBeNull();
});
