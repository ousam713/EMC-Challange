<?php

namespace App\Tests\Unit;

use App\Entity\Copy;
use App\Entity\Loan;
use App\Entity\LoanRequest;
use App\Entity\Reservation;
use App\Entity\Subscription;
use App\Entity\SubscriptionPlan;
use App\Entity\User;
use App\Enum\CopyStatus;
use App\Enum\LoanStatus;
use App\Enum\RequestStatus;
use App\Enum\ReservationStatus;
use App\Enum\SubscriptionStatus;
use App\Enum\UserRole;
use App\Exception\InvalidCopyTransitionException;
use App\Exception\InvalidStateTransitionException;
use PHPUnit\Framework\TestCase;

class EntityTransitionsTest extends TestCase
{
    public function testCopyTransitionsProtectTheirState(): void
    {
        $copy = new Copy();
        self::assertSame(CopyStatus::AVAILABLE, $copy->getStatus());

        $copy->markLoaned();
        self::assertSame(CopyStatus::BORROWED, $copy->getStatus());

        $copy->markReturned();
        self::assertSame(CopyStatus::AVAILABLE, $copy->getStatus());

        $copy->markReservedHold();
        $copy->markLoaned();
        self::assertSame(CopyStatus::BORROWED, $copy->getStatus());
    }

    public function testCopyCannotBeLoanedTwice(): void
    {
        $copy = new Copy();
        $copy->markLoaned();

        $this->expectException(InvalidCopyTransitionException::class);
        $copy->markLoaned();
    }

    public function testCopyReleaseHoldAndCompleteTransfer(): void
    {
        $copy = new Copy();
        $copy->markReservedHold();
        $copy->releaseHold();
        self::assertSame(CopyStatus::AVAILABLE, $copy->getStatus());

        $copy->markInTransit();
        $copy->completeTransfer();
        self::assertSame(CopyStatus::AVAILABLE, $copy->getStatus());
    }

    public function testLoanRequestTransitions(): void
    {
        $actor = (new User())->setRole(UserRole::LIBRARIAN);
        $request = new LoanRequest();
        self::assertSame(RequestStatus::PENDING, $request->getStatus());

        $request->approve($actor);
        self::assertSame(RequestStatus::APPROVED, $request->getStatus());

        $request->markBorrowed();
        self::assertSame(RequestStatus::BORROWED, $request->getStatus());

        $request->markOverdue();
        self::assertSame(RequestStatus::OVERDUE, $request->getStatus());

        $request->markReturned();
        self::assertSame(RequestStatus::RETURNED, $request->getStatus());

        $this->expectException(InvalidStateTransitionException::class);
        $request->cancel();
    }

    public function testApprovedRequestCanBeCancelled(): void
    {
        $actor = (new User())->setRole(UserRole::LIBRARIAN);
        $request = new LoanRequest();
        $request->approve($actor);
        $request->cancel();

        self::assertSame(RequestStatus::CANCELED, $request->getStatus());
    }

    public function testReservationLifecycle(): void
    {
        $reservation = new Reservation();
        self::assertSame(ReservationStatus::WAITING, $reservation->getStatus());

        $reservation->markReady(new \DateTimeImmutable('+5 days'));
        self::assertSame(ReservationStatus::READY, $reservation->getStatus());

        $loan = new Loan();
        $reservation->fulfill($loan);
        self::assertSame(ReservationStatus::FULFILLED, $reservation->getStatus());
    }

    public function testOnlyReadyReservationCanExpire(): void
    {
        $reservation = new Reservation();

        $this->expectException(InvalidStateTransitionException::class);
        $reservation->expire();
    }

    public function testLoanLifecycle(): void
    {
        $loan = new Loan();
        self::assertSame(LoanStatus::ACTIVE, $loan->getStatus());

        $loan->renew(new \DateTimeImmutable('+7 days'));
        self::assertSame(1, $loan->getRenewalCount());

        $loan->markReturned();
        self::assertSame(LoanStatus::RETURNED, $loan->getStatus());
    }

    public function testOverdueLoanCannotBeRenewed(): void
    {
        $loan = new Loan();
        $loan->markOverdue();

        $this->expectException(InvalidStateTransitionException::class);
        $loan->renew(new \DateTimeImmutable('+7 days'));
    }

    public function testSubscriptionLifecycle(): void
    {
        $plan = (new SubscriptionPlan())->setName('Standard');
        $subscription = (new Subscription())->setPlan($plan);

        self::assertSame(SubscriptionStatus::ACTIVE, $subscription->getStatus());
        self::assertTrue($subscription->isCurrent());

        $subscription->suspend();
        self::assertSame(SubscriptionStatus::SUSPENDED, $subscription->getStatus());

        $subscription->activate();
        self::assertSame(SubscriptionStatus::ACTIVE, $subscription->getStatus());
    }
}
