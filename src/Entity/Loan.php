<?php

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Enum\LoanStatus;
use App\Exception\InvalidStateTransitionException;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(indexes: [
    new ORM\Index(name: 'idx_loan_client_status', columns: ['client_id', 'status']),
    new ORM\Index(name: 'idx_loan_copy_status', columns: ['copy_id', 'status']),
    new ORM\Index(name: 'idx_loan_due_at', columns: ['due_at']),
])]
class Loan
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?LoanRequest $loanRequest = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?Copy $copy = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?User $client = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?Library $pickupLibrary = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Library $returnLibrary = null;

    #[ORM\Column]
    private \DateTimeImmutable $borrowedAt;

    #[ORM\Column]
    private \DateTimeImmutable $dueAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $returnedAt = null;

    #[ORM\Column(length: 20, enumType: LoanStatus::class)]
    private LoanStatus $status = LoanStatus::ACTIVE;

    #[ORM\Column]
    private int $renewalCount = 0;

    public function __construct()
    {
        $this->borrowedAt = new \DateTimeImmutable();
        $this->dueAt = $this->borrowedAt->modify('+28 days');
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLoanRequest(): ?LoanRequest
    {
        return $this->loanRequest;
    }

    public function setLoanRequest(?LoanRequest $loanRequest): static
    {
        $this->loanRequest = $loanRequest;

        return $this;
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

    public function getClient(): ?User
    {
        return $this->client;
    }

    public function setClient(?User $client): static
    {
        $this->client = $client;

        return $this;
    }

    public function getPickupLibrary(): ?Library
    {
        return $this->pickupLibrary;
    }

    public function setPickupLibrary(?Library $pickupLibrary): static
    {
        $this->pickupLibrary = $pickupLibrary;

        return $this;
    }

    public function getReturnLibrary(): ?Library
    {
        return $this->returnLibrary;
    }

    public function setReturnLibrary(?Library $returnLibrary): static
    {
        $this->returnLibrary = $returnLibrary;

        return $this;
    }

    public function getBorrowedAt(): \DateTimeImmutable
    {
        return $this->borrowedAt;
    }

    public function setBorrowedAt(\DateTimeImmutable $borrowedAt): static
    {
        $this->borrowedAt = $borrowedAt;

        return $this;
    }

    public function getDueAt(): \DateTimeImmutable
    {
        return $this->dueAt;
    }

    public function setDueAt(\DateTimeImmutable $dueAt): static
    {
        $this->dueAt = $dueAt;

        return $this;
    }

    public function getReturnedAt(): ?\DateTimeImmutable
    {
        return $this->returnedAt;
    }

    public function getStatus(): LoanStatus
    {
        return $this->status;
    }

    public function getRenewalCount(): int
    {
        return $this->renewalCount;
    }

    public function markOverdue(): void
    {
        if (LoanStatus::ACTIVE !== $this->status) {
            throw new InvalidStateTransitionException('Seul un prêt en cours peut devenir en retard.');
        }

        $this->status = LoanStatus::OVERDUE;
    }

    public function markReturned(?\DateTimeImmutable $returnedAt = null): void
    {
        if (!\in_array($this->status, [LoanStatus::ACTIVE, LoanStatus::OVERDUE], true)) {
            throw new InvalidStateTransitionException('Ce prêt est déjà rendu.');
        }

        $this->status = LoanStatus::RETURNED;
        $this->returnedAt = $returnedAt ?? new \DateTimeImmutable();
    }

    public function renew(\DateTimeImmutable $newDueAt): void
    {
        if (LoanStatus::ACTIVE !== $this->status) {
            throw new InvalidStateTransitionException('Seul un prêt en cours peut être prolongé.');
        }

        $this->dueAt = $newDueAt;
        ++$this->renewalCount;
    }

    public function isOverdue(): bool
    {
        return LoanStatus::ACTIVE === $this->status && $this->dueAt < new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        return sprintf('Prêt #%d', $this->id ?? 0);
    }
}
