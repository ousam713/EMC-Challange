<?php

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Library;
use App\Entity\Transfer;
use App\Enum\TransferStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Transfer>
 */
class TransferRepository extends ServiceEntityRepository
{
    private const ACTIVE = ['requested', 'approved', 'in_transit'];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Transfer::class);
    }

    public function findActiveForCopy(Copy $copy): ?Transfer
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.copy = :copy')
            ->andWhere('t.status IN (:statuses)')
            ->setParameter('copy', $copy)
            ->setParameter('statuses', self::ACTIVE)
            ->orderBy('t.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<Transfer>
     */
    public function findForIndex(?Library $library = null, ?string $status = null, ?string $q = null): array
    {
        return $this->createForIndexQueryBuilder($library, $status, $q)->getQuery()->getResult();
    }

    public function paginateForIndex(?Library $library, ?string $status, ?string $q, int $page, int $perPage): Paginator
    {
        $query = $this->createForIndexQueryBuilder($library, $status, $q)->getQuery()
            ->setFirstResult(max(0, ($page - 1) * $perPage))
            ->setMaxResults($perPage);

        return new Paginator($query, fetchJoinCollection: false);
    }

    private function createForIndexQueryBuilder(?Library $library, ?string $status, ?string $q): QueryBuilder
    {
        $qb = $this->createQueryBuilder('t')
            ->leftJoin('t.copy', 'c')
            ->orderBy('t.requestedAt', 'DESC')
            ->addOrderBy('t.id', 'DESC');

        if (null !== $library) {
            $qb->andWhere('(t.fromLibrary = :library OR t.toLibrary = :library)')
                ->setParameter('library', $library);
        }

        if (null !== $status && '' !== $status) {
            $qb->andWhere('t.status = :status')->setParameter('status', $status);
        }

        if (null !== $q && '' !== trim($q)) {
            $qb->andWhere('c.inventoryCode LIKE :q OR t.notes LIKE :q')
                ->setParameter('q', '%'.trim($q).'%');
        }

        return $qb;
    }

    public function countActive(?Library $library = null): int
    {
        $qb = $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->andWhere('t.status IN (:statuses)')
            ->setParameter('statuses', self::ACTIVE);

        if (null !== $library) {
            $qb->andWhere('(t.fromLibrary = :library OR t.toLibrary = :library)')
                ->setParameter('library', $library);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function hasActiveTransfer(Copy $copy): bool
    {
        return null !== $this->findActiveForCopy($copy);
    }

    public function findOneByStatus(TransferStatus $status): ?Transfer
    {
        return $this->findOneBy(['status' => $status]);
    }
}
