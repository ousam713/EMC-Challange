<?php

namespace App\Repository;

use App\Entity\Loan;
use App\Entity\Penalty;
use App\Entity\User;
use App\Enum\PenaltyStatus;
use App\Enum\PenaltyType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Penalty>
 */
class PenaltyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Penalty::class);
    }

    public function findOneByLoanAndType(Loan $loan, PenaltyType $type): ?Penalty
    {
        return $this->findOneBy(['loan' => $loan, 'type' => $type]);
    }

    public function hasUnpaidForClient(User $client): bool
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->andWhere('p.client = :client')
            ->andWhere('p.status = :status')
            ->setParameter('client', $client)
            ->setParameter('status', PenaltyStatus::PENDING->value)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function unpaidTotalCents(User $client): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COALESCE(SUM(p.amountCents), 0)')
            ->andWhere('p.client = :client')
            ->andWhere('p.status = :status')
            ->setParameter('client', $client)
            ->setParameter('status', PenaltyStatus::PENDING->value)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return list<Penalty>
     */
    public function findForClient(User $client): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.client = :client')
            ->setParameter('client', $client)
            ->orderBy('p.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
