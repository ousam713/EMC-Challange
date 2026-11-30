<?php

namespace App\Enum;

enum CopyStatus: string
{
    use HasChoices;

    case AVAILABLE = 'available';
    case BORROWED = 'borrowed';
    case RESERVED_HOLD = 'reserved_hold';
    case IN_TRANSIT = 'in_transit';
    case DAMAGED = 'damaged';
    case LOST = 'lost';
    case RETIRED = 'retired';

    public function label(): string
    {
        return match ($this) {
            self::AVAILABLE => 'Disponible',
            self::BORROWED => 'Emprunté',
            self::RESERVED_HOLD => 'Mis de côté',
            self::IN_TRANSIT => 'En transit',
            self::DAMAGED => 'Abîmé',
            self::LOST => 'Perdu',
            self::RETIRED => 'Retiré',
        };
    }
}
