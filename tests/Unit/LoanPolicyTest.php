<?php

namespace App\Tests\Unit;

use App\Entity\Loan;
use App\Service\LoanPolicy;
use App\Service\LoanRules;
use PHPUnit\Framework\TestCase;

class LoanPolicyTest extends TestCase
{
    private LoanPolicy $policy;
    private LoanRules $rules;

    protected function setUp(): void
    {
        $this->policy = new LoanPolicy();
        $this->rules = new LoanRules(
            maxConcurrentLoans: 2,
            loanDays: 14,
            reservationHoldDays: 5,
            maxReservations: 3,
            renewalAllowed: true,
            maxRenewals: 1,
            renewalDays: 7,
            penaltyPerLateDayCents: 20,
            currency: 'EUR',
        );
    }

    public function testDueDateIsBorrowedAtPlusPlanDays(): void
    {
        $borrowedAt = new \DateTimeImmutable('2026-01-01 10:00:00');

        self::assertSame(
            '2026-01-15 10:00:00',
            $this->policy->dueAt($borrowedAt, $this->rules)->format('Y-m-d H:i:s'),
        );
    }

    public function testDaysLateIsCeiled(): void
    {
        $loan = new Loan();
        $loan->setDueAt(new \DateTimeImmutable('2026-01-10 10:00:00'));

        self::assertSame(0, $this->policy->daysLate($loan, new \DateTimeImmutable('2026-01-10 09:00:00')));
        self::assertSame(1, $this->policy->daysLate($loan, new \DateTimeImmutable('2026-01-10 11:00:00')));
        self::assertSame(3, $this->policy->daysLate($loan, new \DateTimeImmutable('2026-01-12 11:00:00')));
    }

    public function testPenaltyAmountUsesConfiguredRate(): void
    {
        self::assertSame(60, $this->policy->latePenaltyCents(3, $this->rules));
        self::assertSame(0, $this->policy->latePenaltyCents(0, $this->rules));
    }

    public function testRenewalDueDateUsesRenewalDays(): void
    {
        $loan = new Loan();
        $loan->setDueAt(new \DateTimeImmutable('2026-01-10 10:00:00'));

        self::assertSame(
            '2026-01-17 10:00:00',
            $this->policy->renewalDueAt($loan, $this->rules)->format('Y-m-d H:i:s'),
        );
    }
}
