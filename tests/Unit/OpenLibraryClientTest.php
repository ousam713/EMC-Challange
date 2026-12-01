<?php

namespace App\Tests\Unit;

use App\Exception\BookNotFoundException;
use App\Exception\MetadataProviderException;
use App\Service\OpenLibrary\OpenLibraryClient;
use App\Service\OpenLibrary\OpenLibraryMapper;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class OpenLibraryClientTest extends TestCase
{
    public function testItMapsAFullOpenLibraryRecord(): void
    {
        $client = $this->client([
            '/isbn/9782070409228.json' => $this->json([
                'title' => 'Les Misérables',
                'subtitle' => 'Roman',
                'authors' => [['key' => '/authors/OL107571A']],
                'publishers' => ['Éditions Flammarion'],
                'publish_date' => 'September 10, 1999',
                'number_of_pages' => 955,
                'languages' => [['key' => '/languages/fre']],
                'subjects' => ['19th century fiction', 'Classic fiction'],
            ]),
            '/authors/OL107571A.json' => $this->json(['name' => 'Victor Hugo']),
        ]);

        $book = $client->lookup('978-2-07-040922-8');

        self::assertSame('9782070409228', $book->isbn);
        self::assertSame('Les Misérables', $book->title);
        self::assertSame('Roman', $book->subtitle);
        self::assertSame(['Victor Hugo'], $book->authors);
        self::assertSame('Éditions Flammarion', $book->publisher);
        self::assertSame('1999-09-10', $book->publicationDate?->format('Y-m-d'));
        self::assertSame(955, $book->numberOfPages);
        self::assertSame('fr', $book->language);
        self::assertSame('https://covers.openlibrary.org/b/isbn/9782070409228-L.jpg', $book->coverUrl);
        self::assertSame(['19th century fiction', 'Classic fiction'], $book->subjects);
    }

    public function testUnknownIsbnIsNotFound(): void
    {
        $client = $this->client([]);

        $this->expectException(BookNotFoundException::class);
        $client->lookup('9780000000000');
    }

    public function testMissingFieldsAreLeftNull(): void
    {
        $client = $this->client([
            '/isbn/9780000000001.json' => $this->json(['title' => 'Titre sans détails']),
        ]);

        $book = $client->lookup('9780000000001');

        self::assertSame('Titre sans détails', $book->title);
        self::assertNull($book->subtitle);
        self::assertSame([], $book->authors);
        self::assertNull($book->publisher);
        self::assertNull($book->publicationDate);
        self::assertNull($book->numberOfPages);
        self::assertNull($book->language);
        self::assertSame([], $book->subjects);
    }

    public function testAuthorFetchFailureDoesNotAbortLookup(): void
    {
        $client = $this->client([
            '/isbn/9780000000002.json' => $this->json([
                'title' => 'Auteur indisponible',
                'authors' => [['key' => '/authors/OL404A']],
            ]),
        ]);

        $book = $client->lookup('9780000000002');

        self::assertSame('Auteur indisponible', $book->title);
        self::assertSame([], $book->authors);
    }

    public function testInvalidPayloadRaisesProviderException(): void
    {
        $client = $this->client([
            '/isbn/9780000000003.json' => new MockResponse('not-json'),
        ]);

        $this->expectException(MetadataProviderException::class);
        $client->lookup('9780000000003');
    }

    public function testBlankIsbnIsRejectedWithoutCall(): void
    {
        $client = $this->client([]);

        $this->expectException(BookNotFoundException::class);
        $client->lookup('  ');
    }

    /**
     * @param array<string, MockResponse> $responses
     */
    private function client(array $responses): OpenLibraryClient
    {
        $httpClient = new MockHttpClient(function (string $method, string $url) use ($responses): MockResponse {
            foreach ($responses as $fragment => $response) {
                if (str_contains($url, $fragment)) {
                    return $response;
                }
            }

            return new MockResponse('', ['http_code' => 404]);
        });

        return new OpenLibraryClient($httpClient, new OpenLibraryMapper());
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function json(array $payload): MockResponse
    {
        return new MockResponse(json_encode($payload, JSON_THROW_ON_ERROR), [
            'response_headers' => ['content-type' => 'application/json'],
        ]);
    }
}
