<?php

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Edition;
use App\Entity\Library;
use App\Enum\CopyStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Edition>
 */
class EditionRepository extends ServiceEntityRepository
{
    private const ACTIVE_TRANSFER_STATUSES = ['requested', 'approved', 'in_transit'];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Edition::class);
    }

    public function search(
        ?string $q = null,
        ?Library $library = null,
        ?Category $category = null,
        bool $availableOnly = false,
        int $page = 1,
        int $perPage = 10,
    ): Paginator {
        $qb = $this->createQueryBuilder('e')
            ->distinct()
            ->leftJoin('e.work', 'w')
            ->leftJoin('e.publisher', 'p')
            ->leftJoin('e.categories', 'cat')
            ->leftJoin('e.tags', 'tag')
            ->leftJoin('App\Entity\EditionContribution', 'ec', 'WITH', 'ec.edition = e')
            ->leftJoin('ec.author', 'a')
            ->orderBy('e.title', 'ASC');

        $term = mb_strtolower(trim((string) $q));
        if ('' !== $term) {
            $pattern = '%'.$term.'%';
            $qb->andWhere(
                'LOWER(e.title) LIKE :q
                 OR LOWER(COALESCE(w.title, \'\')) LIKE :q
                 OR LOWER(COALESCE(e.isbn, \'\')) LIKE :q
                 OR LOWER(COALESCE(p.name, \'\')) LIKE :q
                 OR LOWER(COALESCE(a.name, \'\')) LIKE :q
                 OR LOWER(COALESCE(cat.label, \'\')) LIKE :q
                 OR LOWER(COALESCE(tag.label, \'\')) LIKE :q'
            )->setParameter('q', $pattern);
        }

        $this->applyLibraryFilter($qb, $library);

        if (null !== $category) {
            $qb->andWhere(':category MEMBER OF e.categories')
                ->setParameter('category', $category);
        }

        if ($availableOnly) {
            $this->applyAvailabilityFilter($qb, $library);
        }

        $query = $qb->getQuery()
            ->setFirstResult(max(0, ($page - 1) * $perPage))
            ->setMaxResults($perPage);

        return new Paginator($query, fetchJoinCollection: false);
    }

    /**
     * @return list<Edition>
     */
    public function findNeverBorrowed(?Library $library = null, int $limit = 20): array
    {
        $qb = $this->createQueryBuilder('e')
            ->andWhere(
                'NOT EXISTS (
                    SELECT l.id FROM App\Entity\Loan l
                    JOIN l.copy c
                    WHERE c.edition = e '.($library ? 'AND c.library = :library' : '').'
                )'
            )
            ->orderBy('e.title', 'ASC')
            ->setMaxResults($limit);

        if (null !== $library) {
            $qb->setParameter('library', $library);
        }

        return $qb->getQuery()->getResult();
    }

    private function applyLibraryFilter(QueryBuilder $qb, ?Library $library): void
    {
        if (null === $library) {
            return;
        }

        $qb->andWhere(
            'EXISTS (SELECT c2.id FROM App\Entity\Copy c2 WHERE c2.edition = e AND c2.library = :library)'
        )->setParameter('library', $library);
    }

    private function applyAvailabilityFilter(QueryBuilder $qb, ?Library $library): void
    {
        $sub = 'SELECT c3.id FROM App\Entity\Copy c3
                WHERE c3.edition = e
                AND c3.status = :availableStatus
                AND NOT EXISTS (
                    SELECT t3.id FROM App\Entity\Transfer t3
                    WHERE t3.copy = c3 AND t3.status IN (:activeTransferStatuses)
                )';

        if (null !== $library) {
            $sub .= ' AND c3.library = :availableLibrary';
            $qb->setParameter('availableLibrary', $library);
        }

        $qb->andWhere('EXISTS ('.$sub.')')
            ->setParameter('availableStatus', CopyStatus::AVAILABLE->value)
            ->setParameter('activeTransferStatuses', self::ACTIVE_TRANSFER_STATUSES);
    }
}
