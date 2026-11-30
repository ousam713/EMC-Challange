<?php

namespace App\Enum;

enum LoanStatus: string
{
    use HasChoices;

    case ACTIVE = 'active';
    case RETURNED = 'returned';
    case OVERDUE = 'overdue';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'En cours',
            self::RETURNED => 'Rendu',
            self::OVERDUE => 'En retard',
        };
    }
}
