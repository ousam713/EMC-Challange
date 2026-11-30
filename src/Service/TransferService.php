<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Library;
use App\Entity\Transfer;
use App\Entity\User;
use App\Enum\CopyStatus;
use App\Exception\TransferException;
use App\Repository\TransferRepository;
use Doctrine\ORM\EntityManagerInterface;

class TransferService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TransferRepository $transferRepository,
        private readonly ReservationService $reservationService,
    ) {
    }

    public function request(Copy $copy, Library $toLibrary, User $actor): Transfer
    {
        return $this->entityManager->wrapInTransaction(function () use ($copy, $toLibrary, $actor): Transfer {
            $fromLibrary = $copy->getLibrary();

            if (null === $fromLibrary) {
                throw new TransferException('L’exemplaire n’a pas de bibliothèque d’origine.');
            }

            if ($fromLibrary === $toLibrary) {
                throw new TransferException('L’exemplaire se trouve déjà dans cette bibliothèque.');
            }

            if (!$toLibrary->isActive()) {
                throw new TransferException('La bibliothèque de destination est inactive.');
            }

            if (CopyStatus::AVAILABLE !== $copy->getStatus()) {
                throw new TransferException('Seul un exemplaire disponible peut être transféré.');
            }

            if (null !== $this->transferRepository->findActiveForCopy($copy)) {
                throw new TransferException('Un transfert est déjà en cours pour cet exemplaire.');
            }

            $transfer = (new Transfer())
                ->setCopy($copy)
                ->setFromLibrary($fromLibrary)
                ->setToLibrary($toLibrary)
                ->setRequestedBy($actor);

            $this->entityManager->persist($transfer);
            $this->entityManager->flush();

            return $transfer;
        });
    }

    public function approve(Transfer $transfer): void
    {
        $this->entityManager->wrapInTransaction(function () use ($transfer): void {
            $transfer->approve();
            $this->entityManager->flush();
        });
    }

    public function ship(Transfer $transfer): void
    {
        $this->entityManager->wrapInTransaction(function () use ($transfer): void {
            $copy = $transfer->getCopy();
            if (null === $copy) {
                throw new TransferException('Le transfert ne référence aucun exemplaire.');
            }

            $transfer->ship();
            $copy->markInTransit();
            $this->entityManager->flush();
        });
    }

    public function receive(Transfer $transfer): void
    {
        $this->entityManager->wrapInTransaction(function () use ($transfer): void {
            $copy = $transfer->getCopy();
            $toLibrary = $transfer->getToLibrary();

            if (null === $copy || null === $toLibrary) {
                throw new TransferException('Le transfert est incomplet.');
            }

            $transfer->receive();
            $copy->setLibrary($toLibrary);
            $copy->completeTransfer();
            $this->entityManager->flush();

            $edition = $copy->getEdition();
            if (null !== $edition) {
                $this->reservationService->offerNext($edition, $toLibrary);
            }
        });
    }

    public function cancel(Transfer $transfer): void
    {
        $this->entityManager->wrapInTransaction(function () use ($transfer): void {
            $transfer->cancel();
            $this->entityManager->flush();
        });
    }
}
