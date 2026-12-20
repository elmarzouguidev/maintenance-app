<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * The permissions pages were removed on 2026-12-01 (user decision: permissions are added in the
 * code, never from the dashboard), so the permissions that opened them go too. Nobody held them;
 * if someone did, they lose a page that no longer exists. down() recreates them, ungranted.
 */
return new class extends Migration
{
    /**
     * @var array<string, string>
     */
    private const PERMISSIONS = [
        'roles_permissions.browse' => 'Voir les rôles et permissions',
        'roles_permissions.permissions.create' => 'Créer une permission',
        'roles_permissions.permissions.delete' => 'Supprimer une permission',
    ];

    public function up(): void
    {
        $ids = DB::table('permissions')->whereIn('name', array_keys(self::PERMISSIONS))->pluck('id');

        DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (self::PERMISSIONS as $name => $publicName) {
            DB::table('permissions')->insertOrIgnore([
                'name' => $name, 'public_name' => $publicName, 'guard_name' => 'admin', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
