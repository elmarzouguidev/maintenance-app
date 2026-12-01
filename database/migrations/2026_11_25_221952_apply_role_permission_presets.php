<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Roles became permission presets on 2026-11-25: each role received the permissions the code
 * used to grant by its name, before the checks switched to permissions. Additive only.
 *
 * The data is frozen here (it lived in App\Support\RolePresets, removed with the roles on
 * 2026-12-01): a database that has not run this yet must still get exactly these grants, which
 * move_role_permissions_to_users then gives to the users directly.
 */
return new class extends Migration
{
    /**
     * @var array<string, string>
     */
    private const PERMISSIONS = [
        'ticket.browse' => 'Voir la liste des tickets',
        'ticket.read' => 'Voir un ticket',
        'ticket.work' => 'Recevoir des tickets à diagnostiquer ou réparer',
        'ticket.reassign' => 'Réaffecter un ticket',
        'ticket.photos.manage' => 'Ajouter et supprimer les photos d’un ticket',
        'ticket.delivery.browse' => 'Voir les tickets à livrer',
        'ticket.delivery.browse_all' => 'Voir tous les tickets à livrer',
        'ticket.delivery.confirm' => 'Confirmer une livraison',
        'ticket.delivery.admin_confirm' => 'Confirmer une livraison en tant qu’administrateur',
        'diagnostic.assigned.browse' => 'Voir les diagnostics affectés à soi',
        'diagnostic.edit' => 'Modifier un diagnostic',
        'diagnostic.send_report' => 'Envoyer un rapport de diagnostic',
        'diagnostic.manage_assigned' => 'Gérer les diagnostics affectés aux techniciens',
        'diagnostic.browse' => 'Voir les diagnostics',
        'diagnostic.confirm' => 'Confirmer un diagnostic',
        'reparations.assigned.browse' => 'Voir les réparations affectées à soi',
        'reparations.edit' => 'Modifier une réparation',
        'reparations.complete' => 'Terminer une réparation',
        'reparations.manage_assigned' => 'Gérer les réparations affectées aux techniciens',
        'dashboard.analytics.browse' => 'Voir les indicateurs financiers et analytiques',
        'report.read' => 'Voir un rapport',
        'report.clients.browse' => 'Voir le rapport clients',
        'companies.browse' => 'Voir la liste des sociétés',
        'companies.edit' => 'Modifier une société',
        'account.password.reset' => 'Réinitialiser son mot de passe par e-mail',
    ];

    /**
     * @var array<string, list<string>>
     */
    private const ROLES = [
        'Technicien' => [
            'ticket.work', 'ticket.browse', 'ticket.read',
            'diagnostic.assigned.browse', 'diagnostic.edit', 'diagnostic.send_report',
            'reparations.assigned.browse', 'reparations.edit', 'reparations.complete',
        ],
        'SuperTechnicien' => [
            'diagnostic.manage_assigned', 'diagnostic.edit', 'diagnostic.send_report',
            'reparations.manage_assigned', 'reparations.edit', 'reparations.complete',
        ],
        'Reception' => [
            'ticket.photos.manage', 'ticket.delivery.browse', 'ticket.delivery.confirm',
        ],
        'Admin' => [
            'ticket.delivery.browse_all', 'ticket.delivery.admin_confirm',
            'diagnostic.browse', 'diagnostic.confirm',
            'dashboard.analytics.browse', 'report.read', 'report.clients.browse',
            'companies.browse', 'companies.edit',
        ],
        'ASSISTANTE DIRECTEUR' => ['diagnostic.browse', 'account.password.reset'],
        'SECRETAIRE' => [],
        'Developper' => ['account.password.reset'],
        'ADMINISTRATEUR' => ['account.password.reset'],
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name => $publicName) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'admin'], ['public_name' => $publicName]);
        }

        foreach (self::ROLES as $roleName => $permissions) {
            Role::findOrCreate($roleName, 'admin')->givePermissionTo($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Additive data: the permissions stay, administrators may have granted them since.
    }
};
