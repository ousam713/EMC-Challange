<?php

namespace App\Enum;

enum PenaltyType: string
{
    use HasChoices;

    case LATE = 'late';
    case LOST = 'lost';
    case DAMAGED = 'damaged';
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::LATE => 'Retard',
            self::LOST => 'Exemplaire perdu',
            self::DAMAGED => 'Exemplaire abîmé',
            self::OTHER => 'Autre',
        };
    }
}
