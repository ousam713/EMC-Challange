<?php

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class Setting
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    #[Assert\Positive]
    private int $loanDurationMaxDays = 8;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $maxConcurrentLoans = 1;

    #[ORM\Column]
    #[Assert\Positive]
    private int $reservationHoldDays = 5;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $penaltyPerLateDayCents = 0;

    #[ORM\Column(length: 3)]
    private string $currency = 'EUR';

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLoanDurationMaxDays(): int
    {
        return $this->loanDurationMaxDays;
    }

    public function setLoanDurationMaxDays(int $loanDurationMaxDays): static
    {
        $this->loanDurationMaxDays = $loanDurationMaxDays;

        return $this;
    }

    public function getMaxConcurrentLoans(): int
    {
        return $this->maxConcurrentLoans;
    }

    public function setMaxConcurrentLoans(int $maxConcurrentLoans): static
    {
        $this->maxConcurrentLoans = $maxConcurrentLoans;

        return $this;
    }

    public function getReservationHoldDays(): int
    {
        return $this->reservationHoldDays;
    }

    public function setReservationHoldDays(int $reservationHoldDays): static
    {
        $this->reservationHoldDays = $reservationHoldDays;

        return $this;
    }

    public function getPenaltyPerLateDayCents(): int
    {
        return $this->penaltyPerLateDayCents;
    }

    public function setPenaltyPerLateDayCents(int $penaltyPerLateDayCents): static
    {
        $this->penaltyPerLateDayCents = $penaltyPerLateDayCents;

        return $this;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): static
    {
        $this->currency = $currency;

        return $this;
    }
}
