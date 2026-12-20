<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission to force close a ticket, following the app's permissions-only model (guard "admin").
 *
 * Additive and safe: the permission is created ungranted. Nobody gains access automatically; an
 * administrator ticks it per user on the existing permissions page, or the SuperAdmin bypass
 * (Gate::before) already covers SuperAdmin accounts. down() removes only the row this migration
 * added, and only when nobody holds it (a permission granted since must survive).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('permissions')->insertOrIgnore([
            'name' => 'ticket.close',
            'public_name' => 'Clôturer un ticket',
            'guard_name' => 'admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->where('guard_name', 'admin')->where('name', 'ticket.close')->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        $granted = DB::table('model_has_permissions')->whereIn('permission_id', $ids)->distinct()->pluck('permission_id')
            ->merge(DB::table('role_has_permissions')->whereIn('permission_id', $ids)->distinct()->pluck('permission_id'))
            ->unique();

        DB::table('permissions')->whereIn('id', $ids->diff($granted))->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
