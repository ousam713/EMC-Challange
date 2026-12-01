<?php

namespace App\Tests\Feature;

use App\Entity\Library;
use App\Entity\User;
use App\Enum\CopyStatus;
use App\Enum\RequestStatus;
use App\Enum\TransferStatus;
use App\Exception\InvalidStateTransitionException;
use App\Exception\NoCopyAvailableException;
use App\Repository\TransferRepository;
use App\Service\LoanRequestService;
use App\Service\TransferService;
use App\Tests\Support\CreatesDomainData;
use App\Tests\Support\DatabaseTestCase;

class TransferJourneyTest extends DatabaseTestCase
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

    public function testRequestCreatesTransferWhenCopyIsOnlyAvailableElsewhere(): void
    {
        $client = $this->createSubscribedClient();
        ['edition' => $edition, 'copy' => $copy] = $this->createEditionWithCopy($this->otherLibrary);

        $request = $this->loanRequests()->request($client, $edition, $this->library);
        $transfer = $this->transferRepository()->findActiveForCopy($copy);

        self::assertNotNull($transfer);
        self::assertSame(TransferStatus::REQUESTED, $transfer->getStatus());
        self::assertSame($this->otherLibrary, $transfer->getFromLibrary());
        self::assertSame($this->library, $transfer->getToLibrary());
        self::assertSame(CopyStatus::AVAILABLE, $copy->getStatus());

        $this->expectException(NoCopyAvailableException::class);
        $this->loanRequests()->approve($request, $this->librarian);
    }

    public function testRequestCanBeApprovedAfterTransferIsReceived(): void
    {
        $client = $this->createSubscribedClient();
        ['edition' => $edition, 'copy' => $copy] = $this->createEditionWithCopy($this->otherLibrary);

        $request = $this->loanRequests()->request($client, $edition, $this->library);
        $transfer = $this->transferRepository()->findActiveForCopy($copy);
        self::assertNotNull($transfer);

        $this->transfers()->approve($transfer);
        $this->transfers()->ship($transfer);
        self::assertSame(CopyStatus::IN_TRANSIT, $copy->getStatus());

        $this->transfers()->receive($transfer);
        self::assertSame($this->library, $copy->getLibrary());
        self::assertSame(CopyStatus::AVAILABLE, $copy->getStatus());

        $this->loanRequests()->approve($request, $this->librarian);

        self::assertSame(RequestStatus::APPROVED, $request->getStatus());
        self::assertSame($copy, $request->getAssignedCopy());
        self::assertSame(CopyStatus::RESERVED_HOLD, $copy->getStatus());
    }

    public function testTransferCannotBeCancelledOnceShipped(): void
    {
        ['copy' => $copy] = $this->createEditionWithCopy($this->library);
        $transfer = $this->transfers()->request($copy, $this->otherLibrary, $this->librarian);
        $this->transfers()->approve($transfer);
        $this->transfers()->ship($transfer);

        $this->expectException(InvalidStateTransitionException::class);
        $this->transfers()->cancel($transfer);
    }

    private function loanRequests(): LoanRequestService
    {
        return $this->service(LoanRequestService::class);
    }

    private function transfers(): TransferService
    {
        return $this->service(TransferService::class);
    }

    private function transferRepository(): TransferRepository
    {
        return $this->service(TransferRepository::class);
    }
}
