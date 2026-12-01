<?php

namespace App\Service\OpenLibrary;

use App\Exception\BookNotFoundException;
use App\Exception\MetadataProviderException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class OpenLibraryClient implements BookMetadataProvider
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly OpenLibraryMapper $mapper,
        private readonly string $baseUrl = 'https://openlibrary.org',
        private readonly string $userAgent = 'Mediatheque-EMC/1.0 (+https://mediatheque.test)',
    ) {
    }

    public function lookup(string $isbn): BookMetadata
    {
        $isbn = Isbn::normalise($isbn);
        if ('' === $isbn) {
            throw new BookNotFoundException($isbn);
        }

        $payload = $this->getJson(sprintf('%s/isbn/%s.json', $this->baseUrl, rawurlencode($isbn)), $isbn);

        $title = trim((string) ($payload['title'] ?? ''));
        if ('' === $title) {
            throw new BookNotFoundException($isbn);
        }

        $authors = [];
        foreach ($payload['authors'] ?? [] as $author) {
            if (!is_array($author)) {
                continue;
            }

            $key = $author['key'] ?? null;
            if (!is_string($key) || !str_starts_with($key, '/')) {
                continue;
            }

            $name = $this->authorName($key);
            if (null !== $name) {
                $authors[] = $name;
            }
        }

        return $this->mapper->map($isbn, $payload, $authors);
    }

    private function authorName(string $key): ?string
    {
        try {
            $payload = $this->getJson($this->baseUrl.$key.'.json', null);
        } catch (BookNotFoundException|MetadataProviderException) {
            return null;
        }

        $name = trim((string) ($payload['name'] ?? ''));

        return '' === $name ? null : $name;
    }

    /**
     * @return array<string, mixed>
     */
    private function getJson(string $url, ?string $isbn): array
    {
        try {
            $response = $this->httpClient->request('GET', $url, [
                'headers' => [
                    'Accept' => 'application/json',
                    'User-Agent' => $this->userAgent,
                ],
                'timeout' => 10,
                'max_duration' => 20,
                'max_redirects' => 5,
            ]);

            $status = $response->getStatusCode();
            if (404 === $status) {
                throw new BookNotFoundException($isbn ?? '');
            }
            if ($status < 200 || $status >= 300) {
                throw new MetadataProviderException(sprintf('Open Library a répondu avec le statut %d.', $status));
            }

            return $response->toArray(false);
        } catch (TransportExceptionInterface|\JsonException $exception) {
            throw new MetadataProviderException('La réponse d\'Open Library est illisible.', 0, $exception);
        }
    }
}
