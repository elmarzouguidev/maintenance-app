<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissions only (user decision 2026-12-01): every role but SuperAdmin goes.
 *
 * Each user first receives, as direct permissions, the permissions their roles gave them, so
 * nobody's access changes: every user's effective permissions are compared before and after,
 * and the migration fails (nothing deleted) if one differs. The removed roles (with their
 * permissions and users) are kept in removed_roles and the grants added here in
 * removed_role_grants, so down() puts everything back. The two permissions that managed roles
 * go too (kept in removed_roles_permissions for down()).
 *
 * Plain queries on the permission tables, not the models, so the migration keeps working
 * whatever the application code becomes.
 */
return new class extends Migration
{
    private const KEPT_ROLE = 'SuperAdmin';

    private const ROLE_PERMISSIONS = ['roles_permissions.roles.create', 'roles_permissions.roles.delete'];

    public function up(): void
    {
        Schema::create('removed_roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('public_name')->nullable();
            $table->string('guard_name');
            $table->json('permissions');
            $table->json('models');
            $table->timestamps();
        });

        Schema::create('removed_role_grants', function (Blueprint $table) {
            $table->id();
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->unsignedBigInteger('permission_id');
        });

        Schema::create('removed_roles_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('public_name')->nullable();
            $table->string('guard_name');
        });

        try {
            $this->move();
        } catch (Throwable $exception) {
            $this->dropBackupTables();

            throw $exception;
        }
    }

    public function down(): void
    {
        $this->restore();
        $this->dropBackupTables();
    }

    /**
     * The data part of up(), in one transaction (public so a test can run it without the table
     * changes, which would end its own transaction).
     */
    public function move(): void
    {
        DB::transaction(function (): void {
            $before = $this->effectivePermissions();

            $this->moveRolePermissionsToModels();
            $this->removeRolePermissions();

            if ($this->effectivePermissions() !== $before) {
                throw new RuntimeException('Moving the role permissions to the users would change someone\'s access: nothing was removed.');
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * The data part of down(): the removed permissions and roles come back with their users, the
     * grants added by move() go, and the backup rows are emptied.
     */
    public function restore(): void
    {
        DB::transaction(function (): void {
            foreach (DB::table('removed_roles_permissions')->get() as $permission) {
                DB::table('permissions')->insertOrIgnore([
                    'name' => $permission->name, 'public_name' => $permission->public_name, 'guard_name' => $permission->guard_name,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            foreach (DB::table('removed_roles')->get() as $removed) {
                $roleId = DB::table('roles')->insertGetId([
                    'name' => $removed->name, 'public_name' => $removed->public_name, 'guard_name' => $removed->guard_name,
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                $permissionIds = DB::table('permissions')->where('guard_name', $removed->guard_name)->whereIn('name', json_decode($removed->permissions, true))->pluck('id');
                DB::table('role_has_permissions')->insert($permissionIds->map(fn (int $permissionId): array => ['permission_id' => $permissionId, 'role_id' => $roleId])->all());
                DB::table('model_has_roles')->insert(collect(json_decode($removed->models, true))->map(fn (array $model): array => ['role_id' => $roleId, ...$model])->all());
            }

            foreach (DB::table('removed_role_grants')->get() as $grant) {
                DB::table('model_has_permissions')
                    ->where(['permission_id' => $grant->permission_id, 'model_type' => $grant->model_type, 'model_id' => $grant->model_id])
                    ->delete();
            }

            DB::table('removed_roles_permissions')->delete();
            DB::table('removed_role_grants')->delete();
            DB::table('removed_roles')->delete();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function dropBackupTables(): void
    {
        Schema::dropIfExists('removed_roles_permissions');
        Schema::dropIfExists('removed_role_grants');
        Schema::dropIfExists('removed_roles');
    }

    /**
     * Gives every model of each removed role the role's permissions directly (those it does not
     * hold yet, recorded in removed_role_grants), keeps the role in removed_roles, then deletes it.
     */
    private function moveRolePermissionsToModels(): void
    {
        $roles = DB::table('roles')->where('name', '!=', self::KEPT_ROLE)->get();

        foreach ($roles as $role) {
            $permissions = DB::table('role_has_permissions')
                ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                ->where('role_has_permissions.role_id', $role->id)
                ->get(['permissions.id', 'permissions.name']);
            $models = DB::table('model_has_roles')->where('role_id', $role->id)->get(['model_type', 'model_id']);

            foreach ($models as $model) {
                foreach ($permissions as $permission) {
                    $grant = ['permission_id' => $permission->id, 'model_type' => $model->model_type, 'model_id' => $model->model_id];

                    if (DB::table('model_has_permissions')->where($grant)->doesntExist()) {
                        DB::table('model_has_permissions')->insert($grant);
                        DB::table('removed_role_grants')->insert($grant);
                    }
                }
            }

            DB::table('removed_roles')->insert([
                'name' => $role->name,
                'public_name' => $role->public_name,
                'guard_name' => $role->guard_name,
                'permissions' => $permissions->pluck('name')->toJson(),
                'models' => $models->map(fn (object $model): array => (array) $model)->toJson(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('model_has_roles')->where('role_id', $role->id)->delete();
            DB::table('role_has_permissions')->where('role_id', $role->id)->delete();
            DB::table('roles')->where('id', $role->id)->delete();
        }
    }

    /**
     * The permissions that created and deleted roles have nothing left to manage (the access
     * check leaves them out).
     */
    private function removeRolePermissions(): void
    {
        $permissions = DB::table('permissions')->whereIn('name', self::ROLE_PERMISSIONS)->get();

        foreach ($permissions as $permission) {
            DB::table('removed_roles_permissions')->insert(['name' => $permission->name, 'public_name' => $permission->public_name, 'guard_name' => $permission->guard_name]);
            DB::table('model_has_permissions')->where('permission_id', $permission->id)->delete();
            DB::table('role_has_permissions')->where('permission_id', $permission->id)->delete();
            DB::table('permissions')->where('id', $permission->id)->delete();
        }
    }

    /**
     * Every model's effective permission ids (direct and through its roles), sorted, without the
     * role-management permissions removed here.
     *
     * @return array<string, list<int>>
     */
    private function effectivePermissions(): array
    {
        $ignored = DB::table('permissions')->whereIn('name', self::ROLE_PERMISSIONS)->pluck('id')->all();
        $direct = DB::table('model_has_permissions')->whereNotIn('permission_id', $ignored)->select(['model_type', 'model_id', 'permission_id']);
        $throughRoles = DB::table('model_has_roles')
            ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'model_has_roles.role_id')
            ->whereNotIn('role_has_permissions.permission_id', $ignored)
            ->select(['model_has_roles.model_type', 'model_has_roles.model_id', 'role_has_permissions.permission_id']);

        return $direct->union($throughRoles)->get()
            ->groupBy(fn (object $row): string => $row->model_type.'#'.$row->model_id)
            ->map(fn ($rows): array => $rows->pluck('permission_id')->map(fn ($id): int => (int) $id)->sort()->values()->all())
            ->sortKeys()
            ->all();
    }
};
