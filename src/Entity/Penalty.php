<?php

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Enum\PenaltyStatus;
use App\Enum\PenaltyType;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(indexes: [
    new ORM\Index(name: 'idx_penalty_client_status', columns: ['client_id', 'status']),
])]
class Penalty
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
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Loan $loan = null;

    #[ORM\Column(length: 20, enumType: PenaltyType::class)]
    private PenaltyType $type = PenaltyType::LATE;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $amountCents = 0;

    #[ORM\Column(length: 20, enumType: PenaltyStatus::class)]
    private PenaltyStatus $status = PenaltyStatus::PENDING;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $reason = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $settledAt = null;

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

    public function getLoan(): ?Loan
    {
        return $this->loan;
    }

    public function setLoan(?Loan $loan): static
    {
        $this->loan = $loan;

        return $this;
    }

    public function getType(): PenaltyType
    {
        return $this->type;
    }

    public function setType(PenaltyType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getAmountCents(): int
    {
        return $this->amountCents;
    }

    public function setAmountCents(int $amountCents): static
    {
        $this->amountCents = $amountCents;

        return $this;
    }

    public function getStatus(): PenaltyStatus
    {
        return $this->status;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function setReason(?string $reason): static
    {
        $this->reason = $reason;

        return $this;
    }

    public function getSettledAt(): ?\DateTimeImmutable
    {
        return $this->settledAt;
    }

    public function markPaid(): void
    {
        $this->status = PenaltyStatus::PAID;
        $this->settledAt = new \DateTimeImmutable();
    }

    public function waive(): void
    {
        $this->status = PenaltyStatus::WAIVED;
        $this->settledAt = new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        return sprintf('Pénalité #%d', $this->id ?? 0);
    }
}
