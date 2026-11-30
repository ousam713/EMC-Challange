<?php

namespace App\Service;

final readonly class LoanRules
{
    public function __construct(
        public int $maxConcurrentLoans,
        public int $loanDays,
        public int $reservationHoldDays,
        public int $maxReservations,
        public bool $renewalAllowed,
        public int $maxRenewals,
        public int $renewalDays,
        public int $penaltyPerLateDayCents,
        public string $currency,
    ) {
    }
}
