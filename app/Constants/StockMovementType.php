<?php

namespace App\Constants;

use App\Support\UiKit\BadgeVariant;
use App\Support\UiKit\HasStatusBadge;

/**
 * Type of a stock movement (stock_movements.type), shown with x-admin.status-badge. The type
 * explains *why* the quantity changed; `direction` (in/out) and `is_reservation` say *how* it hit
 * the counters. Kept as a string enum (not an int) because the table is new and self-documented.
 */
enum StockMovementType: string implements HasStatusBadge
{
    case Initial = 'initial';           // opening balance entered on the item
    case Receipt = 'receipt';           // goods received against a purchase order
    case ManualIn = 'manual_in';        // manual increase (adjustment)
    case ManualOut = 'manual_out';      // manual decrease (adjustment)
    case Consumption = 'consumption';   // part actually used on a repair ticket
    case Return = 'return';             // part returned to stock after consumption
    case Reservation = 'reservation';   // quantity held for a ticket
    case ReservationRelease = 'reservation_release'; // held quantity freed again
    case Correction = 'correction';     // correction of a wrong movement

    public function label(): string
    {
        return match ($this) {
            self::Initial => 'Stock initial',
            self::Receipt => 'Réception fournisseur',
            self::ManualIn => 'Entrée manuelle',
            self::ManualOut => 'Sortie manuelle',
            self::Consumption => 'Consommation réparation',
            self::Return => 'Retour de pièce',
            self::Reservation => 'Réservation',
            self::ReservationRelease => 'Libération de réservation',
            self::Correction => 'Correction',
        };
    }

    public function badgeVariant(): BadgeVariant
    {
        return match ($this) {
            self::Initial => BadgeVariant::INFO,
            self::Receipt => BadgeVariant::SUCCESS,
            self::ManualIn => BadgeVariant::SUCCESS,
            self::ManualOut => BadgeVariant::WARNING,
            self::Consumption => BadgeVariant::NEUTRAL,
            self::Return => BadgeVariant::INFO,
            self::Reservation => BadgeVariant::WARNING,
            self::ReservationRelease => BadgeVariant::NEUTRAL,
            self::Correction => BadgeVariant::DANGER,
        };
    }
}
