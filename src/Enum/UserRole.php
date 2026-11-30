<?php

namespace App\Enum;

enum UserRole: string
{
    use HasChoices;

    case ADMIN = 'admin';
    case LIBRARIAN = 'librarian';
    case CLIENT = 'client';

    public function label(): string
    {
        return match ($this) {
            self::ADMIN => 'Administrateur',
            self::LIBRARIAN => 'Bibliothécaire',
            self::CLIENT => 'Adhérent',
        };
    }
}
