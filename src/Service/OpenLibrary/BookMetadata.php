<?php

namespace App\Service\OpenLibrary;

final class BookMetadata
{
    /**
     * @param list<string> $authors
     * @param list<string> $subjects
     */
    public function __construct(
        public readonly string $isbn,
        public readonly string $title,
        public readonly ?string $subtitle = null,
        public readonly array $authors = [],
        public readonly ?string $publisher = null,
        public readonly ?\DateTimeImmutable $publicationDate = null,
        public readonly ?int $numberOfPages = null,
        public readonly ?string $language = null,
        public readonly ?string $coverUrl = null,
        public readonly array $subjects = [],
    ) {
    }
}
