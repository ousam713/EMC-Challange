<?php

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Enum\RequestStatus;
use App\Exception\InvalidStateTransitionException;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(name: 'idx_loan_request_client_status', columns: ['client_id', 'status'])]
#[ORM\Index(name: 'idx_loan_request_edition_status', columns: ['edition_id', 'status'])]
#[ORM\Index(name: 'idx_loan_request_requested_at', columns: ['requested_at'])]
class LoanRequest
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
    private ?Library $requestedLibrary = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Copy $assignedCopy = null;

    #[ORM\Column(length: 20, enumType: RequestStatus::class)]
    private RequestStatus $status = RequestStatus::PENDING;

    #[ORM\Column]
    private \DateTimeImmutable $requestedAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $processedBy = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $processedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $pickupExpiresAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    /**
     * @var Collection<int, LoanRequestStatusHistory>
     */
    #[ORM\OneToMany(
        mappedBy: 'loanRequest',
        targetEntity: LoanRequestStatusHistory::class,
        cascade: ['persist', 'remove'],
        orphanRemoval: true,
    )]
    #[ORM\OrderBy(['createdAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $statusHistory;

    public function __construct()
    {
        $this->requestedAt = new \DateTimeImmutable();
        $this->statusHistory = new ArrayCollection();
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

    public function getRequestedLibrary(): ?Library
    {
        return $this->requestedLibrary;
    }

    public function setRequestedLibrary(?Library $requestedLibrary): static
    {
        $this->requestedLibrary = $requestedLibrary;

        return $this;
    }

    public function getAssignedCopy(): ?Copy
    {
        return $this->assignedCopy;
    }

    public function assignCopy(Copy $copy): static
    {
        $this->assignedCopy = $copy;

        return $this;
    }

    public function clearAssignedCopy(): static
    {
        $this->assignedCopy = null;

        return $this;
    }

    public function getStatus(): RequestStatus
    {
        return $this->status;
    }

    public function getRequestedAt(): \DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function setRequestedAt(\DateTimeImmutable $requestedAt): static
    {
        $this->requestedAt = $requestedAt;

        return $this;
    }

    public function getProcessedBy(): ?User
    {
        return $this->processedBy;
    }

    public function getProcessedAt(): ?\DateTimeImmutable
    {
        return $this->processedAt;
    }

    public function setProcessedAt(?\DateTimeImmutable $processedAt): static
    {
        $this->processedAt = $processedAt;

        return $this;
    }

    public function getPickupExpiresAt(): ?\DateTimeImmutable
    {
        return $this->pickupExpiresAt;
    }

    public function setPickupExpiresAt(?\DateTimeImmutable $pickupExpiresAt): static
    {
        $this->pickupExpiresAt = $pickupExpiresAt;

        return $this;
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

    /**
     * @return Collection<int, LoanRequestStatusHistory>
     */
    public function getStatusHistory(): Collection
    {
        return $this->statusHistory;
    }

    public function addStatusHistory(LoanRequestStatusHistory $entry): static
    {
        if (!$this->statusHistory->contains($entry)) {
            $this->statusHistory->add($entry);
            $entry->setLoanRequest($this);
        }

        return $this;
    }

    public function approve(User $actor, ?\DateTimeImmutable $pickupExpiresAt = null, ?Copy $assignedCopy = null): void
    {
        $this->transitionTo(RequestStatus::APPROVED);
        $this->processedBy = $actor;
        $this->processedAt = new \DateTimeImmutable();
        $this->pickupExpiresAt = $pickupExpiresAt;
        if (null !== $assignedCopy) {
            $this->assignedCopy = $assignedCopy;
        }
    }

    public function reject(User $actor): void
    {
        $this->transitionTo(RequestStatus::REJECTED);
        $this->processedBy = $actor;
        $this->processedAt = new \DateTimeImmutable();
    }

    public function markBorrowed(): void
    {
        $this->transitionTo(RequestStatus::BORROWED);
    }

    public function markReturned(): void
    {
        $this->transitionTo(RequestStatus::RETURNED);
    }

    public function markOverdue(): void
    {
        $this->transitionTo(RequestStatus::OVERDUE);
    }

    public function cancel(): void
    {
        $this->transitionTo(RequestStatus::CANCELED);
    }

    private function transitionTo(RequestStatus $target): void
    {
        if ($this->status === $target) {
            return;
        }

        $allowed = match ($this->status) {
            RequestStatus::PENDING => [RequestStatus::APPROVED, RequestStatus::REJECTED, RequestStatus::CANCELED],
            RequestStatus::APPROVED => [RequestStatus::BORROWED, RequestStatus::CANCELED],
            RequestStatus::BORROWED => [RequestStatus::RETURNED, RequestStatus::OVERDUE],
            RequestStatus::OVERDUE => [RequestStatus::RETURNED],
            RequestStatus::RETURNED, RequestStatus::REJECTED, RequestStatus::CANCELED => [],
        };

        if (!\in_array($target, $allowed, true)) {
            throw new InvalidStateTransitionException(sprintf(
                'Transition de demande invalide : "%s" vers "%s".',
                $this->status->value,
                $target->value,
            ));
        }

        $this->status = $target;
    }

    public function __toString(): string
    {
        return sprintf('Demande #%d', $this->id ?? 0);
    }
}
