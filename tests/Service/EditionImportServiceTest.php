<?php

namespace App\Tests\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\EditionContribution;
use App\Entity\Library;
use App\Enum\CopyStatus;
use App\Enum\EditionFormat;
use App\Exception\DuplicateIsbnException;
use App\Repository\AuthorRepository;
use App\Repository\EditionRepository;
use App\Repository\LibraryRepository;
use App\Repository\PublisherRepository;
use App\Service\EditionImportService;
use App\Service\OpenLibrary\BookMetadata;
use App\Tests\Support\CreatesDomainData;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\InMemoryBookMetadataProvider;

class EditionImportServiceTest extends DatabaseTestCase
{
    use CreatesDomainData;

    private InMemoryBookMetadataProvider $provider;
    private Library $centre;
    private Library $quartier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->centre = $this->createLibrary('CENTRE');
        $this->quartier = $this->createLibrary('QUARTIER');
        $this->provider = new InMemoryBookMetadataProvider();
    }

    public function testImportCreatesCatalogueEntitiesAndCopies(): void
    {
        $metadata = $this->makeBook('9782070409228', 'Les Misérables', ['Victor Hugo', 'Traducteur']);
        $this->provider->books[$metadata->isbn] = $metadata;

        $edition = $this->importService()->import($metadata, [
            $this->centre->getId() => 2,
            $this->quartier->getId() => 1,
        ], EditionFormat::BOOK);

        $editionId = $edition->getId();
        self::assertNotNull($editionId);

        $this->entityManager->clear();

        $edition = $this->entityManager->getRepository(Edition::class)->find($editionId);
        self::assertNotNull($edition);
        self::assertSame('9782070409228', $edition->getIsbn());
        self::assertSame('Les Misérables', $edition->getTitle());
        self::assertSame('Roman', $edition->getSubtitle());
        self::assertSame('1985-01-01', $edition->getPublicationDate()?->format('Y-m-d'));
        self::assertSame(1462, $edition->getNumberOfPages());
        self::assertSame('fr', $edition->getLanguage());
        self::assertSame('Pocket', $edition->getPublisher()?->getName());
        self::assertSame('Les Misérables', $edition->getWork()?->getTitle());

        $contributions = $this->entityManager->getRepository(EditionContribution::class)->findBy(
            ['edition' => $edition],
            ['position' => 'ASC'],
        );
        self::assertCount(2, $contributions);
        self::assertSame('Victor Hugo', $contributions[0]->getAuthor()?->getName());
        self::assertSame('Traducteur', $contributions[1]->getAuthor()?->getName());

        $copies = $this->entityManager->getRepository(Copy::class)->findBy(['edition' => $edition]);
        self::assertCount(3, $copies);

        $byLibrary = [];
        foreach ($copies as $copy) {
            $code = $copy->getLibrary()?->getCode() ?? '';
            $byLibrary[$code] = ($byLibrary[$code] ?? 0) + 1;
            self::assertSame(CopyStatus::AVAILABLE, $copy->getStatus());
        }

        self::assertSame(2, $byLibrary[$this->centre->getCode()]);
        self::assertSame(1, $byLibrary[$this->quartier->getCode()]);
        self::assertCount(3, array_unique(array_map(static fn (Copy $copy): string => $copy->getInventoryCode(), $copies)));
    }

    public function testImportRejectsDuplicateIsbn(): void
    {
        $metadata = $this->makeBook('9782070409228', 'Les Misérables');
        $this->provider->books[$metadata->isbn] = $metadata;

        $this->importService()->import($metadata, []);

        $this->expectException(DuplicateIsbnException::class);
        $this->importService()->import($metadata, []);
    }

    public function testImportManyKeepsGoingAfterFailures(): void
    {
        $first = $this->makeBook('111', 'Premier');
        $second = $this->makeBook('222', 'Deuxième');
        $this->provider->books = ['111' => $first, '222' => $second];

        $report = $this->importService()->importMany(['111', '999', '222'], []);

        self::assertSame(['success', 'not_found', 'success'], array_column($report, 'status'));
        self::assertSame('Premier', $report[0]['title']);
        self::assertSame('Deuxième', $report[2]['title']);
    }

    public function testImportManyReportsExistingIsbnAsConflict(): void
    {
        $metadata = $this->makeBook('9782070409228', 'Les Misérables');
        $this->provider->books[$metadata->isbn] = $metadata;
        $this->importService()->import($metadata, []);

        $report = $this->importService()->importMany(['9782070409228'], []);

        self::assertSame('conflict', $report[0]['status']);
    }

    private function importService(): EditionImportService
    {
        return new EditionImportService(
            $this->entityManager,
            self::getContainer()->get(EditionRepository::class),
            self::getContainer()->get(AuthorRepository::class),
            self::getContainer()->get(PublisherRepository::class),
            self::getContainer()->get(LibraryRepository::class),
            $this->provider,
        );
    }

    /**
     * @param list<string> $authors
     */
    private function makeBook(string $isbn, string $title, array $authors = ['Victor Hugo']): BookMetadata
    {
        return new BookMetadata(
            isbn: $isbn,
            title: $title,
            subtitle: 'Roman',
            authors: $authors,
            publisher: 'Pocket',
            publicationDate: new \DateTimeImmutable('1985-01-01'),
            numberOfPages: 1462,
            language: 'fr',
            coverUrl: sprintf('https://covers.openlibrary.org/b/isbn/%s-L.jpg', $isbn),
            subjects: ['Roman'],
        );
    }
}
