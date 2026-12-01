<?php

namespace App\Service\OpenLibrary;

class OpenLibraryMapper
{
    private const LANGUAGE_MAP = [
        'eng' => 'en',
        'fre' => 'fr',
        'fra' => 'fr',
        'spa' => 'es',
        'ger' => 'de',
        'deu' => 'de',
        'ita' => 'it',
        'ara' => 'ar',
        'nld' => 'nl',
        'por' => 'pt',
        'rus' => 'ru',
        'jpn' => 'ja',
        'chi' => 'zh',
        'zho' => 'zh',
    ];

    public function __construct(
        private readonly string $coverBaseUrl = 'https://covers.openlibrary.org',
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string>         $authorNames
     */
    public function map(string $isbn, array $payload, array $authorNames): BookMetadata
    {
        $title = trim((string) ($payload['title'] ?? ''));
        $subtitle = $this->cleanString($payload['subtitle'] ?? null);
        $publisher = $this->firstString($payload['publishers'] ?? null);
        $publicationDate = $this->parseDate($payload['publish_date'] ?? null)
            ?? $this->parseYear($payload['publish_year'] ?? null);
        $numberOfPages = $this->positiveInt($payload['number_of_pages'] ?? null);
        $language = $this->language($payload['languages'] ?? null);

        return new BookMetadata(
            isbn: $isbn,
            title: $title,
            subtitle: $subtitle,
            authors: array_values($authorNames),
            publisher: $publisher,
            publicationDate: $publicationDate,
            numberOfPages: $numberOfPages,
            language: $language,
            coverUrl: sprintf('%s/b/isbn/%s-L.jpg', rtrim($this->coverBaseUrl, '/'), rawurlencode($isbn)),
            subjects: $this->subjects($payload['subjects'] ?? null),
        );
    }

    public function parseDate(mixed $raw): ?\DateTimeImmutable
    {
        $raw = trim((string) $raw);
        if ('' === $raw) {
            return null;
        }

        if (preg_match('/^\d{4}$/', $raw)) {
            return new \DateTimeImmutable($raw.'-01-01');
        }

        try {
            return (new \DateTimeImmutable($raw))->setTime(0, 0);
        } catch (\DateMalformedStringException) {
            if (preg_match('/(\d{4})/', $raw, $matches)) {
                return new \DateTimeImmutable($matches[1].'-01-01');
            }

            return null;
        }
    }

    private function parseYear(mixed $raw): ?\DateTimeImmutable
    {
        if (!is_numeric($raw)) {
            return null;
        }

        return new \DateTimeImmutable(sprintf('%d-01-01', (int) $raw));
    }

    private function language(mixed $languages): ?string
    {
        if (!is_array($languages) || [] === $languages) {
            return null;
        }

        $first = $languages[0];
        $key = is_array($first) ? ($first['key'] ?? null) : null;
        if (!is_string($key) || '' === $key) {
            return null;
        }

        $code = basename($key);

        return self::LANGUAGE_MAP[$code] ?? $code;
    }

    /**
     * @return list<string>
     */
    private function subjects(mixed $subjects): array
    {
        if (!is_array($subjects)) {
            return [];
        }

        $clean = [];
        foreach ($subjects as $subject) {
            $value = $this->cleanString($subject);
            if (null !== $value) {
                $clean[] = $value;
            }
        }

        return array_slice(array_values(array_unique($clean)), 0, 8);
    }

    private function firstString(mixed $values): ?string
    {
        if (!is_array($values) || [] === $values) {
            return null;
        }

        return $this->cleanString($values[0]);
    }

    private function cleanString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return '' === $value ? null : $value;
    }

    private function positiveInt(mixed $value): ?int
    {
        if (!is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }
}
