<?php

namespace App\Enum;

enum RequestStatus: string
{
    use HasChoices;

    case PENDING = 'pending';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
    case BORROWED = 'borrowed';
    case RETURNED = 'returned';
    case OVERDUE = 'overdue';
    case CANCELED = 'canceled';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'En attente',
            self::APPROVED => 'Approuvée',
            self::REJECTED => 'Refusée',
            self::BORROWED => 'Empruntée',
            self::RETURNED => 'Rendue',
            self::OVERDUE => 'En retard',
            self::CANCELED => 'Annulée',
        };
    }
}
