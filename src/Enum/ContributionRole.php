<?php

namespace App\Enum;

enum ContributionRole: string
{
    use HasChoices;

    case AUTHOR = 'author';
    case CO_AUTHOR = 'co_author';
    case TRANSLATOR = 'translator';
    case ILLUSTRATOR = 'illustrator';
    case ADAPTER = 'adapter';
    case DIRECTOR = 'director';
    case ACTOR = 'actor';
    case NARRATOR = 'narrator';

    public function label(): string
    {
        return match ($this) {
            self::AUTHOR => 'Auteur',
            self::CO_AUTHOR => 'Coauteur',
            self::TRANSLATOR => 'Traducteur',
            self::ILLUSTRATOR => 'Illustrateur',
            self::ADAPTER => 'Adaptateur',
            self::DIRECTOR => 'Réalisateur',
            self::ACTOR => 'Acteur',
            self::NARRATOR => 'Narrateur',
        };
    }
}
