<?php

namespace App\Tests\Feature;

use App\Entity\Library;
use App\Entity\User;
use App\Enum\CopyStatus;
use App\Enum\LoanStatus;
use App\Enum\PenaltyStatus;
use App\Enum\PenaltyType;
use App\Repository\PenaltyRepository;
use App\Service\LoanRequestService;
use App\Service\LoanService;
use App\Tests\Support\CreatesDomainData;
use App\Tests\Support\DatabaseTestCase;

class PenaltyJourneyTest extends DatabaseTestCase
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

    public function testLostCopyClosesLoanAndCreatesLostPenalty(): void
    {
        $client = $this->createSubscribedClient();
        $loan = $this->openLoan($client);

        $this->service(LoanService::class)->markLost($loan, $this->librarian, 2500, 'Vol signalé');

        self::assertSame(LoanStatus::RETURNED, $loan->getStatus());
        self::assertSame(CopyStatus::LOST, $loan->getCopy()?->getStatus());

        $penalties = $this->penaltiesFor($loan, PenaltyType::LOST);
        self::assertCount(1, $penalties);
        self::assertSame(2500, $penalties[0]->getAmountCents());
        self::assertSame(PenaltyStatus::PENDING, $penalties[0]->getStatus());
        self::assertSame('Vol signalé', $penalties[0]->getReason());
    }

    public function testDamagedCopyClosesLoanAndCreatesDamagedPenalty(): void
    {
        $client = $this->createSubscribedClient();
        $loan = $this->openLoan($client);

        $this->service(LoanService::class)->markDamaged($loan, $this->librarian, 800, 'Couverture déchirée');

        self::assertSame(LoanStatus::RETURNED, $loan->getStatus());
        self::assertSame(CopyStatus::DAMAGED, $loan->getCopy()?->getStatus());

        $penalties = $this->penaltiesFor($loan, PenaltyType::DAMAGED);
        self::assertCount(1, $penalties);
        self::assertSame(800, $penalties[0]->getAmountCents());
        self::assertSame(PenaltyStatus::PENDING, $penalties[0]->getStatus());
    }

    private function openLoan(User $client): \App\Entity\Loan
    {
        ['edition' => $edition] = $this->createEditionWithCopy($this->library);
        $request = $this->service(LoanRequestService::class)->request($client, $edition, $this->library);
        $this->service(LoanRequestService::class)->approve($request, $this->librarian);

        return $this->service(LoanService::class)->checkout($request, $this->librarian);
    }

    /**
     * @return list<\App\Entity\Penalty>
     */
    private function penaltiesFor(\App\Entity\Loan $loan, PenaltyType $type): array
    {
        return $this->service(PenaltyRepository::class)->findBy(['loan' => $loan, 'type' => $type]);
    }
}
