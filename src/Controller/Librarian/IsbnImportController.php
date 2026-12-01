<?php

namespace App\Controller\Librarian;

use App\Enum\EditionFormat;
use App\Exception\BookNotFoundException;
use App\Exception\BusinessRuleException;
use App\Exception\MetadataProviderException;
use App\Repository\LibraryRepository;
use App\Service\EditionImportService;
use App\Service\OpenLibrary\Isbn;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class IsbnImportController extends AbstractController
{
    public function __construct(
        private readonly EditionImportService $importService,
        private readonly LibraryRepository $libraryRepository,
    ) {
    }

    #[Route('/librarian/books/isbn', name: 'librarian_books_isbn', methods: ['GET'])]
    public function form(): Response
    {
        return $this->render('front/librarian/books/isbn.html.twig', [
            'libraries' => $this->libraryRepository->findActive(),
            'formats' => EditionFormat::cases(),
        ]);
    }

    #[Route('/librarian/books/isbn/preview', name: 'librarian_books_isbn_preview', methods: ['POST'])]
    public function preview(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('isbn_preview', $request->request->getString('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('librarian_books_isbn');
        }

        $isbn = Isbn::normalise($request->request->getString('isbn'));
        if ('' === $isbn) {
            $this->addFlash('error', 'ISBN invalide.');

            return $this->redirectToRoute('librarian_books_isbn');
        }

        try {
            $metadata = $this->importService->preview($isbn);
        } catch (BookNotFoundException|MetadataProviderException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('librarian_books_isbn');
        }

        return $this->render('front/librarian/books/isbn_preview.html.twig', [
            'metadata' => $metadata,
            'format' => $this->format($request),
            'copies' => $this->readCopies($request),
            'libraries' => $this->libraryRepository->findActive(),
            'existing' => $this->importService->findByIsbn($isbn),
        ]);
    }

    #[Route('/librarian/books/isbn/confirm', name: 'librarian_books_isbn_confirm', methods: ['POST'])]
    public function confirm(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('isbn_confirm', $request->request->getString('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('librarian_books_isbn');
        }

        $isbn = Isbn::normalise($request->request->getString('isbn'));
        if ('' === $isbn) {
            $this->addFlash('error', 'ISBN invalide.');

            return $this->redirectToRoute('librarian_books_isbn');
        }

        try {
            $metadata = $this->importService->preview($isbn);
            $edition = $this->importService->import($metadata, $this->readCopies($request), $this->format($request));
        } catch (BookNotFoundException|MetadataProviderException|BusinessRuleException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('librarian_books_isbn');
        }

        $this->addFlash('success', sprintf('Édition « %s » importée depuis Open Library.', $edition->getTitle()));

        return $this->redirectToRoute('librarian_books_show', ['id' => $edition->getId()]);
    }

    #[Route('/librarian/books/import', name: 'librarian_books_import', methods: ['GET', 'POST'])]
    public function batch(Request $request): Response
    {
        $report = null;
        $raw = '';

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('isbn_import_batch', $request->request->getString('_token'))) {
                $this->addFlash('error', 'Jeton de sécurité invalide.');

                return $this->redirectToRoute('librarian_books_import');
            }

            $raw = $request->request->getString('isbns');

            $report = $this->importService->importMany(
                $this->parseIsbns($raw),
                $this->readCopies($request),
                $this->format($request),
            );
        }

        return $this->render('front/librarian/books/import.html.twig', [
            'libraries' => $this->libraryRepository->findActive(),
            'formats' => EditionFormat::cases(),
            'report' => $report,
            'isbns' => $raw,
        ]);
    }

    /**
     * @return array<int, int>
     */
    private function readCopies(Request $request): array
    {
        $copies = [];

        foreach ($this->libraryRepository->findActive() as $library) {
            $count = max(0, $request->request->getInt('copies_'.$library->getId(), 0));
            if ($count > 0) {
                $copies[$library->getId()] = $count;
            }
        }

        return $copies;
    }

    private function format(Request $request): EditionFormat
    {
        return $request->request->getEnum('format', EditionFormat::class, EditionFormat::BOOK) ?? EditionFormat::BOOK;
    }

    /**
     * @return list<string>
     */
    private function parseIsbns(string $raw): array
    {
        $parts = preg_split('/[\s,;]+/', trim($raw)) ?: [];

        return array_values(array_unique(array_filter($parts, static fn (string $value): bool => '' !== $value)));
    }
}
