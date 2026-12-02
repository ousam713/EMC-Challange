<?php

namespace App\Controller\Librarian;

use App\Entity\Edition;
use App\Entity\EditionContribution;
use App\Repository\CategoryRepository;
use App\Repository\EditionRepository;
use App\Repository\LibraryRepository;
use App\Service\CatalogueService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class CatalogueController extends AbstractController
{
    public function __construct(
        private readonly CatalogueService $catalogue,
        private readonly EditionRepository $editionRepository,
        private readonly LibraryRepository $libraryRepository,
        private readonly CategoryRepository $categoryRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/librarian/books', name: 'librarian_books_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->renderCatalogue($request);
    }

    #[Route('/librarian/books/search', name: 'librarian_books_search', methods: ['GET'])]
    public function search(Request $request): Response
    {
        return $this->renderCatalogue($request);
    }

    #[Route('/librarian/books/{id}', name: 'librarian_books_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $edition = $this->editionRepository->find($id);
        if (null === $edition) {
            throw $this->createNotFoundException('Édition introuvable.');
        }

        $copies = $this->entityManager->getRepository(\App\Entity\Copy::class)->findBy(['edition' => $edition], ['id' => 'ASC']);

        return $this->render('front/librarian/books/show.html.twig', [
            'edition' => $edition,
            'copies' => $copies,
            'authors' => $this->authorsOf($edition),
            'availability' => $this->catalogue->availability($edition),
            'libraries' => $this->catalogue->libraries(),
        ]);
    }

    private function renderCatalogue(Request $request): Response
    {
        $q = $request->query->get('q');
        $libraryId = (int) filter_var($request->query->get('library', 0), FILTER_VALIDATE_INT);
        $categoryId = (int) filter_var($request->query->get('category', 0), FILTER_VALIDATE_INT);
        $page = max(1, (int) filter_var($request->query->get('page', 1), FILTER_VALIDATE_INT));

        $library = $libraryId > 0 ? $this->libraryRepository->find($libraryId) : null;
        $category = $categoryId > 0 ? $this->categoryRepository->find($categoryId) : null;
        $paginator = $this->catalogue->search($q, $library, $category, false, $page, 20);
        $editions = iterator_to_array($paginator);

        $availability = [];
        foreach ($editions as $edition) {
            $availability[$edition->getId()] = $this->catalogue->availability($edition);
        }

        return $this->render('front/librarian/books/index.html.twig', [
            'paginator' => $paginator,
            'editions' => $editions,
            'currentPage' => $page,
            'nbPages' => (int) ceil(count($paginator) / 20),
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
