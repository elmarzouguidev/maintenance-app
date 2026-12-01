<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

/**
 * SuperAdmin is the only role (permissions only since 2026-12-01: the others were removed by the
 * move_role_permissions_to_users migration).
 */
class RoleSeeder extends Seeder
{
    protected array $roles = [
        ['name' => 'SuperAdmin', 'guard_name' => 'admin'],
    ];

    public function run()
    {
        foreach ($this->roles as $role) {
            Role::firstOrCreate($role);
        }
    }
}
