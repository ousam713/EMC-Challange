<?php

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Library;
use App\Enum\CopyStatus;
use App\Enum\TransferStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Copy>
 */
class CopyRepository extends ServiceEntityRepository
{
    private const ACTIVE_TRANSFER_STATUSES = [
        'requested',
        'approved',
        'in_transit',
    ];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Copy::class);
    }

    public function findAvailableForEditionAndLibrary(Edition $edition, Library $library, bool $lock = false): ?Copy
    {
        $query = $this->createQueryBuilder('c')
            ->andWhere('c.edition = :edition')
            ->andWhere('c.library = :library')
            ->andWhere('c.status = :status')
            ->andWhere('NOT EXISTS (SELECT t.id FROM App\Entity\Transfer t WHERE t.copy = c AND t.status IN (:transferStatuses))')
            ->setParameter('edition', $edition)
            ->setParameter('library', $library)
            ->setParameter('status', CopyStatus::AVAILABLE->value)
            ->setParameter('transferStatuses', self::ACTIVE_TRANSFER_STATUSES)
            ->orderBy('c.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery();

        if ($lock) {
            $query->setLockMode(LockMode::PESSIMISTIC_WRITE);
        }

        return $query->getOneOrNullResult();
    }

    public function countAvailableForEditionAndLibrary(Edition $edition, Library $library): int
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->andWhere('c.edition = :edition')
            ->andWhere('c.library = :library')
            ->andWhere('c.status = :status')
            ->andWhere('NOT EXISTS (SELECT t.id FROM App\Entity\Transfer t WHERE t.copy = c AND t.status IN (:transferStatuses))')
            ->setParameter('edition', $edition)
            ->setParameter('library', $library)
            ->setParameter('status', CopyStatus::AVAILABLE->value)
            ->setParameter('transferStatuses', self::ACTIVE_TRANSFER_STATUSES)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findAnyAvailableForEdition(Edition $edition, bool $lock = false): ?Copy
    {
        $query = $this->createQueryBuilder('c')
            ->andWhere('c.edition = :edition')
            ->andWhere('c.status = :status')
            ->andWhere('NOT EXISTS (SELECT t.id FROM App\Entity\Transfer t WHERE t.copy = c AND t.status IN (:transferStatuses))')
            ->setParameter('edition', $edition)
            ->setParameter('status', CopyStatus::AVAILABLE->value)
            ->setParameter('transferStatuses', self::ACTIVE_TRANSFER_STATUSES)
            ->orderBy('c.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery();

        if ($lock) {
            $query->setLockMode(LockMode::PESSIMISTIC_WRITE);
        }

        return $query->getOneOrNullResult();
    }

    public function countAvailableForEdition(Edition $edition): int
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->andWhere('c.edition = :edition')
            ->andWhere('c.status = :status')
            ->andWhere('NOT EXISTS (SELECT t.id FROM App\Entity\Transfer t WHERE t.copy = c AND t.status IN (:transferStatuses))')
            ->setParameter('edition', $edition)
            ->setParameter('status', CopyStatus::AVAILABLE->value)
            ->setParameter('transferStatuses', self::ACTIVE_TRANSFER_STATUSES)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return array<int, int> library id => available copies
     */
    public function availabilityByLibrary(Edition $edition): array
    {
        $rows = $this->createQueryBuilder('c')
            ->select('IDENTITY(c.library) AS libraryId, COUNT(c.id) AS total')
            ->andWhere('c.edition = :edition')
            ->andWhere('c.status = :status')
            ->andWhere('NOT EXISTS (SELECT t.id FROM App\Entity\Transfer t WHERE t.copy = c AND t.status IN (:transferStatuses))')
            ->setParameter('edition', $edition)
            ->setParameter('status', CopyStatus::AVAILABLE->value)
            ->setParameter('transferStatuses', self::ACTIVE_TRANSFER_STATUSES)
            ->groupBy('c.library')
            ->getQuery()
            ->getArrayResult();

        $availability = [];
        foreach ($rows as $row) {
            $availability[(int) $row['libraryId']] = (int) $row['total'];
        }

        return $availability;
    }

    public function countByEdition(Edition $edition): int
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->andWhere('c.edition = :edition')
            ->setParameter('edition', $edition)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countAll(?Library $library = null): int
    {
        $qb = $this->createQueryBuilder('c')->select('COUNT(c.id)');
        if (null !== $library) {
            $qb->andWhere('c.library = :library')->setParameter('library', $library);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function countByStatus(CopyStatus $status, ?Library $library = null): int
    {
        $qb = $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->andWhere('c.status = :status')
            ->setParameter('status', $status->value);

        if (null !== $library) {
            $qb->andWhere('c.library = :library')->setParameter('library', $library);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @return list<Copy>
     */
    public function findHeldCopiesForEdition(Edition $edition): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.edition = :edition')
            ->andWhere('c.status = :status')
            ->setParameter('edition', $edition)
            ->setParameter('status', CopyStatus::RESERVED_HOLD->value)
            ->getQuery()
            ->getResult();
    }

    public function countByLibrary(?Library $library = null): int
    {
        return $this->countAll($library);
    }
}
