<?php

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Enum\ReservationStatus;
use App\Exception\InvalidStateTransitionException;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(name: 'idx_reservation_queue', columns: ['edition_id', 'library_id', 'status', 'queue_position'])]
class Reservation
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?User $client = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?Edition $edition = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?Library $library = null;

    #[ORM\Column(length: 20, enumType: ReservationStatus::class)]
    private ReservationStatus $status = ReservationStatus::WAITING;

    #[ORM\Column]
    private int $queuePosition = 1;

    #[ORM\Column]
    private \DateTimeImmutable $reservedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $readyAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $readyUntil = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Copy $heldCopy = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Loan $fulfilledLoan = null;

    public function __construct()
    {
        $this->reservedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getClient(): ?User
    {
        return $this->client;
    }

    public function setClient(?User $client): static
    {
        $this->client = $client;

        return $this;
    }

    public function getEdition(): ?Edition
    {
        return $this->edition;
    }

    public function setEdition(?Edition $edition): static
    {
        $this->edition = $edition;

        return $this;
    }

    public function getLibrary(): ?Library
    {
        return $this->library;
    }

    public function setLibrary(?Library $library): static
    {
        $this->library = $library;

        return $this;
    }

    public function getStatus(): ReservationStatus
    {
        return $this->status;
    }

    public function getQueuePosition(): int
    {
        return $this->queuePosition;
    }

    public function setQueuePosition(int $queuePosition): static
    {
        $this->queuePosition = $queuePosition;

        return $this;
    }

    public function getReservedAt(): \DateTimeImmutable
    {
        return $this->reservedAt;
    }

    public function setReservedAt(\DateTimeImmutable $reservedAt): static
    {
        $this->reservedAt = $reservedAt;

        return $this;
    }

    public function getReadyAt(): ?\DateTimeImmutable
    {
        return $this->readyAt;
    }

    public function getReadyUntil(): ?\DateTimeImmutable
    {
        return $this->readyUntil;
    }

    public function getHeldCopy(): ?Copy
    {
        return $this->heldCopy;
    }

    public function getFulfilledLoan(): ?Loan
    {
        return $this->fulfilledLoan;
    }

    public function markReady(\DateTimeImmutable $readyUntil, ?Copy $heldCopy = null): void
    {
        if (ReservationStatus::WAITING !== $this->status) {
            throw new InvalidStateTransitionException('Seule une réservation en attente peut être marquée prête.');
        }

        $this->status = ReservationStatus::READY;
        $this->readyAt = new \DateTimeImmutable();
        $this->readyUntil = $readyUntil;
        if (null !== $heldCopy) {
            $this->heldCopy = $heldCopy;
        }
    }

    public function fulfill(Loan $loan): void
    {
        if (ReservationStatus::READY !== $this->status) {
            throw new InvalidStateTransitionException('Seule une réservation prête peut être honorée.');
        }

        $this->status = ReservationStatus::FULFILLED;
        $this->fulfilledLoan = $loan;
        if (null !== $loan->getCopy()) {
            $this->heldCopy = $loan->getCopy();
        }
    }

    public function releaseCopy(): ?Copy
    {
        $copy = $this->heldCopy;
        $this->heldCopy = null;

        return $copy;
    }

    public function cancel(): void
    {
        if (!\in_array($this->status, [ReservationStatus::WAITING, ReservationStatus::READY], true)) {
            throw new InvalidStateTransitionException('Cette réservation ne peut plus être annulée.');
        }

        $this->status = ReservationStatus::CANCELLED;
    }

    public function expire(): void
    {
        if (ReservationStatus::READY !== $this->status) {
            throw new InvalidStateTransitionException('Seule une réservation prête peut expirer.');
        }

        $this->status = ReservationStatus::EXPIRED;
    }

    public function __toString(): string
    {
        return sprintf('Réservation #%d', $this->id ?? 0);
    }
}
