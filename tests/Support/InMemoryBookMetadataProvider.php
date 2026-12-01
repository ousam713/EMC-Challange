<?php

namespace App\Tests\Support;

use App\Exception\BookNotFoundException;
use App\Service\OpenLibrary\BookMetadata;
use App\Service\OpenLibrary\BookMetadataProvider;

final class InMemoryBookMetadataProvider implements BookMetadataProvider
{
    /**
     * @var array<string, BookMetadata>
     */
    public array $books = [];

    public function lookup(string $isbn): BookMetadata
    {
        return $this->books[$isbn] ?? throw new BookNotFoundException($isbn);
    }
}
