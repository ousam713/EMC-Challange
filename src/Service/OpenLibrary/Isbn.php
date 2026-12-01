<?php

namespace App\Service\OpenLibrary;

final class Isbn
{
    public static function normalise(string $isbn): string
    {
        return preg_replace('/[^0-9Xx]/', '', trim($isbn)) ?? '';
    }
}
