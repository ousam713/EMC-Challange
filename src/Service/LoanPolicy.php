<?php

namespace App\Service;

use App\Entity\Loan;

class LoanPolicy
{
    public function dueAt(\DateTimeImmutable $borrowedAt, LoanRules $rules): \DateTimeImmutable
    {
        return $borrowedAt->modify(sprintf('+%d days', $rules->loanDays));
    }

    public function renewalDueAt(Loan $loan, LoanRules $rules): \DateTimeImmutable
    {
        return $loan->getDueAt()->modify(sprintf('+%d days', $rules->renewalDays));
    }

    public function daysLate(Loan $loan, \DateTimeImmutable $now): int
    {
        if ($now <= $loan->getDueAt()) {
            return 0;
        }

        $seconds = $now->getTimestamp() - $loan->getDueAt()->getTimestamp();

        return (int) ceil($seconds / 86400);
    }

    public function latePenaltyCents(int $daysLate, LoanRules $rules): int
    {
        return max(0, $daysLate) * $rules->penaltyPerLateDayCents;
    }
}
