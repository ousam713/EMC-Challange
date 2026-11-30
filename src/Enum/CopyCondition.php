<?php

namespace App\Enum;

enum CopyCondition: string
{
    use HasChoices;

    case NEW = 'new';
    case GOOD = 'good';
    case FAIR = 'fair';
    case POOR = 'poor';

    public function label(): string
    {
        return match ($this) {
            self::NEW => 'Neuf',
            self::GOOD => 'Bon',
            self::FAIR => 'Moyen',
            self::POOR => 'Mauvais',
        };
    }
}
