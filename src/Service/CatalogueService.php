<?php

namespace App\Service;

use App\Entity\Category;
use App\Entity\Edition;
use App\Entity\Library;
use App\Repository\CategoryRepository;
use App\Repository\EditionRepository;
use App\Repository\LibraryRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;

class CatalogueService
{
    public function __construct(
        private readonly EditionRepository $editionRepository,
        private readonly LibraryRepository $libraryRepository,
        private readonly CategoryRepository $categoryRepository,
        private readonly CopyAvailabilityService $copyAvailabilityService,
    ) {
    }

    public function search(
        ?string $q = null,
        ?Library $library = null,
        ?Category $category = null,
        bool $availableOnly = false,
        int $page = 1,
        int $perPage = 10,
    ): Paginator {
        return $this->editionRepository->search($q, $library, $category, $availableOnly, $page, $perPage);
    }

    /**
     * @return list<Library>
     */
    public function libraries(): array
    {
        return $this->libraryRepository->findActive();
    }

    /**
     * @return list<Category>
     */
    public function categories(): array
    {
        return $this->categoryRepository->findBy([], ['label' => 'ASC']);
    }

    /**
     * @return array<int, int>
     */
    public function availability(Edition $edition): array
    {
        return $this->copyAvailabilityService->availabilityByLibrary($edition);
    }

    public function availableAt(Edition $edition, Library $library): int
    {
        return $this->copyAvailabilityService->availableAt($edition, $library);
    }
}
