<?php

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['name'], message: 'Ce nom de formule est déjà utilisé.')]
class SubscriptionPlan
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100, unique: true)]
    #[Assert\NotBlank]
    private string $name = '';

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $maxLoans = 1;

    #[ORM\Column]
    #[Assert\Positive]
    private int $loanDays = 8;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $maxReservations = 2;

    #[ORM\Column]
    #[Assert\Positive]
    private int $holdDays = 5;

    #[ORM\Column]
    private bool $renewalAllowed = true;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $maxRenewals = 1;

    #[ORM\Column]
    #[Assert\Positive]
    private int $renewalDays = 8;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $feeCents = 0;

    #[ORM\Column]
    private bool $isActive = true;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getMaxLoans(): int
    {
        return $this->maxLoans;
    }

    public function setMaxLoans(int $maxLoans): static
    {
        $this->maxLoans = $maxLoans;

        return $this;
    }

    public function getLoanDays(): int
    {
        return $this->loanDays;
    }

    public function setLoanDays(int $loanDays): static
    {
        $this->loanDays = $loanDays;

        return $this;
    }

    public function getMaxReservations(): int
    {
        return $this->maxReservations;
    }

    public function setMaxReservations(int $maxReservations): static
    {
        $this->maxReservations = $maxReservations;

        return $this;
    }

    public function getHoldDays(): int
    {
        return $this->holdDays;
    }

    public function setHoldDays(int $holdDays): static
    {
        $this->holdDays = $holdDays;

        return $this;
    }

    public function isRenewalAllowed(): bool
    {
        return $this->renewalAllowed;
    }

    public function setRenewalAllowed(bool $renewalAllowed): static
    {
        $this->renewalAllowed = $renewalAllowed;

        return $this;
    }

    public function getMaxRenewals(): int
    {
        return $this->maxRenewals;
    }

    public function setMaxRenewals(int $maxRenewals): static
    {
        $this->maxRenewals = $maxRenewals;

        return $this;
    }

    public function getRenewalDays(): int
    {
        return $this->renewalDays;
    }

    public function setRenewalDays(int $renewalDays): static
    {
        $this->renewalDays = $renewalDays;

        return $this;
    }

    public function getFeeCents(): int
    {
        return $this->feeCents;
    }

    public function setFeeCents(int $feeCents): static
    {
        $this->feeCents = $feeCents;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
