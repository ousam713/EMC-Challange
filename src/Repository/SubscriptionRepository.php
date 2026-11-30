<?php

namespace App\Repository;

use App\Entity\Subscription;
use App\Entity\User;
use App\Enum\SubscriptionStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Subscription>
 */
class SubscriptionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Subscription::class);
    }

    public function findActiveForClient(User $client, \DateTimeImmutable $now): ?Subscription
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.client = :client')
            ->andWhere('s.status = :status')
            ->andWhere('(s.startsAt IS NULL OR s.startsAt <= :now)')
            ->andWhere('(s.endsAt IS NULL OR s.endsAt >= :now)')
            ->setParameter('client', $client)
            ->setParameter('status', SubscriptionStatus::ACTIVE->value)
            ->setParameter('now', $now)
            ->orderBy('s.endsAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
