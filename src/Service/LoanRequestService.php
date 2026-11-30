<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Library;
use App\Entity\LoanRequest;
use App\Entity\LoanRequestStatusHistory;
use App\Entity\User;
use App\Enum\CopyStatus;
use App\Enum\RequestStatus;
use App\Exception\BusinessRuleException;
use App\Exception\NoCopyAvailableException;
use App\Repository\LoanRequestRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

class LoanRequestService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LoanRequestRepository $loanRequestRepository,
        private readonly BorrowingEligibilityService $eligibilityService,
        private readonly CopyAvailabilityService $copyAvailabilityService,
        private readonly ReservationService $reservationService,
        private readonly TransferService $transferService,
        private readonly SettingsProvider $settingsProvider,
        private readonly ClockInterface $clock,
    ) {
    }

    public function request(User $client, Edition $edition, Library $library): LoanRequest
    {
        return $this->entityManager->wrapInTransaction(function () use ($client, $edition, $library): LoanRequest {
            $this->eligibilityService->assertCanBorrow($client);
            $this->eligibilityService->assertNoDuplicateActiveRequest($client, $edition);

            $copy = $this->copyAvailabilityService->findAvailableCopy($edition, $library);

            if (null === $copy) {
                $otherCopy = $this->copyAvailabilityService->findAnyAvailableCopy($edition);
                if (null === $otherCopy) {
                    throw new NoCopyAvailableException();
                }

                $this->transferService->request($otherCopy, $library, $client);
            }

            $request = (new LoanRequest())
                ->setClient($client)
                ->setEdition($edition)
                ->setRequestedLibrary($library)
                ->setRequestedAt($this->clock->now());

            $this->recordHistory($request, RequestStatus::PENDING, $client, 'Demande créée par l’adhérent.');
            $this->entityManager->persist($request);
            $this->entityManager->flush();

            return $request;
        });
    }

    public function approve(LoanRequest $request, User $librarian): void
    {
        $this->entityManager->wrapInTransaction(function () use ($request, $librarian): void {
            $client = $request->getClient();
            $edition = $request->getEdition();
            $library = $request->getRequestedLibrary();

            if (null === $client || null === $edition || null === $library) {
                throw new BusinessRuleException('La demande est incomplète.');
            }

            $rules = $this->eligibilityService->assertCanBorrow($client);
            $copy = $this->copyAvailabilityService->requireAvailableCopy($edition, $library, true);
            $copy->markReservedHold();

            $request->approve(
                $librarian,
                $this->clock->now()->modify(sprintf('+%d days', $rules->reservationHoldDays)),
                $copy,
            );
            $this->recordHistory($request, RequestStatus::APPROVED, $librarian);
            $this->entityManager->flush();
        });
    }

    public function reject(LoanRequest $request, User $librarian, ?string $reason = null): void
    {
        $this->entityManager->wrapInTransaction(function () use ($request, $librarian, $reason): void {
            $request->reject($librarian);
            $this->recordHistory($request, RequestStatus::REJECTED, $librarian, $reason);
            $this->entityManager->flush();
        });
    }

    public function cancel(LoanRequest $request, User $actor): void
    {
        $this->entityManager->wrapInTransaction(function () use ($request, $actor): void {
            $isStaff = \in_array('ROLE_LIBRARIAN', $actor->getRoles(), true)
                || \in_array('ROLE_ADMIN', $actor->getRoles(), true);
            $isOwner = $request->getClient() === $actor;

            if ($isOwner && RequestStatus::PENDING !== $request->getStatus()) {
                throw new BusinessRuleException('Une demande approuvée ne peut plus être annulée par l’adhérent.');
            }

            if (!$isOwner && !$isStaff) {
                throw new BusinessRuleException('Vous ne pouvez pas annuler cette demande.');
            }

            $edition = $request->getEdition();
            $library = $request->getRequestedLibrary();
            $copy = $request->getAssignedCopy();

            $request->cancel();
            $request->clearAssignedCopy();

            if (null !== $copy && CopyStatus::RESERVED_HOLD === $copy->getStatus()) {
                $copy->releaseHold();
            }

            $this->recordHistory($request, RequestStatus::CANCELED, $actor);
            $this->entityManager->flush();

            if (null !== $edition && null !== $library) {
                $this->reservationService->offerNext($edition, $library);
            }
        });
    }

    public function expireApproval(LoanRequest $request): void
    {
        $this->entityManager->wrapInTransaction(function () use ($request): void {
            if (RequestStatus::APPROVED !== $request->getStatus()) {
                return;
            }

            $edition = $request->getEdition();
            $library = $request->getRequestedLibrary();
            $copy = $request->getAssignedCopy();

            $request->cancel();
            $request->clearAssignedCopy();

            if (null !== $copy && CopyStatus::RESERVED_HOLD === $copy->getStatus()) {
                $copy->releaseHold();
            }

            $this->recordHistory($request, RequestStatus::CANCELED, null, 'Délai de retrait dépassé.');
            $this->entityManager->flush();

            if (null !== $edition && null !== $library) {
                $this->reservationService->offerNext($edition, $library);
            }
        });
    }

    public function findForClient(User $client): array
    {
        return $this->loanRequestRepository->findForClient($client);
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
}
