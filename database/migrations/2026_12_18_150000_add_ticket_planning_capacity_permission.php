<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission to edit the weekly capacity of technicians on the planning board, following the
 * app's permissions-only model (guard "admin").
 *
 * Additive and safe: the permission is created ungranted. Nobody gains access automatically;
 * an administrator ticks it per user on the user permissions page, or the SuperAdmin bypass
 * (Gate::before) already covers the developer account. down() removes only the row this
 * migration added, and only when nobody holds it (a permission granted since must survive).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('permissions')->insertOrIgnore([
            'name' => 'ticket.planning.capacity',
            'public_name' => 'Gérer la capacité des techniciens',
            'guard_name' => 'admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $id = DB::table('permissions')
            ->where('guard_name', 'admin')
            ->where('name', 'ticket.planning.capacity')
            ->value('id');

        if ($id === null) {
            return;
        }

        // Only remove the permission when nobody holds it, so a later grant is never dropped silently.
        $granted = DB::table('model_has_permissions')->where('permission_id', $id)->exists()
            || DB::table('role_has_permissions')->where('permission_id', $id)->exists();

        if (! $granted) {
            DB::table('permissions')->where('id', $id)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
