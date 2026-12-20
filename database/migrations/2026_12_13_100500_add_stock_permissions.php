<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Stock permissions, following the app's permissions-only model (guard "admin").
 *
 * Additive and safe: the permissions are created ungranted. Nobody gains access automatically;
 * an administrator ticks them per user on the existing permissions page, or the SuperAdmin
 * bypass (Gate::before) already covers the developer account. down() removes only the rows this
 * migration added, and only when nobody holds them (a permission granted since must survive).
 */
return new class extends Migration
{
    /**
     * @var array<string, string>
     */
    private const PERMISSIONS = [
        'stock.browse' => 'Voir le stock',
        'stock.items.manage' => 'Gérer les articles de stock',
        'stock.categories.manage' => 'Gérer les catégories de stock',
        'stock.movements.browse' => 'Voir les mouvements de stock',
        'stock.adjust' => 'Ajuster le stock (entrée / sortie manuelle)',
        'stock.receive' => 'Réceptionner une commande fournisseur',
        'stock.parts.manage' => 'Associer, consommer et retourner les pièces d’un ticket',
        'stock.reports.browse' => 'Voir les rapports de stock',
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $name => $publicName) {
            DB::table('permissions')->insertOrIgnore([
                'name' => $name,
                'public_name' => $publicName,
                'guard_name' => 'admin',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $names = array_keys(self::PERMISSIONS);

        $ids = DB::table('permissions')->where('guard_name', 'admin')->whereIn('name', $names)->pluck('id');

        // Only remove a permission nobody holds, so a later grant is never dropped silently.
        $granted = DB::table('model_has_permissions')->whereIn('permission_id', $ids)->distinct()->pluck('permission_id')
            ->merge(DB::table('role_has_permissions')->whereIn('permission_id', $ids)->distinct()->pluck('permission_id'))
            ->unique();

        $removable = $ids->diff($granted);

        DB::table('permissions')->whereIn('id', $removable)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
