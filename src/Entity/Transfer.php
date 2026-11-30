<?php

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Enum\TransferStatus;
use App\Exception\InvalidStateTransitionException;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class Transfer
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?Copy $copy = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?Library $fromLibrary = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?Library $toLibrary = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?User $requestedBy = null;

    #[ORM\Column(length: 20, enumType: TransferStatus::class)]
    private TransferStatus $status = TransferStatus::REQUESTED;

    #[ORM\Column]
    private \DateTimeImmutable $requestedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $shippedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $receivedAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    public function __construct()
    {
        $this->requestedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCopy(): ?Copy
    {
        return $this->copy;
    }

    public function setCopy(?Copy $copy): static
    {
        $this->copy = $copy;

        return $this;
    }

    public function getFromLibrary(): ?Library
    {
        return $this->fromLibrary;
    }

    public function setFromLibrary(?Library $fromLibrary): static
    {
        $this->fromLibrary = $fromLibrary;

        return $this;
    }

    public function getToLibrary(): ?Library
    {
        return $this->toLibrary;
    }

    public function setToLibrary(?Library $toLibrary): static
    {
        $this->toLibrary = $toLibrary;

        return $this;
    }

    public function getRequestedBy(): ?User
    {
        return $this->requestedBy;
    }

    public function setRequestedBy(?User $requestedBy): static
    {
        $this->requestedBy = $requestedBy;

        return $this;
    }

    public function getStatus(): TransferStatus
    {
        return $this->status;
    }

    public function getRequestedAt(): \DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function getShippedAt(): ?\DateTimeImmutable
    {
        return $this->shippedAt;
    }

    public function getReceivedAt(): ?\DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    public function approve(): void
    {
        if (TransferStatus::REQUESTED !== $this->status) {
            throw new InvalidStateTransitionException('Ce transfert ne peut plus être approuvé.');
        }

        $this->status = TransferStatus::APPROVED;
    }

    public function ship(): void
    {
        if (TransferStatus::APPROVED !== $this->status) {
            throw new InvalidStateTransitionException('Seul un transfert approuvé peut être expédié.');
        }

        $this->status = TransferStatus::IN_TRANSIT;
        $this->shippedAt = new \DateTimeImmutable();
    }

    public function receive(): void
    {
        if (TransferStatus::IN_TRANSIT !== $this->status) {
            throw new InvalidStateTransitionException('Seul un transfert en transit peut être reçu.');
        }

        $this->status = TransferStatus::RECEIVED;
        $this->receivedAt = new \DateTimeImmutable();
    }

    public function cancel(): void
    {
        if (!\in_array($this->status, [TransferStatus::REQUESTED, TransferStatus::APPROVED], true)) {
            throw new InvalidStateTransitionException('Ce transfert ne peut plus être annulé.');
        }

        $this->status = TransferStatus::CANCELLED;
    }

    public function __toString(): string
    {
        return sprintf('Transfert #%d', $this->id ?? 0);
    }
}
