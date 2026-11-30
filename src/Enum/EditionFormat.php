<?php

namespace App\Enum;

enum EditionFormat: string
{
    use HasChoices;

    case BOOK = 'book';
    case COMIC = 'comic';
    case DVD = 'dvd';
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::BOOK => 'Livre',
            self::COMIC => 'Bande dessinée',
            self::DVD => 'DVD',
            self::OTHER => 'Autre',
        };
    }
}
