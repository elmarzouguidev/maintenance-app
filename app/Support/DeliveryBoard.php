<?php

namespace App\Support;

use App\Constants\Status;

/**
 * The steps of the tickets to deliver (admin:tickets.livrable), shown by TicketBoard: one ticket
 * status each, every step listed newest first (old tickets nobody collected would otherwise
 * fill the first pages).
 *
 * @phpstan-type Step array{key: string, phase: null, label: string, status: int, icon: string, variant: string}
 */
class DeliveryBoard
{
    public const TICKETS_PER_PAGE = 20;

    /**
     * @return list<Step>
     */
    public static function steps(): array
    {
        return [
            ['key' => 'repares', 'phase' => null, 'label' => 'Réparés', 'status' => Status::PRET_A_ETRE_LIVRE, 'icon' => 'check-circle', 'variant' => 'success'],
            ['key' => 'non-reparables', 'phase' => null, 'label' => 'Non réparables', 'status' => Status::RETOUR_NON_REPARABLE, 'icon' => 'x-circle', 'variant' => 'danger'],
            ['key' => 'devis-refuses', 'phase' => null, 'label' => 'Devis refusés', 'status' => Status::RETOUR_DEVIS_NON_CONFIRME, 'icon' => 'return', 'variant' => 'warning'],
        ];
    }
}
