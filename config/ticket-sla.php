<?php

use App\Constants\Status;

return [

    /*
     | Maximum time a ticket may stay in a status before it is overdue, in hours, keyed by
     | status id. The thresholds are read by App\Support\TicketSla (current stage age,
     | overdue highlighting on the boards and the dashboard, overdue count). A status that
     | is absent (or has a null / non-positive value) has no SLA.
     */
    'thresholds' => [
        Status::NON_TRAITE => 24,
        Status::EN_COURS_DE_DIAGNOSTIC => 48,
        Status::EN_ATTENTE_DE_DEVIS => 48,
        Status::EN_ATTENTE_DE_BON_DE_COMMAND => 72,
        Status::DEVIS_CONFIRME => 24,
        Status::A_REPARER => 48,
        Status::EN_COURS_DE_REPARATION => 72,
        Status::PRET_A_ETRE_LIVRE => 48,
        Status::PRET_A_ETRE_FACTURE => 48,
    ],

];
