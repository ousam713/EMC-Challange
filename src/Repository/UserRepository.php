<?php

namespace App\Repository;

use App\Entity\User;
use App\Enum\UserRole;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * @return list<User>
     */
    public function findClients(?string $q = null, ?bool $active = null): array
    {
        return $this->createClientsQueryBuilder($q, $active)->getQuery()->getResult();
    }

    public function paginateClients(?string $q, ?bool $active, int $page, int $perPage): Paginator
    {
        $query = $this->createClientsQueryBuilder($q, $active)->getQuery()
            ->setFirstResult(max(0, ($page - 1) * $perPage))
            ->setMaxResults($perPage);

        return new Paginator($query, fetchJoinCollection: false);
    }

    private function createClientsQueryBuilder(?string $q, ?bool $active): QueryBuilder
    {
        $qb = $this->createQueryBuilder('u')
            ->andWhere('u.role = :role')
            ->setParameter('role', UserRole::CLIENT->value)
            ->orderBy('u.lastName', 'ASC')
            ->addOrderBy('u.firstName', 'ASC');

        if (null !== $q && '' !== trim($q)) {
            $pattern = '%'.mb_strtolower(trim($q)).'%';
            $qb->andWhere('LOWER(u.firstName) LIKE :q OR LOWER(u.lastName) LIKE :q OR LOWER(u.email) LIKE :q')
                ->setParameter('q', $pattern);
        }

        if (null !== $active) {
            $qb->andWhere('u.isActive = :active')->setParameter('active', $active);
        }

        return $qb;
    }

    /**
     * @return list<User>
     */
    public function findByRole(UserRole $role): array
    {
        return $this->findBy(['role' => $role], ['lastName' => 'ASC', 'firstName' => 'ASC']);
    }
}
