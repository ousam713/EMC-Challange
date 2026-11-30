<?php

namespace App\Enum;

enum ReservationStatus: string
{
    use HasChoices;

    case WAITING = 'waiting';
    case READY = 'ready';
    case FULFILLED = 'fulfilled';
    case CANCELLED = 'cancelled';
    case EXPIRED = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::WAITING => 'En attente',
            self::READY => 'Prêt à retirer',
            self::FULFILLED => 'Honorée',
            self::CANCELLED => 'Annulée',
            self::EXPIRED => 'Expirée',
        };
    }
}
