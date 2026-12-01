<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;

/**
 * The permissions grouped by module for the user permissions page, in the order of the work
 * (tickets first). A permission's module is the start of its name ("invoices.edit" → invoices);
 * deliveries ("ticket.delivery.*") get their own group. Unknown modules come last, under their
 * name.
 */
class PermissionGroups
{
    /**
     * Module => heading, in display order.
     *
     * @var array<string, string>
     */
    public const LABELS = [
        'ticket' => 'Tickets',
        'diagnostic' => 'Diagnostics',
        'reparations' => 'Réparations',
        'ticket.delivery' => 'Livraisons',
        'warranty' => 'Garanties',
        'client' => 'Clients',
        'estimates' => 'Devis',
        'invoices' => 'Factures et avoirs',
        'payments' => 'Règlements',
        'bcommandes' => 'Bons de commande',
        'blivraison' => 'Bons de livraison',
        'providers' => 'Fournisseurs',
        'report' => 'Rapports',
        'dashboard' => 'Tableau de bord',
        'companies' => 'Sociétés',
        'admin' => 'Utilisateurs',
        'roles_permissions' => 'Permissions',
        'backup' => 'Sauvegardes',
        'imports' => 'Imports',
        'account' => 'Compte',
        'settings' => 'Paramètres',
    ];

    /**
     * Every permission of the guard, grouped: heading => permissions, sorted by name.
     *
     * @return Collection<string, Collection<int, Permission>>
     */
    public static function all(string $guard = 'admin'): Collection
    {
        $order = array_flip(array_keys(self::LABELS));

        return Permission::query()->where('guard_name', $guard)->orderBy('name')->get()
            ->groupBy(fn (Permission $permission): string => self::module($permission->name))
            ->sortBy(fn (Collection $permissions, string $module): string => sprintf('%03d-%s', $order[$module] ?? 999, $module))
            ->mapWithKeys(fn (Collection $permissions, string $module): array => [self::LABELS[$module] ?? ucfirst($module) => $permissions->values()]);
    }

    private static function module(string $name): string
    {
        return str_starts_with($name, 'ticket.delivery.') ? 'ticket.delivery' : strstr($name.'.', '.', true);
    }
}
