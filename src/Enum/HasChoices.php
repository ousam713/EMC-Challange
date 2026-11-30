<?php

namespace App\Enum;

trait HasChoices
{
    /**
     * @return array<string, self>
     */
    public static function choices(): array
    {
        $choices = [];

        foreach (self::cases() as $case) {
            $choices[$case->label()] = $case;
        }

        return $choices;
    }

    abstract public function label(): string;
}
