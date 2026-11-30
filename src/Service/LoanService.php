<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Library;
use App\Entity\Loan;
use App\Entity\LoanRenewal;
use App\Entity\LoanRequest;
use App\Entity\LoanRequestStatusHistory;
use App\Entity\User;
use App\Enum\LoanStatus;
use App\Enum\PenaltyType;
use App\Enum\RequestStatus;
use App\Exception\LoanLimitReachedException;
use App\Exception\RenewalForbiddenException;
use App\Exception\UnpaidPenaltyException;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

class LoanService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LoanRepository $loanRepository,
        private readonly ReservationRepository $reservationRepository,
        private readonly ReservationService $reservationService,
        private readonly PenaltyService $penaltyService,
        private readonly BorrowingEligibilityService $eligibilityService,
        private readonly SettingsProvider $settingsProvider,
        private readonly LoanPolicy $loanPolicy,
        private readonly ClockInterface $clock,
    ) {
    }

    public function checkout(LoanRequest $request, User $librarian, ?Copy $copy = null): Loan
    {
        return $this->entityManager->wrapInTransaction(function () use ($request, $librarian, $copy): Loan {
            $client = $request->getClient();
            $edition = $request->getEdition();
            $library = $request->getRequestedLibrary();

            if (null === $client || null === $edition || null === $library) {
                throw new \DomainException('La demande est incomplète.');
            }

            $copy ??= $request->getAssignedCopy();
            if (null === $copy) {
                throw new \DomainException('Aucun exemplaire n’est affecté à cette demande.');
            }

            $rules = $this->settingsProvider->rulesFor($client);

            if ($this->penaltyService->hasUnpaid($client)) {
                throw new UnpaidPenaltyException();
            }

            if ($this->loanRepository->countOpenForClient($client) >= $rules->maxConcurrentLoans) {
                throw new LoanLimitReachedException();
            }

            $now = $this->clock->now();
            $loan = (new Loan())
                ->setLoanRequest($request)
                ->setCopy($copy)
                ->setClient($client)
                ->setPickupLibrary($library)
                ->setBorrowedAt($now)
                ->setDueAt($this->loanPolicy->dueAt($now, $rules));

            $copy->markLoaned();
            $request->markBorrowed();
            $request->setPickupExpiresAt(null);
            $this->recordHistory($request, RequestStatus::BORROWED, $librarian);

            $this->entityManager->persist($loan);
            $this->entityManager->flush();

            return $loan;
        });
    }

    public function checkoutReservation(\App\Entity\Reservation $reservation, User $librarian): Loan
    {
        return $this->entityManager->wrapInTransaction(function () use ($reservation, $librarian): Loan {
            $client = $reservation->getClient();
            $copy = $reservation->getHeldCopy();
            $library = $reservation->getLibrary();

            if (null === $client || null === $copy || null === $library) {
                throw new \DomainException('La réservation est incomplète.');
            }

            $rules = $this->settingsProvider->rulesFor($client);

            if ($this->penaltyService->hasUnpaid($client)) {
                throw new UnpaidPenaltyException();
            }

            if ($this->loanRepository->countOpenForClient($client) >= $rules->maxConcurrentLoans) {
                throw new LoanLimitReachedException();
            }

            $now = $this->clock->now();
            $loan = (new Loan())
                ->setCopy($copy)
                ->setClient($client)
                ->setPickupLibrary($library)
                ->setBorrowedAt($now)
                ->setDueAt($this->loanPolicy->dueAt($now, $rules));

            $copy->markLoaned();
            $reservation->fulfill($loan);

            $this->entityManager->persist($loan);
            $this->entityManager->flush();

            return $loan;
        });
    }

    public function returnLoan(Loan $loan, User $librarian, ?Library $returnLibrary = null): void
    {
        $this->entityManager->wrapInTransaction(function () use ($loan, $librarian, $returnLibrary): void {
            $now = $this->clock->now();
            $copy = $loan->getCopy();
            $client = $loan->getClient();

            if (null === $copy || null === $client) {
                throw new \DomainException('Le prêt est incomplet.');
            }

            $daysLate = $this->loanPolicy->daysLate($loan, $now);

            $loan->markReturned($now);
            if (null !== $returnLibrary) {
                $loan->setReturnLibrary($returnLibrary);
            }

            $copy->markReturned();

            $request = $loan->getLoanRequest();
            if (null !== $request && \in_array($request->getStatus(), [RequestStatus::BORROWED, RequestStatus::OVERDUE], true)) {
                $request->markReturned();
                $request->clearAssignedCopy();
                $this->recordHistory($request, RequestStatus::RETURNED, $librarian);
            }

            if ($daysLate > 0) {
                $this->penaltyService->createLatePenalty($loan, $daysLate, $this->rulesForPenalty($client));
            }

            $this->entityManager->flush();
            $this->reservationService->handleReturnedCopy($copy);
        });
    }

    public function renew(Loan $loan, User $actor): void
    {
        $this->entityManager->wrapInTransaction(function () use ($loan, $actor): void {
            $client = $loan->getClient();
            $copy = $loan->getCopy();
            if (null === $client || null === $copy) {
                throw new \DomainException('Le prêt est incomplet.');
            }

            $rules = $this->settingsProvider->rulesFor($client);

            if (!$rules->renewalAllowed || $loan->getRenewalCount() >= $rules->maxRenewals) {
                throw new RenewalForbiddenException('Cette formule ne permet plus de prolongation.');
            }

            if (LoanStatus::ACTIVE !== $loan->getStatus()) {
                throw new RenewalForbiddenException('Seul un prêt en cours peut être prolongé.');
            }

            $edition = $copy->getEdition();
            $library = $loan->getPickupLibrary();
            if (null !== $edition && null !== $library
                && $this->reservationRepository->hasActiveForEditionAndLibrary($edition, $library)
            ) {
                throw new RenewalForbiddenException('Un adhérent attend cet exemplaire.');
            }

            if ($this->penaltyService->hasUnpaid($client)) {
                throw new UnpaidPenaltyException();
            }

            $previousDueAt = $loan->getDueAt();
            $newDueAt = $this->loanPolicy->renewalDueAt($loan, $rules);
            $loan->renew($newDueAt);

            $renewal = (new LoanRenewal())
                ->setLoan($loan)
                ->setPreviousDueAt($previousDueAt)
                ->setNewDueAt($newDueAt)
                ->setRenewedBy($actor);

            $this->entityManager->persist($renewal);
            $this->entityManager->flush();
        });
    }

    public function markOverdue(Loan $loan): void
    {
        $this->entityManager->wrapInTransaction(function () use ($loan): void {
            if (LoanStatus::ACTIVE !== $loan->getStatus()) {
                return;
            }

            $client = $loan->getClient();
            if (null === $client) {
                return;
            }

            $loan->markOverdue();

            $request = $loan->getLoanRequest();
            if (null !== $request && RequestStatus::BORROWED === $request->getStatus()) {
                $request->markOverdue();
                $this->recordHistory($request, RequestStatus::OVERDUE, null, 'Retard détecté automatiquement.');
            }

            $daysLate = $this->loanPolicy->daysLate($loan, $this->clock->now());
            $this->penaltyService->createLatePenalty($loan, $daysLate, $this->rulesForPenalty($client));
            $this->entityManager->flush();
        });
    }

    public function markLost(Loan $loan, User $librarian, int $amountCents, ?string $reason = null): void
    {
        $this->closeAsUnavailable($loan, $librarian, PenaltyType::LOST, $amountCents, $reason);
    }

    public function markDamaged(Loan $loan, User $librarian, int $amountCents, ?string $reason = null): void
    {
        $this->closeAsUnavailable($loan, $librarian, PenaltyType::DAMAGED, $amountCents, $reason);
    }

    private function closeAsUnavailable(Loan $loan, User $librarian, PenaltyType $type, int $amountCents, ?string $reason): void
    {
        $this->entityManager->wrapInTransaction(function () use ($loan, $librarian, $type, $amountCents, $reason): void {
            $copy = $loan->getCopy();
            if (null === $copy) {
                throw new \DomainException('Le prêt ne référence aucun exemplaire.');
            }

            $loan->markReturned($this->clock->now());

            if (PenaltyType::LOST === $type) {
                $copy->markLost();
            } else {
                $copy->markDamaged();
            }

            $request = $loan->getLoanRequest();
            if (null !== $request && \in_array($request->getStatus(), [RequestStatus::BORROWED, RequestStatus::OVERDUE], true)) {
                $request->markReturned();
                $request->clearAssignedCopy();
                $this->recordHistory($request, RequestStatus::RETURNED, $librarian, $reason);
            }

            $this->penaltyService->createManualPenalty(
                $loan,
                $type,
                $amountCents,
                $reason ?? (PenaltyType::LOST === $type ? 'Exemplaire perdu.' : 'Exemplaire abîmé.'),
            );

            $this->entityManager->flush();
        });
    }

    private function recordHistory(LoanRequest $request, RequestStatus $status, ?User $actor, ?string $comment = null): void
    {
        $entry = (new LoanRequestStatusHistory())
            ->setStatus($status)
            ->setActor($actor)
            ->setComment($comment);

        $request->addStatusHistory($entry);
        $this->entityManager->persist($entry);
    }

    private function rulesForPenalty(User $client): LoanRules
    {
        try {
            return $this->settingsProvider->rulesFor($client);
        } catch (\App\Exception\SubscriptionExpiredException) {
            return $this->settingsProvider->fallbackRules();
        }
    }
}
