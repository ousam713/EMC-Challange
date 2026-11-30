<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
class LoanRenewal
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?Loan $loan = null;

    #[ORM\Column]
    private \DateTimeImmutable $previousDueAt;

    #[ORM\Column]
    private \DateTimeImmutable $newDueAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $renewedBy = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->previousDueAt = new \DateTimeImmutable();
        $this->newDueAt = new \DateTimeImmutable();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getPreviousDueAt(): \DateTimeImmutable
    {
        return $this->previousDueAt;
    }

    public function setPreviousDueAt(\DateTimeImmutable $previousDueAt): static
    {
        $this->previousDueAt = $previousDueAt;

        return $this;
    }

    public function getNewDueAt(): \DateTimeImmutable
    {
        return $this->newDueAt;
    }

    public function setNewDueAt(\DateTimeImmutable $newDueAt): static
    {
        $this->newDueAt = $newDueAt;

        return $this;
    }

    public function getRenewedBy(): ?User
    {
        return $this->renewedBy;
    }

    public function setRenewedBy(?User $renewedBy): static
    {
        $this->renewedBy = $renewedBy;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
