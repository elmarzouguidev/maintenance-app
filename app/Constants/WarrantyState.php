<?php

namespace App\Constants;

use App\Support\UiKit\BadgeVariant;
use App\Support\UiKit\HasStatusBadge;

/**
 * What a warranty's active flag and period mean today (x-admin.status-badge): inactive,
 * not started yet, running, running but ending soon, or over.
 */
enum WarrantyState: string implements HasStatusBadge
{
    case Inactive = 'inactive';
    case Upcoming = 'upcoming';
    case Active = 'active';
    case ExpiringSoon = 'expiring-soon';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Inactive => 'Inactive',
            self::Upcoming => 'À venir',
            self::Active => 'Active',
            self::ExpiringSoon => 'Expire bientôt',
            self::Expired => 'Expirée',
        };
    }

    public function badgeVariant(): BadgeVariant
    {
        return match ($this) {
            self::Inactive => BadgeVariant::NEUTRAL,
            self::Upcoming => BadgeVariant::INFO,
            self::Active => BadgeVariant::SUCCESS,
            self::ExpiringSoon => BadgeVariant::WARNING,
            self::Expired => BadgeVariant::DANGER,
        };
    }
}
