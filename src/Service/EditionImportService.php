<?php

namespace App\Service;

use App\Entity\Author;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\EditionContribution;
use App\Entity\Publisher;
use App\Entity\Work;
use App\Enum\ContributionRole;
use App\Enum\CopyCondition;
use App\Enum\EditionFormat;
use App\Exception\BookNotFoundException;
use App\Exception\BusinessRuleException;
use App\Exception\DuplicateIsbnException;
use App\Exception\MetadataProviderException;
use App\Repository\AuthorRepository;
use App\Repository\EditionRepository;
use App\Repository\LibraryRepository;
use App\Repository\PublisherRepository;
use App\Service\OpenLibrary\BookMetadata;
use App\Service\OpenLibrary\BookMetadataProvider;
use App\Service\OpenLibrary\Isbn;
use Doctrine\ORM\EntityManagerInterface;

class EditionImportService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EditionRepository $editionRepository,
        private readonly AuthorRepository $authorRepository,
        private readonly PublisherRepository $publisherRepository,
        private readonly LibraryRepository $libraryRepository,
        private readonly BookMetadataProvider $metadataProvider,
    ) {
    }

    public function preview(string $isbn): BookMetadata
    {
        return $this->metadataProvider->lookup(Isbn::normalise($isbn));
    }

    public function findByIsbn(string $isbn): ?Edition
    {
        return $this->editionRepository->findOneBy(['isbn' => Isbn::normalise($isbn)]);
    }

    /**
     * @param array<int, int> $copiesByLibrary library id => number of copies
     */
    public function import(BookMetadata $metadata, array $copiesByLibrary, EditionFormat $format = EditionFormat::BOOK): Edition
    {
        $isbn = Isbn::normalise($metadata->isbn);
        if ('' === $isbn) {
            throw new BookNotFoundException($metadata->isbn);
        }

        if (null !== $this->editionRepository->findOneBy(['isbn' => $isbn])) {
            throw new DuplicateIsbnException($isbn);
        }

        $copies = $this->resolveCopies($copiesByLibrary);

        return $this->entityManager->wrapInTransaction(function () use ($metadata, $isbn, $format, $copies): Edition {
            $work = $this->findOrCreateWork($metadata);
            $publisher = $this->findOrCreatePublisher($metadata->publisher);

            $edition = (new Edition())
                ->setWork($work)
                ->setIsbn($isbn)
                ->setTitle($metadata->title)
                ->setSubtitle($metadata->subtitle)
                ->setPublisher($publisher)
                ->setPublicationDate($metadata->publicationDate)
                ->setNumberOfPages($metadata->numberOfPages)
                ->setLanguage($metadata->language)
                ->setCoverUrl($metadata->coverUrl)
                ->setFormat($format);

            $this->entityManager->persist($edition);
            $this->attachAuthors($edition, $metadata->authors);
            $this->createCopies($edition, $isbn, $copies);
            $this->entityManager->flush();

            return $edition;
        });
    }

    /**
     * @param list<string>    $isbns
     * @param array<int, int> $copiesByLibrary
     *
     * @return list<array{isbn: string, status: string, message: string, title: ?string, editionId: ?int}>
     */
    public function importMany(array $isbns, array $copiesByLibrary, EditionFormat $format = EditionFormat::BOOK): array
    {
        $report = [];

        foreach ($isbns as $rawIsbn) {
            $isbn = Isbn::normalise($rawIsbn);
            if ('' === $isbn) {
                continue;
            }

            try {
                $metadata = $this->preview($isbn);
                $edition = $this->import($metadata, $copiesByLibrary, $format);
                $report[] = [
                    'isbn' => $isbn,
                    'status' => 'success',
                    'message' => 'Importé',
                    'title' => $metadata->title,
                    'editionId' => $edition->getId(),
                ];
            } catch (DuplicateIsbnException $exception) {
                $report[] = [
                    'isbn' => $isbn,
                    'status' => 'conflict',
                    'message' => 'Déjà présent dans le catalogue',
                    'title' => null,
                    'editionId' => null,
                ];
            } catch (BookNotFoundException) {
                $report[] = [
                    'isbn' => $isbn,
                    'status' => 'not_found',
                    'message' => 'Introuvable sur Open Library',
                    'title' => null,
                    'editionId' => null,
                ];
            } catch (MetadataProviderException $exception) {
                $report[] = [
                    'isbn' => $isbn,
                    'status' => 'error',
                    'message' => $exception->getMessage(),
                    'title' => null,
                    'editionId' => null,
                ];
            } catch (BusinessRuleException $exception) {
                $report[] = [
                    'isbn' => $isbn,
                    'status' => 'error',
                    'message' => $exception->getMessage(),
                    'title' => null,
                    'editionId' => null,
                ];
            }
        }

        return $report;
    }

    private function findOrCreateWork(BookMetadata $metadata): Work
    {
        $work = $this->entityManager->getRepository(Work::class)->findOneBy(['title' => $metadata->title]);
        if (null !== $work) {
            return $work;
        }

        $work = (new Work())
            ->setTitle($metadata->title)
            ->setLanguage($metadata->language);

        $this->entityManager->persist($work);

        return $work;
    }

    private function findOrCreatePublisher(?string $name): ?Publisher
    {
        if (null === $name || '' === trim($name)) {
            return null;
        }

        $publisher = $this->publisherRepository->findOneBy(['name' => $name]);
        if (null !== $publisher) {
            return $publisher;
        }

        $publisher = (new Publisher())->setName($name);
        $this->entityManager->persist($publisher);

        return $publisher;
    }

    /**
     * @param list<string> $names
     */
    private function attachAuthors(Edition $edition, array $names): void
    {
        $position = 0;

        foreach ($this->uniqueAuthors($names) as $name) {
            $author = $this->authorRepository->findOneBy(['name' => $name]);
            if (null === $author) {
                $author = (new Author())->setName($name);
                $this->entityManager->persist($author);
            }

            $contribution = (new EditionContribution())
                ->setEdition($edition)
                ->setAuthor($author)
                ->setRole(ContributionRole::AUTHOR)
                ->setPosition($position++);

            $this->entityManager->persist($contribution);
        }
    }

    /**
     * @return list<string>
     */
    private function uniqueAuthors(array $names): array
    {
        $clean = [];
        foreach ($names as $name) {
            $name = trim((string) $name);
            if ('' !== $name) {
                $clean[] = $name;
            }
        }

        return array_values(array_unique($clean));
    }

    /**
     * @param list<array{library: \App\Entity\Library, count: int}> $copies
     */
    private function createCopies(Edition $edition, string $isbn, array $copies): void
    {
        foreach ($copies as ['library' => $library, 'count' => $count]) {
            for ($index = 1; $index <= $count; ++$index) {
                $copy = (new Copy())
                    ->setEdition($edition)
                    ->setLibrary($library)
                    ->setInventoryCode(sprintf('%s-%s-%02d', $library->getCode(), $isbn, $index))
                    ->setCondition(CopyCondition::GOOD)
                    ->setAcquiredAt(new \DateTimeImmutable('today'));

                $this->entityManager->persist($copy);
            }
        }
    }

    /**
     * @param array<int, int> $copiesByLibrary
     *
     * @return list<array{library: \App\Entity\Library, count: int}>
     */
    private function resolveCopies(array $copiesByLibrary): array
    {
        $copies = [];

        foreach ($copiesByLibrary as $libraryId => $count) {
            $count = max(0, (int) $count);
            if (0 === $count) {
                continue;
            }

            $library = $this->libraryRepository->find((int) $libraryId);
            if (null === $library) {
                throw new BusinessRuleException('Bibliothèque introuvable pour la création des exemplaires.');
            }

            $copies[] = ['library' => $library, 'count' => $count];
        }

        return $copies;
    }
}
