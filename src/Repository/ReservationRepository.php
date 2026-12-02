<?php

namespace App\Repository;

use App\Entity\Edition;
use App\Entity\Library;
use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\ReservationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Reservation>
 */
class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    public function findActiveForClientAndEdition(User $client, Edition $edition): ?Reservation
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.client = :client')
            ->andWhere('r.edition = :edition')
            ->andWhere('r.status IN (:statuses)')
            ->setParameter('client', $client)
            ->setParameter('edition', $edition)
            ->setParameter('statuses', [ReservationStatus::WAITING->value, ReservationStatus::READY->value])
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findNextWaiting(Edition $edition, Library $library, bool $lock = false): ?Reservation
    {
        $query = $this->createQueryBuilder('r')
            ->andWhere('r.edition = :edition')
            ->andWhere('r.library = :library')
            ->andWhere('r.status = :status')
            ->setParameter('edition', $edition)
            ->setParameter('library', $library)
            ->setParameter('status', ReservationStatus::WAITING->value)
            ->orderBy('r.reservedAt', 'ASC')
            ->addOrderBy('r.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery();

        if ($lock) {
            $query->setLockMode(LockMode::PESSIMISTIC_WRITE);
        }

        return $query->getOneOrNullResult();
    }

    /**
     * @return list<Reservation>
     */
    public function findWaitingQueue(Edition $edition, Library $library): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.edition = :edition')
            ->andWhere('r.library = :library')
            ->andWhere('r.status = :status')
            ->setParameter('edition', $edition)
            ->setParameter('library', $library)
            ->setParameter('status', ReservationStatus::WAITING->value)
            ->orderBy('r.reservedAt', 'ASC')
            ->addOrderBy('r.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function hasActiveForEditionAndLibrary(Edition $edition, Library $library): bool
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.edition = :edition')
            ->andWhere('r.library = :library')
            ->andWhere('r.status IN (:statuses)')
            ->setParameter('edition', $edition)
            ->setParameter('library', $library)
            ->setParameter('statuses', [ReservationStatus::WAITING->value, ReservationStatus::READY->value])
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function countWaiting(Edition $edition, Library $library): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.edition = :edition')
            ->andWhere('r.library = :library')
            ->andWhere('r.status = :status')
            ->setParameter('edition', $edition)
            ->setParameter('library', $library)
            ->setParameter('status', ReservationStatus::WAITING->value)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return list<Reservation>
     */
    public function findForClient(User $client, ?string $status = null, ?string $q = null): array
    {
        return $this->createForClientQueryBuilder($client, $status, $q)->getQuery()->getResult();
    }

    public function paginateForClient(User $client, ?string $status, ?string $q, int $page, int $perPage): Paginator
    {
        $query = $this->createForClientQueryBuilder($client, $status, $q)->getQuery()
            ->setFirstResult(max(0, ($page - 1) * $perPage))
            ->setMaxResults($perPage);

        return new Paginator($query, fetchJoinCollection: false);
    }

    private function createForClientQueryBuilder(User $client, ?string $status, ?string $q): QueryBuilder
    {
        $qb = $this->createQueryBuilder('r')
            ->andWhere('r.client = :client')
            ->setParameter('client', $client)
            ->orderBy('r.reservedAt', 'DESC');

        if (null !== $status && '' !== $status) {
            $qb->andWhere('r.status = :status')->setParameter('status', $status);
        }

        if (null !== $q && '' !== trim($q)) {
            $qb->join('r.edition', 'e')
                ->andWhere('e.title LIKE :q')
                ->setParameter('q', '%'.trim($q).'%');
        }

        return $qb;
    }

    /**
     * @return list<Reservation>
     */
    public function findReadyForClient(User $client): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.client = :client')
            ->andWhere('r.status = :status')
            ->setParameter('client', $client)
            ->setParameter('status', ReservationStatus::READY->value)
            ->orderBy('r.readyUntil', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function countActiveForClient(User $client): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.client = :client')
            ->andWhere('r.status IN (:statuses)')
            ->setParameter('client', $client)
            ->setParameter('statuses', [ReservationStatus::WAITING->value, ReservationStatus::READY->value])
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countReadyForClient(User $client): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.client = :client')
            ->andWhere('r.status = :status')
            ->setParameter('client', $client)
            ->setParameter('status', ReservationStatus::READY->value)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return list<Reservation>
     */
    public function findExpiredReady(\DateTimeImmutable $now, int $limit = 100): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.status = :status')
            ->andWhere('r.readyUntil IS NOT NULL')
            ->andWhere('r.readyUntil < :now')
            ->setParameter('status', ReservationStatus::READY->value)
            ->setParameter('now', $now)
            ->orderBy('r.readyUntil', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Reservation>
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
        $qb = $this->createQueryBuilder('r')
            ->join('r.client', 'u')
            ->join('r.edition', 'e')
            ->orderBy('r.reservedAt', 'ASC');

        if (null !== $status && '' !== $status) {
            $qb->andWhere('r.status = :status')->setParameter('status', $status);
        }

        if (null !== $library) {
            $qb->andWhere('r.library = :library')->setParameter('library', $library);
        }

        if (null !== $q && '' !== trim($q)) {
            $qb->andWhere('e.title LIKE :q OR u.firstName LIKE :q OR u.lastName LIKE :q OR u.email LIKE :q')
                ->setParameter('q', '%'.trim($q).'%');
        }

        return $qb;
    }

    public function countByStatus(ReservationStatus $status, ?Library $library = null): int
    {
        $qb = $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.status = :status')
            ->setParameter('status', $status->value);

        if (null !== $library) {
            $qb->andWhere('r.library = :library')->setParameter('library', $library);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }
}
