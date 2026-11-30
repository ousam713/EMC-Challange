<?php

namespace App\Enum;

enum TransferStatus: string
{
    use HasChoices;

    case REQUESTED = 'requested';
    case APPROVED = 'approved';
    case IN_TRANSIT = 'in_transit';
    case RECEIVED = 'received';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::REQUESTED => 'Demandé',
            self::APPROVED => 'Approuvé',
            self::IN_TRANSIT => 'En transit',
            self::RECEIVED => 'Reçu',
            self::CANCELLED => 'Annulé',
        };
    }
}
