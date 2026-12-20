<?php

namespace App\Support;

use App\Constants\Status;

/**
 * The steps of the diagnostic board (admin:diagnostic.index), in workflow order: one ticket
 * status each, shown as a filter card with its count, the selected step's tickets listed below.
 *
 * - key: the ?etape= value;
 * - phase: the heading the step is grouped under (null: no heading);
 * - url: the Ticket attribute a row links to (diagnose_url, repear_url or ticket_url);
 * - action: the row button label, or null;
 * - newestFirst: work queues list the ticket waiting the longest first, finished steps the latest.
 *
 * @phpstan-type Step array{key: string, phase: ?string, label: string, status: int, icon: string, variant: string, url: string, action: ?string, newestFirst: bool}
 */
class DiagnosticBoard
{
    public const TICKETS_PER_PAGE = 20;

    /**
     * A technician's tickets (diagnostic.assigned.browse), or every assigned ticket for a
     * SuperTechnicien (diagnostic.manage_assigned).
     *
     * @return list<Step>
     */
    public static function technicianSteps(): array
    {
        return [
            ['key' => 'en-diagnostic', 'phase' => 'Diagnostic', 'label' => 'En diagnostic', 'status' => Status::EN_COURS_DE_DIAGNOSTIC, 'icon' => 'search', 'variant' => 'info', 'url' => 'diagnose_url', 'action' => 'Diagnostiquer', 'newestFirst' => false],
            ['key' => 'attente-devis', 'phase' => 'Diagnostic', 'label' => 'En attente de devis', 'status' => Status::EN_ATTENTE_DE_DEVIS, 'icon' => 'document', 'variant' => 'warning', 'url' => 'diagnose_url', 'action' => 'Voir le diagnostic', 'newestFirst' => false],
            ['key' => 'attente-bc', 'phase' => 'Diagnostic', 'label' => 'En attente de BC', 'status' => Status::EN_ATTENTE_DE_BON_DE_COMMAND, 'icon' => 'clock', 'variant' => 'warning', 'url' => 'ticket_url', 'action' => null, 'newestFirst' => false],
            ['key' => 'devis-refuses', 'phase' => 'Diagnostic', 'label' => 'Devis refusés', 'status' => Status::RETOUR_DEVIS_NON_CONFIRME, 'icon' => 'x-circle', 'variant' => 'danger', 'url' => 'diagnose_url', 'action' => 'Voir', 'newestFirst' => true],
            ['key' => 'a-reparer', 'phase' => 'Réparation', 'label' => 'À réparer', 'status' => Status::A_REPARER, 'icon' => 'inbox', 'variant' => 'primary', 'url' => 'repear_url', 'action' => 'Réparer', 'newestFirst' => false],
            ['key' => 'en-reparation', 'phase' => 'Réparation', 'label' => 'En réparation', 'status' => Status::EN_COURS_DE_REPARATION, 'icon' => 'wrench', 'variant' => 'info', 'url' => 'repear_url', 'action' => 'Continuer', 'newestFirst' => false],
            ['key' => 'repares', 'phase' => 'Réparation', 'label' => 'Réparés', 'status' => Status::PRET_A_ETRE_LIVRE, 'icon' => 'check-circle', 'variant' => 'success', 'url' => 'repear_url', 'action' => 'Voir la réparation', 'newestFirst' => true],
        ];
    }

    /**
     * The diagnosed tickets the administration handles (diagnostic.browse).
     *
     * @return list<Step>
     */
    public static function adminSteps(): array
    {
        return [
            ['key' => 'attente-devis', 'phase' => null, 'label' => 'En attente de devis', 'status' => Status::EN_ATTENTE_DE_DEVIS, 'icon' => 'document', 'variant' => 'warning', 'url' => 'ticket_url', 'action' => 'Traiter le ticket', 'newestFirst' => false],
            ['key' => 'attente-bc', 'phase' => null, 'label' => 'En attente de BC', 'status' => Status::EN_ATTENTE_DE_BON_DE_COMMAND, 'icon' => 'clock', 'variant' => 'warning', 'url' => 'ticket_url', 'action' => 'Traiter le ticket', 'newestFirst' => false],
            ['key' => 'non-reparables', 'phase' => null, 'label' => 'Non réparables', 'status' => Status::RETOUR_NON_REPARABLE, 'icon' => 'x-circle', 'variant' => 'danger', 'url' => 'ticket_url', 'action' => null, 'newestFirst' => true],
        ];
    }
}
