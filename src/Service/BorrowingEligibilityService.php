<?php

namespace App\Service;

use App\Entity\Edition;
use App\Entity\User;
use App\Exception\AccountInactiveException;
use App\Exception\DuplicateRequestException;
use App\Exception\LoanLimitReachedException;
use App\Exception\UnpaidPenaltyException;
use App\Repository\LoanRepository;
use App\Repository\LoanRequestRepository;
use App\Repository\PenaltyRepository;
use App\Repository\ReservationRepository;

class BorrowingEligibilityService
{
    public function __construct(
        private readonly LoanRepository $loanRepository,
        private readonly LoanRequestRepository $loanRequestRepository,
        private readonly ReservationRepository $reservationRepository,
        private readonly PenaltyRepository $penaltyRepository,
        private readonly SettingsProvider $settingsProvider,
    ) {
    }

    public function rulesFor(User $client): LoanRules
    {
        if (!$client->isActive()) {
            throw new AccountInactiveException();
        }

        return $this->settingsProvider->rulesFor($client);
    }

    public function assertCanBorrow(User $client): LoanRules
    {
        $rules = $this->rulesFor($client);

        if ($this->penaltyRepository->hasUnpaidForClient($client)) {
            throw new UnpaidPenaltyException();
        }

        if ($this->activeLoadCount($client) >= $rules->maxConcurrentLoans) {
            throw new LoanLimitReachedException();
        }

        return $rules;
    }

    public function assertNoDuplicateActiveRequest(User $client, Edition $edition): void
    {
        if (null !== $this->loanRequestRepository->findOpenForClientAndEdition($client, $edition)
            || null !== $this->loanRepository->findOpenForClientAndEdition($client, $edition)
            || null !== $this->reservationRepository->findActiveForClientAndEdition($client, $edition)
        ) {
            throw new DuplicateRequestException();
        }
    }

    public function activeLoadCount(User $client): int
    {
        return $this->loanRepository->countOpenForClient($client)
            + $this->loanRequestRepository->countApprovedForClient($client)
            + $this->reservationRepository->countReadyForClient($client);
    }
}
