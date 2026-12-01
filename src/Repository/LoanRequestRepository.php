<?php

namespace App\Repository;

use App\Entity\Edition;
use App\Entity\Library;
use App\Entity\LoanRequest;
use App\Entity\User;
use App\Enum\RequestStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<LoanRequest>
 */
class LoanRequestRepository extends ServiceEntityRepository
{
    private const OPEN_STATUSES = ['pending', 'approved', 'borrowed', 'overdue'];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LoanRequest::class);
    }

    public function findOpenForClientAndEdition(User $client, Edition $edition): ?LoanRequest
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.client = :client')
            ->andWhere('r.edition = :edition')
            ->andWhere('r.status IN (:statuses)')
            ->setParameter('client', $client)
            ->setParameter('edition', $edition)
            ->setParameter('statuses', self::OPEN_STATUSES)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<LoanRequest>
     */
    public function findForClient(User $client, ?string $status = null, ?string $q = null): array
    {
        $qb = $this->createQueryBuilder('r')
            ->andWhere('r.client = :client')
            ->setParameter('client', $client)
            ->orderBy('r.requestedAt', 'DESC');

        if (null !== $status && '' !== $status) {
            $qb->andWhere('r.status = :status')->setParameter('status', $status);
        }

        if (null !== $q && '' !== trim($q)) {
            $qb->join('r.edition', 'e')
                ->andWhere('e.title LIKE :q')
                ->setParameter('q', '%'.trim($q).'%');
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<LoanRequest>
     */
    public function findForIndex(?string $status = null, ?Library $library = null, ?string $q = null): array
    {
        $qb = $this->createQueryBuilder('r')
            ->join('r.client', 'u')
            ->join('r.edition', 'e')
            ->orderBy('r.requestedAt', 'ASC');

        if (null !== $status && '' !== $status) {
            $qb->andWhere('r.status = :status')->setParameter('status', $status);
        }

        if (null !== $library) {
            $qb->andWhere('r.requestedLibrary = :library')->setParameter('library', $library);
        }

        if (null !== $q && '' !== trim($q)) {
            $qb->andWhere('e.title LIKE :q OR u.firstName LIKE :q OR u.lastName LIKE :q OR u.email LIKE :q')
                ->setParameter('q', '%'.trim($q).'%');
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<LoanRequest>
     */
    public function findPending(?Library $library = null, int $limit = 50): array
    {
        $qb = $this->createQueryBuilder('r')
            ->join('r.client', 'u')
            ->join('r.edition', 'e')
            ->andWhere('r.status = :status')
            ->setParameter('status', RequestStatus::PENDING->value)
            ->orderBy('r.requestedAt', 'ASC')
            ->setMaxResults($limit);

        if (null !== $library) {
            $qb->andWhere('r.requestedLibrary = :library')->setParameter('library', $library);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<LoanRequest>
     */
    public function findApprovedExpired(\DateTimeImmutable $now, int $limit = 100): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.status = :status')
            ->andWhere('r.pickupExpiresAt IS NOT NULL')
            ->andWhere('r.pickupExpiresAt < :now')
            ->setParameter('status', RequestStatus::APPROVED->value)
            ->setParameter('now', $now)
            ->orderBy('r.pickupExpiresAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function countApprovedForClient(User $client): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.client = :client')
            ->andWhere('r.status = :status')
            ->setParameter('client', $client)
            ->setParameter('status', RequestStatus::APPROVED->value)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countByStatus(RequestStatus $status, ?Library $library = null): int
    {
        $qb = $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.status = :status')
            ->setParameter('status', $status->value);

        if (null !== $library) {
            $qb->andWhere('r.requestedLibrary = :library')->setParameter('library', $library);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }
}
