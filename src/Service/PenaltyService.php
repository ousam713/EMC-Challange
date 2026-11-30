<?php

namespace App\Service;

use App\Entity\Loan;
use App\Entity\Penalty;
use App\Entity\User;
use App\Enum\PenaltyType;
use App\Repository\PenaltyRepository;
use Doctrine\ORM\EntityManagerInterface;

class PenaltyService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PenaltyRepository $penaltyRepository,
    ) {
    }

    public function createLatePenalty(Loan $loan, int $daysLate, LoanRules $rules): ?Penalty
    {
        $existing = $this->penaltyRepository->findOneByLoanAndType($loan, PenaltyType::LATE);
        if (null !== $existing) {
            return null;
        }

        $penalty = (new Penalty())
            ->setClient($loan->getClient())
            ->setLoan($loan)
            ->setType(PenaltyType::LATE)
            ->setAmountCents($rules->penaltyPerLateDayCents * max(0, $daysLate))
            ->setReason(sprintf('Retard de %d jour(s).', max(0, $daysLate)));

        $this->entityManager->persist($penalty);

        return $penalty;
    }

    public function createManualPenalty(Loan $loan, PenaltyType $type, int $amountCents, string $reason): Penalty
    {
        $existing = $this->penaltyRepository->findOneByLoanAndType($loan, $type);
        if (null !== $existing) {
            return $existing;
        }

        $penalty = (new Penalty())
            ->setClient($loan->getClient())
            ->setLoan($loan)
            ->setType($type)
            ->setAmountCents(max(0, $amountCents))
            ->setReason($reason);

        $this->entityManager->persist($penalty);

        return $penalty;
    }

    public function settle(Penalty $penalty): void
    {
        $penalty->markPaid();
        $this->entityManager->flush();
    }

    public function waive(Penalty $penalty): void
    {
        $penalty->waive();
        $this->entityManager->flush();
    }

    public function hasUnpaid(User $client): bool
    {
        return $this->penaltyRepository->hasUnpaidForClient($client);
    }

    public function unpaidTotalCents(User $client): int
    {
        return $this->penaltyRepository->unpaidTotalCents($client);
    }
}
