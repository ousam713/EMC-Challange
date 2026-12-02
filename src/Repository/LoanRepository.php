<?php

namespace App\Repository;

use App\Entity\Edition;
use App\Entity\Library;
use App\Entity\Loan;
use App\Entity\User;
use App\Enum\LoanStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Loan>
 */
class LoanRepository extends ServiceEntityRepository
{
    private const OPEN_STATUSES = ['active', 'overdue'];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Loan::class);
    }

    public function countOpenForClient(User $client): int
    {
        return (int) $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->andWhere('l.client = :client')
            ->andWhere('l.status IN (:statuses)')
            ->setParameter('client', $client)
            ->setParameter('statuses', self::OPEN_STATUSES)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findOpenForClientAndEdition(User $client, Edition $edition): ?Loan
    {
        return $this->createQueryBuilder('l')
            ->join('l.copy', 'c')
            ->andWhere('l.client = :client')
            ->andWhere('c.edition = :edition')
            ->andWhere('l.status IN (:statuses)')
            ->setParameter('client', $client)
            ->setParameter('edition', $edition)
            ->setParameter('statuses', self::OPEN_STATUSES)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<Loan>
     */
    public function findForClient(User $client): array
    {
        return $this->createQueryBuilder('l')
            ->andWhere('l.client = :client')
            ->setParameter('client', $client)
            ->orderBy('l.borrowedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Loan>
     */
    public function findForIndex(?string $status = null, ?Library $library = null, ?string $q = null): array
    {
        return $this->createForIndexQueryBuilder($status, $library, $q)->getQuery()->getResult();
    }

    public function paginateForIndex(?string $status, ?Library $library, ?string $q, int $page, int $perPage): Paginator
    {
        $query = $this->createForIndexQueryBuilder($status, $library, $q)->getQuery()
            ->setFirstResult(max(0, ($page - 1) * $perPage))
            ->setMaxResults($perPage);

        return new Paginator($query, fetchJoinCollection: false);
    }

    private function createForIndexQueryBuilder(?string $status, ?Library $library, ?string $q): QueryBuilder
    {
        $qb = $this->createQueryBuilder('l')
            ->join('l.copy', 'c')
            ->join('c.edition', 'e')
            ->join('l.client', 'u')
            ->orderBy('l.borrowedAt', 'DESC');

        if (null !== $status && '' !== $status) {
            $qb->andWhere('l.status = :status')->setParameter('status', $status);
        }

        if (null !== $library) {
            $qb->andWhere('l.pickupLibrary = :library')->setParameter('library', $library);
        }

        if (null !== $q && '' !== trim($q)) {
            $qb->andWhere('e.title LIKE :q OR u.firstName LIKE :q OR u.lastName LIKE :q OR u.email LIKE :q OR c.inventoryCode LIKE :q')
                ->setParameter('q', '%'.trim($q).'%');
        }

        return $qb;
    }

    /**
     * @return list<Loan>
     */
    public function findOverdue(?Library $library = null): array
    {
        return $this->findForIndex(LoanStatus::OVERDUE->value, $library);
    }

    /**
     * @return list<Loan>
     */
    public function findActiveDueBefore(\DateTimeImmutable $date): array
    {
        return $this->createQueryBuilder('l')
            ->andWhere('l.status = :status')
            ->andWhere('l.dueAt < :date')
            ->setParameter('status', LoanStatus::ACTIVE->value)
            ->setParameter('date', $date)
            ->orderBy('l.dueAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function countInPeriod(\DateTimeImmutable $from, \DateTimeImmutable $to, ?Library $library = null): int
    {
        $qb = $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->andWhere('l.borrowedAt >= :from')
            ->andWhere('l.borrowedAt < :to')
            ->setParameter('from', $from)
            ->setParameter('to', $to);

        if (null !== $library) {
            $qb->andWhere('l.pickupLibrary = :library')->setParameter('library', $library);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function countOverdueInPeriod(\DateTimeImmutable $from, \DateTimeImmutable $to, ?Library $library = null): int
    {
        $qb = $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->andWhere('l.borrowedAt >= :from')
            ->andWhere('l.borrowedAt < :to')
            ->andWhere('l.status = :status')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->setParameter('status', LoanStatus::OVERDUE->value);

        if (null !== $library) {
            $qb->andWhere('l.pickupLibrary = :library')->setParameter('library', $library);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function countDistinctClientsInPeriod(\DateTimeImmutable $from, \DateTimeImmutable $to, ?Library $library = null): int
    {
        $qb = $this->createQueryBuilder('l')
            ->select('COUNT(DISTINCT IDENTITY(l.client))')
            ->andWhere('l.borrowedAt >= :from')
            ->andWhere('l.borrowedAt < :to')
            ->setParameter('from', $from)
            ->setParameter('to', $to);

        if (null !== $library) {
            $qb->andWhere('l.pickupLibrary = :library')->setParameter('library', $library);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @return array{total: int, days: float}
     */
    public function averageDurationInPeriod(\DateTimeImmutable $from, \DateTimeImmutable $to, ?Library $library = null): array
    {
        $qb = $this->createQueryBuilder('l')
            ->andWhere('l.returnedAt IS NOT NULL')
            ->andWhere('l.borrowedAt >= :from')
            ->andWhere('l.borrowedAt < :to')
            ->setParameter('from', $from)
            ->setParameter('to', $to);

        if (null !== $library) {
            $qb->andWhere('l.pickupLibrary = :library')->setParameter('library', $library);
        }

        $total = 0;
        $seconds = 0;

        /** @var Loan $loan */
        foreach ($qb->getQuery()->getResult() as $loan) {
            $returnedAt = $loan->getReturnedAt();
            if (null === $returnedAt) {
                continue;
            }

            ++$total;
            $seconds += $returnedAt->getTimestamp() - $loan->getBorrowedAt()->getTimestamp();
        }

        return [
            'total' => $total,
            'days' => $seconds / 86400,
        ];
    }

    /**
     * @return list<array{editionId: int, title: string, loans: int}>
     */
    public function mostBorrowedInPeriod(\DateTimeImmutable $from, \DateTimeImmutable $to, ?Library $library = null, int $limit = 10): array
    {
        $qb = $this->createQueryBuilder('l')
            ->select('IDENTITY(c.edition) AS editionId, e.title AS title, COUNT(l.id) AS loans')
            ->join('l.copy', 'c')
            ->join('c.edition', 'e')
            ->andWhere('l.borrowedAt >= :from')
            ->andWhere('l.borrowedAt < :to')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->groupBy('c.edition')
            ->addGroupBy('e.title')
            ->orderBy('loans', 'DESC')
            ->addOrderBy('e.title', 'ASC')
            ->setMaxResults($limit);

        if (null !== $library) {
            $qb->andWhere('l.pickupLibrary = :library')->setParameter('library', $library);
        }

        return $qb->getQuery()->getArrayResult();
    }

    /**
     * @return list<array{libraryId: int, name: string, loans: int}>
     */
    public function activityByLibraryInPeriod(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->createQueryBuilder('l')
            ->select('IDENTITY(l.pickupLibrary) AS libraryId, lib.name AS name, COUNT(l.id) AS loans')
            ->join('l.pickupLibrary', 'lib')
            ->andWhere('l.borrowedAt >= :from')
            ->andWhere('l.borrowedAt < :to')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->groupBy('l.pickupLibrary')
            ->addGroupBy('lib.name')
            ->orderBy('loans', 'DESC')
            ->getQuery()
            ->getArrayResult();
    }

    public function countByStatus(LoanStatus $status, ?Library $library = null): int
    {
        $qb = $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->andWhere('l.status = :status')
            ->setParameter('status', $status->value);

        if (null !== $library) {
            $qb->andWhere('l.pickupLibrary = :library')->setParameter('library', $library);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function countOpenForEdition(Edition $edition): int
    {
        return (int) $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->join('l.copy', 'c')
            ->andWhere('c.edition = :edition')
            ->andWhere('l.status IN (:statuses)')
            ->setParameter('edition', $edition)
            ->setParameter('statuses', self::OPEN_STATUSES)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
