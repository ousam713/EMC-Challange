<?php

namespace App\Enum;

enum SubscriptionStatus: string
{
    use HasChoices;

    case ACTIVE = 'active';
    case EXPIRED = 'expired';
    case SUSPENDED = 'suspended';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Active',
            self::EXPIRED => 'Expirée',
            self::SUSPENDED => 'Suspendue',
            self::CANCELLED => 'Résiliée',
        };
    }
}
