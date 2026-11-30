<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Library;
use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\CopyStatus;
use App\Exception\ReservationException;
use App\Exception\SubscriptionExpiredException;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

class ReservationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReservationRepository $reservationRepository,
        private readonly CopyAvailabilityService $copyAvailabilityService,
        private readonly BorrowingEligibilityService $eligibilityService,
        private readonly SettingsProvider $settingsProvider,
        private readonly ClockInterface $clock,
    ) {
    }

    public function reserve(User $client, Edition $edition, Library $library): Reservation
    {
        return $this->entityManager->wrapInTransaction(function () use ($client, $edition, $library): Reservation {
            $this->eligibilityService->assertCanBorrow($client);
            $this->eligibilityService->assertNoDuplicateActiveRequest($client, $edition);

            $rules = $this->eligibilityService->rulesFor($client);
            if ($this->reservationRepository->countActiveForClient($client) >= $rules->maxReservations) {
                throw new ReservationException('Le plafond de réservations de votre formule est atteint.');
            }

            $reservation = (new Reservation())
                ->setClient($client)
                ->setEdition($edition)
                ->setLibrary($library)
                ->setQueuePosition($this->reservationRepository->countWaiting($edition, $library) + 1);

            $this->entityManager->persist($reservation);
            $this->entityManager->flush();

            return $reservation;
        });
    }

    public function cancel(Reservation $reservation, User $actor): void
    {
        $this->entityManager->wrapInTransaction(function () use ($reservation, $actor): void {
            if ($reservation->getClient() !== $actor && !\in_array('ROLE_LIBRARIAN', $actor->getRoles(), true) && !\in_array('ROLE_ADMIN', $actor->getRoles(), true)) {
                throw new ReservationException('Vous ne pouvez annuler que vos propres réservations.');
            }

            $edition = $reservation->getEdition();
            $library = $reservation->getLibrary();
            $heldCopy = $reservation->getHeldCopy();

            $reservation->cancel();

            if (null !== $heldCopy && CopyStatus::RESERVED_HOLD === $heldCopy->getStatus()) {
                $heldCopy->releaseHold();
            }

            $this->entityManager->flush();

            if (null !== $edition && null !== $library) {
                $this->recomputeQueue($edition, $library);
                $this->offerNext($edition, $library);
            }
        });
    }

    public function expire(Reservation $reservation): void
    {
        $this->entityManager->wrapInTransaction(function () use ($reservation): void {
            $edition = $reservation->getEdition();
            $library = $reservation->getLibrary();
            $heldCopy = $reservation->getHeldCopy();

            $reservation->expire();

            if (null !== $heldCopy && CopyStatus::RESERVED_HOLD === $heldCopy->getStatus()) {
                $heldCopy->releaseHold();
            }

            $this->entityManager->flush();

            if (null !== $edition && null !== $library) {
                $this->recomputeQueue($edition, $library);
                $this->offerNext($edition, $library);
            }
        });
    }

    public function offerNext(Edition $edition, Library $library): ?Reservation
    {
        $reservation = $this->reservationRepository->findNextWaiting($edition, $library, true);
        if (null === $reservation) {
            return null;
        }

        $copy = $this->copyAvailabilityService->findAvailableCopy($edition, $library, true);
        if (null === $copy) {
            return null;
        }

        $copy->markReservedHold();
        $reservation->markReady($this->readyUntil($reservation), $copy);

        $this->entityManager->flush();
        $this->recomputeQueue($edition, $library);

        return $reservation;
    }

    public function handleReturnedCopy(Copy $copy): void
    {
        $edition = $copy->getEdition();
        $library = $copy->getLibrary();

        if (null === $edition || null === $library) {
            return;
        }

        $this->offerNext($edition, $library);
    }

    public function recomputeQueue(Edition $edition, Library $library): void
    {
        $position = 1;
        foreach ($this->reservationRepository->findWaitingQueue($edition, $library) as $reservation) {
            $reservation->setQueuePosition($position++);
        }

        $this->entityManager->flush();
    }

    private function readyUntil(Reservation $reservation): \DateTimeImmutable
    {
        $client = $reservation->getClient();
        $holdDays = $this->settingsProvider->getSettings()->getReservationHoldDays();

        if (null !== $client) {
            try {
                $holdDays = $this->eligibilityService->rulesFor($client)->reservationHoldDays;
            } catch (SubscriptionExpiredException) {
            }
        }

        return $this->clock->now()->modify(sprintf('+%d days', max(1, $holdDays)));
    }
}
