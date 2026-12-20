<?php

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * The move_role_permissions_to_users migration (user decision 2026-12-01: permissions only):
 * every role but SuperAdmin goes, each user keeping what their roles gave them as direct
 * permissions; the rollback puts the roles back. The test runs the migration's data steps
 * (move(), restore()): its table changes would end the test's transaction.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->migration = require database_path('migrations/2026_12_01_210628_move_role_permissions_to_users.php');

    // Back to the roles of 2026-11-25 (the presets migration), as on a database not migrated yet.
    $this->migration->restore();

    Permission::findOrCreate('roles_permissions.roles.create', 'admin');
    Permission::findOrCreate('client.browse', 'admin');

    $this->technician = User::factory()->create();
    $this->technician->assignRole('Technicien', 'SuperTechnicien');

    $this->reception = User::factory()->create();
    $this->reception->assignRole('Reception');
    $this->reception->givePermissionTo('client.browse');

    $this->superAdmin = User::factory()->create();
    $this->superAdmin->assignRole(Role::findOrCreate('SuperAdmin', 'admin'), 'Developper');
});

/**
 * @return list<string>
 */
function effectivePermissionNames(User $user): array
{
    return $user->fresh()->getAllPermissions()->pluck('name')->sort()->values()->all();
}

it('gives every user their role permissions directly and keeps only the SuperAdmin role', function () {
    $before = collect([$this->technician, $this->reception, $this->superAdmin])->map(fn (User $user): array => effectivePermissionNames($user));

    $colleaguesTicket = insertTicket(Client::factory()->create()->id, '1042', ['user_id' => User::factory()->create()->id]);

    $this->migration->move();

    expect(Role::pluck('name')->all())->toBe(['SuperAdmin'])
        ->and(collect([$this->technician, $this->reception, $this->superAdmin])->map(fn (User $user): array => effectivePermissionNames($user)))->toEqual($before)
        ->and($this->technician->fresh()->getRoleNames()->all())->toBe([])
        ->and($this->technician->fresh()->writesDiagnosticOf($colleaguesTicket))->toBeTrue()
        ->and($this->reception->fresh()->confirmsDeliveries())->toBeTrue()
        ->and($this->superAdmin->fresh()->getRoleNames()->all())->toBe(['SuperAdmin'])
        ->and(Permission::where('name', 'roles_permissions.roles.create')->exists())->toBeFalse();
});

it('puts the roles, their users and the removed permissions back on rollback', function () {
    $this->migration->move();
    $this->migration->restore();

    expect($this->technician->fresh()->getRoleNames()->sort()->values()->all())->toBe(['SuperTechnicien', 'Technicien'])
        ->and($this->technician->fresh()->getDirectPermissions())->toBeEmpty()
        ->and($this->reception->fresh()->getDirectPermissions()->pluck('name')->all())->toBe(['client.browse'])
        ->and($this->superAdmin->fresh()->getRoleNames()->sort()->values()->all())->toBe(['Developper', 'SuperAdmin'])
        ->and(Permission::where('name', 'roles_permissions.roles.create')->exists())->toBeTrue();
});
