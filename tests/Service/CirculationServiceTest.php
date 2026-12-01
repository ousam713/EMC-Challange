<?php

namespace App\Tests\Service;

use App\Entity\Library;
use App\Entity\Loan;
use App\Entity\LoanRequest;
use App\Entity\Penalty;
use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\CopyStatus;
use App\Enum\LoanStatus;
use App\Enum\PenaltyType;
use App\Enum\RequestStatus;
use App\Enum\ReservationStatus;
use App\Exception\AccountInactiveException;
use App\Exception\DuplicateRequestException;
use App\Exception\LoanLimitReachedException;
use App\Exception\NoCopyAvailableException;
use App\Exception\RenewalForbiddenException;
use App\Exception\SubscriptionExpiredException;
use App\Exception\UnpaidPenaltyException;
use App\Repository\PenaltyRepository;
use App\Service\LoanRequestService;
use App\Service\LoanService;
use App\Service\ReservationService;
use App\Service\StatisticsService;
use App\Service\TransferService;
use App\Tests\Support\CreatesDomainData;
use App\Tests\Support\DatabaseTestCase;

class CirculationServiceTest extends DatabaseTestCase
{
    use CreatesDomainData;

    private Library $library;
    private Library $otherLibrary;
    private User $librarian;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSetting();
        $this->library = $this->createLibrary('CENTRE');
        $this->otherLibrary = $this->createLibrary('QUARTIER');
        $this->librarian = $this->createLibrarian();
    }

    public function testRequestAndApprovalAssignsHeldCopy(): void
    {
        $client = $this->subscribedClient();
        ['edition' => $edition, 'copy' => $copy] = $this->createEditionWithCopy($this->library);

        $request = $this->loanRequests()->request($client, $edition, $this->library);
        self::assertSame(RequestStatus::PENDING, $request->getStatus());

        $this->loanRequests()->approve($request, $this->librarian);

        self::assertSame(RequestStatus::APPROVED, $request->getStatus());
        self::assertSame($copy, $request->getAssignedCopy());
        self::assertSame(CopyStatus::RESERVED_HOLD, $copy->getStatus());
        self::assertNotNull($request->getPickupExpiresAt());
    }

    public function testApprovalFailsWhenCopyDisappeared(): void
    {
        $client = $this->subscribedClient();
        ['edition' => $edition, 'copy' => $copy] = $this->createEditionWithCopy($this->library);
        $request = $this->loanRequests()->request($client, $edition, $this->library);

        $copy->markLoaned();
        $this->flush();

        $this->expectException(NoCopyAvailableException::class);
        $this->loanRequests()->approve($request, $this->librarian);
    }

    public function testInactiveClientCannotRequest(): void
    {
        $client = $this->subscribedClient(active: false);
        ['edition' => $edition] = $this->createEditionWithCopy($this->library);

        $this->expectException(AccountInactiveException::class);
        $this->loanRequests()->request($client, $edition, $this->library);
    }

    public function testClientWithoutSubscriptionCannotRequest(): void
    {
        $client = $this->createDomainClient();
        ['edition' => $edition] = $this->createEditionWithCopy($this->library);

        $this->expectException(SubscriptionExpiredException::class);
        $this->loanRequests()->request($client, $edition, $this->library);
    }

    public function testLoanLimitIsEnforced(): void
    {
        $client = $this->subscribedClient(maxLoans: 1);
        ['edition' => $edition, 'copy' => $copy] = $this->createEditionWithCopy($this->library);

        $request = $this->loanRequests()->request($client, $edition, $this->library);
        $this->loanRequests()->approve($request, $this->librarian);
        $this->loans()->checkout($request, $this->librarian);

        ['edition' => $secondEdition] = $this->createEditionWithCopy($this->library);
        $this->expectException(LoanLimitReachedException::class);
        $this->loanRequests()->request($client, $secondEdition, $this->library);
    }

    public function testDuplicateRequestIsRefused(): void
    {
        $client = $this->subscribedClient();
        ['edition' => $edition] = $this->createEditionWithCopy($this->library);
        $this->loanRequests()->request($client, $edition, $this->library);

        $this->expectException(DuplicateRequestException::class);
        $this->loanRequests()->request($client, $edition, $this->library);
    }

    public function testReturnOffersCopyToFirstWaitingReservation(): void
    {
        $borrower = $this->subscribedClient();
        $waiter = $this->subscribedClient();
        ['edition' => $edition, 'copy' => $copy] = $this->createEditionWithCopy($this->library);

        $request = $this->loanRequests()->request($borrower, $edition, $this->library);
        $this->loanRequests()->approve($request, $this->librarian);
        $loan = $this->loans()->checkout($request, $this->librarian);

        $reservation = $this->reservations()->reserve($waiter, $edition, $this->library);
        self::assertSame(ReservationStatus::WAITING, $reservation->getStatus());

        $this->loans()->returnLoan($loan, $this->librarian);

        self::assertSame(ReservationStatus::READY, $reservation->getStatus());
        self::assertSame($copy, $reservation->getHeldCopy());
        self::assertSame(CopyStatus::RESERVED_HOLD, $copy->getStatus());
        self::assertNotNull($reservation->getReadyUntil());
    }

    public function testRenewalIsBlockedByWaitingReservation(): void
    {
        $borrower = $this->subscribedClient();
        $waiter = $this->subscribedClient();
        ['edition' => $edition] = $this->createEditionWithCopy($this->library);

        $request = $this->loanRequests()->request($borrower, $edition, $this->library);
        $this->loanRequests()->approve($request, $this->librarian);
        $loan = $this->loans()->checkout($request, $this->librarian);

        $this->reservations()->reserve($waiter, $edition, $this->library);

        $this->expectException(RenewalForbiddenException::class);
        $this->loans()->renew($loan, $borrower);
    }

    public function testRenewalExtendsDueDate(): void
    {
        $borrower = $this->subscribedClient();
        ['edition' => $edition] = $this->createEditionWithCopy($this->library);

        $request = $this->loanRequests()->request($borrower, $edition, $this->library);
        $this->loanRequests()->approve($request, $this->librarian);
        $loan = $this->loans()->checkout($request, $this->librarian);
        $previousDueAt = $loan->getDueAt();

        $this->loans()->renew($loan, $borrower);

        self::assertSame(1, $loan->getRenewalCount());
        self::assertGreaterThan($previousDueAt, $loan->getDueAt());
    }

    public function testOverduePenaltyIsIdempotent(): void
    {
        $borrower = $this->subscribedClient();
        ['edition' => $edition] = $this->createEditionWithCopy($this->library);

        $request = $this->loanRequests()->request($borrower, $edition, $this->library);
        $this->loanRequests()->approve($request, $this->librarian);
        $loan = $this->loans()->checkout($request, $this->librarian);

        $loan->setDueAt((new \DateTimeImmutable())->modify('-2 days'));
        $this->flush();

        $this->loans()->markOverdue($loan);
        $this->loans()->markOverdue($loan);

        self::assertSame(LoanStatus::OVERDUE, $loan->getStatus());
        $penalties = self::getContainer()->get(PenaltyRepository::class)->findBy(['loan' => $loan, 'type' => PenaltyType::LATE]);
        self::assertCount(1, $penalties);
        self::assertGreaterThan(0, $penalties[0]->getAmountCents());
    }

    public function testCancelApprovedRequestReleasesCopy(): void
    {
        $client = $this->subscribedClient();
        ['edition' => $edition, 'copy' => $copy] = $this->createEditionWithCopy($this->library);

        $request = $this->loanRequests()->request($client, $edition, $this->library);
        $this->loanRequests()->approve($request, $this->librarian);
        $this->loanRequests()->cancel($request, $this->librarian);

        self::assertSame(RequestStatus::CANCELED, $request->getStatus());
        self::assertSame(CopyStatus::AVAILABLE, $copy->getStatus());
    }

    public function testReservationQueueKeepsFifoPositions(): void
    {
        $firstClient = $this->subscribedClient();
        $secondClient = $this->subscribedClient();
        ['edition' => $edition] = $this->createEditionWithCopy($this->library);

        $first = $this->reservations()->reserve($firstClient, $edition, $this->library);
        $second = $this->reservations()->reserve($secondClient, $edition, $this->library);

        self::assertSame(1, $first->getQueuePosition());
        self::assertSame(2, $second->getQueuePosition());

        $this->reservations()->cancel($first, $firstClient);
        self::assertSame(1, $second->getQueuePosition());
    }

    public function testExpiredReadyReservationOffersCopyToNextWaiter(): void
    {
        $firstClient = $this->subscribedClient();
        $secondClient = $this->subscribedClient();
        ['edition' => $edition, 'copy' => $copy] = $this->createEditionWithCopy($this->library);

        $first = $this->reservations()->reserve($firstClient, $edition, $this->library);
        $second = $this->reservations()->reserve($secondClient, $edition, $this->library);

        $copy->markReservedHold();
        $first->markReady((new \DateTimeImmutable())->modify('-1 day'), $copy);
        $this->flush();

        $this->reservations()->expire($first);

        self::assertSame(ReservationStatus::EXPIRED, $first->getStatus());
        self::assertSame(ReservationStatus::READY, $second->getStatus());
        self::assertSame($copy, $second->getHeldCopy());
        self::assertSame(CopyStatus::RESERVED_HOLD, $copy->getStatus());
    }

    public function testTransferBlocksAvailabilityUntilReceived(): void
    {
        $actor = $this->librarian;
        ['edition' => $edition, 'copy' => $copy] = $this->createEditionWithCopy($this->library);

        $transfer = $this->transfers()->request($copy, $this->otherLibrary, $actor);
        self::assertSame(0, $this->service(\App\Service\CopyAvailabilityService::class)->availableAt($edition, $this->library));

        $this->transfers()->approve($transfer);
        $this->transfers()->ship($transfer);
        self::assertSame(CopyStatus::IN_TRANSIT, $copy->getStatus());

        $this->transfers()->receive($transfer);
        self::assertSame($this->otherLibrary, $copy->getLibrary());
        self::assertSame(CopyStatus::AVAILABLE, $copy->getStatus());
        self::assertSame(1, $this->service(\App\Service\CopyAvailabilityService::class)->availableAt($edition, $this->otherLibrary));
    }

    public function testStatisticsCountRotationAndMostBorrowed(): void
    {
        $client = $this->subscribedClient();
        ['edition' => $edition] = $this->createEditionWithCopy($this->library);

        $request = $this->loanRequests()->request($client, $edition, $this->library);
        $this->loanRequests()->approve($request, $this->librarian);
        $this->loans()->checkout($request, $this->librarian);

        $from = new \DateTimeImmutable('-1 day');
        $to = new \DateTimeImmutable('+1 day');
        $stats = $this->service(StatisticsService::class)->period($from, $to);

        self::assertSame(1, $stats['loans']);
        self::assertSame(1, $stats['active_clients']);
        self::assertCount(1, $this->service(StatisticsService::class)->mostBorrowed($from, $to));
    }


    public function testUnpaidPenaltyBlocksNewRequest(): void
    {
        $client = $this->subscribedClient();
        ['edition' => $edition] = $this->createEditionWithCopy($this->library);

        $penalty = (new Penalty())
            ->setClient($client)
            ->setType(PenaltyType::LATE)
            ->setAmountCents(500)
            ->setReason('Retard');
        $this->persist($penalty);
        $this->flush();

        $this->expectException(UnpaidPenaltyException::class);
        $this->loanRequests()->request($client, $edition, $this->library);
    }

    public function testReadyReservationCanBeConvertedToLoan(): void
    {
        $client = $this->subscribedClient();
        ['edition' => $edition, 'copy' => $copy] = $this->createEditionWithCopy($this->library);

        $reservation = $this->reservations()->reserve($client, $edition, $this->library);
        $copy->markReservedHold();
        $reservation->markReady((new \DateTimeImmutable())->modify('+5 days'), $copy);
        $this->flush();

        $loan = $this->loans()->checkoutReservation($reservation, $this->librarian);

        self::assertSame($copy, $loan->getCopy());
        self::assertSame(CopyStatus::BORROWED, $copy->getStatus());
        self::assertSame(ReservationStatus::FULFILLED, $reservation->getStatus());
    }

    private function subscribedClient(int $maxLoans = 2, bool $active = true): User
    {
        $client = $this->createDomainClient($active);
        $this->createSubscription($client, $this->createPlan(maxLoans: $maxLoans));

        return $client;
    }

    private function loanRequests(): LoanRequestService
    {
        return $this->service(LoanRequestService::class);
    }

    private function loans(): LoanService
    {
        return $this->service(LoanService::class);
    }

    private function reservations(): ReservationService
    {
        return $this->service(ReservationService::class);
    }

    private function transfers(): TransferService
    {
        return $this->service(TransferService::class);
    }
}
