<?php

namespace App\Enum;

enum PenaltyStatus: string
{
    use HasChoices;

    case PENDING = 'pending';
    case PAID = 'paid';
    case WAIVED = 'waived';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'À payer',
            self::PAID => 'Payée',
            self::WAIVED => 'Graciée',
        };
    }
}
