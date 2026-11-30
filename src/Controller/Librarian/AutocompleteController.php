<?php

namespace App\Controller\Librarian;

use App\Repository\AuthorRepository;
use App\Repository\CategoryRepository;
use App\Repository\PublisherRepository;
use App\Repository\TagRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

class AutocompleteController extends AbstractController
{
    public function __construct(
        private readonly AuthorRepository $authorRepository,
        private readonly PublisherRepository $publisherRepository,
        private readonly CategoryRepository $categoryRepository,
        private readonly TagRepository $tagRepository,
    ) {
    }

    #[Route('/librarian/api/{type}/search', name: 'librarian_api_search', requirements: ['type' => 'author|publisher|category|tag'], methods: ['GET'])]
    public function search(string $type, Request $request): JsonResponse
    {
        $q = trim((string) $request->query->get('q', ''));
        if ('' === $q) {
            return $this->json([]);
        }

        $limit = 'tag' === $type ? 10 : 7;
        $items = match ($type) {
            'author' => $this->authorRepository->searchByLabel($q, $limit),
            'publisher' => $this->publisherRepository->searchByLabel($q, $limit),
            'category' => $this->categoryRepository->searchByLabel($q, $limit),
            'tag' => $this->tagRepository->searchByLabel($q, $limit),
        };

        $payload = [];
        foreach ($items as $item) {
            $payload[] = [
                'id' => $item->getId(),
                'label' => \in_array($type, ['author', 'publisher'], true) ? $item->getName() : $item->getLabel(),
            ];
        }

        return $this->json($payload);
    }
}
