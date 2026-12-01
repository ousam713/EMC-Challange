<?php

namespace App\Tests\Feature;

use App\Entity\Library;
use App\Entity\User;
use App\Enum\CopyStatus;
use App\Enum\LoanStatus;
use App\Enum\PenaltyStatus;
use App\Enum\PenaltyType;
use App\Enum\RequestStatus;
use App\Repository\PenaltyRepository;
use App\Service\LoanRequestService;
use App\Service\LoanService;
use App\Tests\Support\CreatesDomainData;
use App\Tests\Support\DatabaseTestCase;

class AdherentJourneyTest extends DatabaseTestCase
{
    use CreatesDomainData;

    private Library $library;
    private User $librarian;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSetting();
        $this->library = $this->createLibrary('CENTRE');
        $this->librarian = $this->createLibrarian();
    }

    public function testClientCanRequestBorrowAndReturnBook(): void
    {
        $client = $this->createSubscribedClient(maxLoans: 2);
        ['edition' => $edition, 'copy' => $copy] = $this->createEditionWithCopy($this->library);

        $request = $this->loanRequests()->request($client, $edition, $this->library);
        self::assertSame(RequestStatus::PENDING, $request->getStatus());

        $this->loanRequests()->approve($request, $this->librarian);
        self::assertSame(RequestStatus::APPROVED, $request->getStatus());
        self::assertSame($copy, $request->getAssignedCopy());
        self::assertSame(CopyStatus::RESERVED_HOLD, $copy->getStatus());

        $loan = $this->loans()->checkout($request, $this->librarian);
        self::assertSame(RequestStatus::BORROWED, $request->getStatus());
        self::assertSame(CopyStatus::BORROWED, $copy->getStatus());
        self::assertSame(LoanStatus::ACTIVE, $loan->getStatus());
        self::assertSame(14 * 86400, $loan->getDueAt()->getTimestamp() - $loan->getBorrowedAt()->getTimestamp());

        $this->loans()->returnLoan($loan, $this->librarian, $this->library);

        self::assertSame(LoanStatus::RETURNED, $loan->getStatus());
        self::assertSame(RequestStatus::RETURNED, $request->getStatus());
        self::assertSame(CopyStatus::AVAILABLE, $copy->getStatus());
        self::assertCount(0, $this->penaltyRepository()->findBy(['loan' => $loan]));
    }

    public function testLateReturnCreatesSinglePenaltyForTheClient(): void
    {
        $client = $this->createSubscribedClient();
        ['edition' => $edition] = $this->createEditionWithCopy($this->library);

        $request = $this->loanRequests()->request($client, $edition, $this->library);
        $this->loanRequests()->approve($request, $this->librarian);
        $loan = $this->loans()->checkout($request, $this->librarian);

        $loan->setDueAt((new \DateTimeImmutable())->modify('-2 days'));
        $this->flush();

        $this->loans()->returnLoan($loan, $this->librarian);

        $penalties = $this->penaltyRepository()->findBy([
            'loan' => $loan,
            'client' => $client,
            'type' => PenaltyType::LATE,
        ]);

        self::assertCount(1, $penalties);
        self::assertSame(40, $penalties[0]->getAmountCents());
        self::assertSame(PenaltyStatus::PENDING, $penalties[0]->getStatus());
    }

    private function loanRequests(): LoanRequestService
    {
        return $this->service(LoanRequestService::class);
    }

    private function loans(): LoanService
    {
        return $this->service(LoanService::class);
    }

    private function penaltyRepository(): PenaltyRepository
    {
        return $this->service(PenaltyRepository::class);
    }
}
