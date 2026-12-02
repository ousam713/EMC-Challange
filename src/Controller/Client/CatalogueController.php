<?php

namespace App\Controller\Client;

use App\Entity\Edition;
use App\Entity\EditionContribution;
use App\Entity\Library;
use App\Repository\CategoryRepository;
use App\Repository\EditionRepository;
use App\Repository\LibraryRepository;
use App\Service\CatalogueService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class CatalogueController extends AbstractController
{
    public function __construct(
        private readonly CatalogueService $catalogue,
        private readonly LibraryRepository $libraryRepository,
        private readonly CategoryRepository $categoryRepository,
        private readonly EditionRepository $editionRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/client/books', name: 'client_books_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->renderCatalogue($request, 'Catalogue');
    }

    #[Route('/client/books/search', name: 'client_books_search', methods: ['GET'])]
    public function search(Request $request): Response
    {
        return $this->renderCatalogue($request, 'Recherche dans le catalogue');
    }

    #[Route('/client/books/{id}', name: 'client_books_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $edition = $this->editionRepository->find($id);
        if (null === $edition) {
            throw $this->createNotFoundException('Édition introuvable.');
        }

        $libraries = $this->catalogue->libraries();
        $availability = $this->catalogue->availability($edition);

        return $this->render('front/client/books/show.html.twig', [
            'edition' => $edition,
            'libraries' => $libraries,
            'availability' => $availability,
            'authors' => $this->authorsOf($edition),
        ]);
    }

    #[Route('/client/books/{id}/details', name: 'client_books_details', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function details(int $id): JsonResponse
    {
        $edition = $this->editionRepository->find($id);
        if (null === $edition) {
            return $this->json(['success' => false, 'message' => 'Édition introuvable.'], Response::HTTP_NOT_FOUND);
        }

        $libraries = $this->catalogue->libraries();
        $availability = $this->catalogue->availability($edition);
        $perLibrary = [];
        foreach ($libraries as $library) {
            $perLibrary[] = [
                'library' => $library->getCode(),
                'available' => $availability[$library->getId()] ?? 0,
            ];
        }

        return $this->json([
            'success' => true,
            'edition' => [
                'id' => $edition->getId(),
                'title' => $edition->getTitle(),
                'isbn' => $edition->getIsbn(),
                'description' => $edition->getDescription(),
                'publication_date' => $edition->getPublicationDate()?->format('Y-m-d'),
                'number_of_pages' => $edition->getNumberOfPages(),
                'authors' => array_map(static fn ($author): string => $author->getName(), $this->authorsOf($edition)),
                'availability_per_library' => $perLibrary,
            ],
        ]);
    }

    private function renderCatalogue(Request $request, string $title): Response
    {
        $q = $request->query->get('q');
        $libraryId = (int) filter_var($request->query->get('library', 0), FILTER_VALIDATE_INT);
        $categoryId = (int) filter_var($request->query->get('category', 0), FILTER_VALIDATE_INT);
        $page = max(1, (int) filter_var($request->query->get('page', 1), FILTER_VALIDATE_INT));

        $library = $libraryId > 0 ? $this->libraryRepository->find($libraryId) : null;
        $category = $categoryId > 0 ? $this->categoryRepository->find($categoryId) : null;

        $paginator = $this->catalogue->search($q, $library, $category, false, $page, 10);
        $editions = iterator_to_array($paginator);
        $availability = [];
        foreach ($editions as $edition) {
            $availability[$edition->getId()] = $this->catalogue->availability($edition);
        }

        return $this->render('front/client/books/index.html.twig', [
            'title' => $title,
            'paginator' => $paginator,
            'editions' => $editions,
            'currentPage' => $page,
            'nbPages' => (int) ceil(count($paginator) / 10),
            'availability' => $availability,
            'libraries' => $this->catalogue->libraries(),
            'categories' => $this->catalogue->categories(),
            'q' => $q,
            'libraryId' => $libraryId,
            'categoryId' => $categoryId,
        ]);
    }

    /**
     * @return list<\App\Entity\Author>
     */
    private function authorsOf(Edition $edition): array
    {
        $contributions = $this->entityManager->getRepository(EditionContribution::class)->findBy(
            ['edition' => $edition],
            ['position' => 'ASC'],
        );

        $authors = [];
        foreach ($contributions as $contribution) {
            if (null !== $contribution->getAuthor()) {
                $authors[] = $contribution->getAuthor();
            }
        }

        return $authors;
    }
}
