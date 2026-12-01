<?php

namespace App\Tests\Command;

use App\Entity\Library;
use App\Entity\Loan;
use App\Entity\User;
use App\Enum\CopyStatus;
use App\Enum\LoanStatus;
use App\Enum\PenaltyType;
use App\Enum\RequestStatus;
use App\Enum\ReservationStatus;
use App\Repository\PenaltyRepository;
use App\Service\LoanRequestService;
use App\Service\LoanService;
use App\Service\ReservationService;
use App\Tests\Support\CreatesDomainData;
use App\Tests\Support\DatabaseTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

class ExpirationCommandsTest extends DatabaseTestCase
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

    public function testMarkOverdueIsDryRunnableAndIdempotent(): void
    {
        $client = $this->createSubscribedClient();
        ['edition' => $edition] = $this->createEditionWithCopy($this->library);
        $loan = $this->openLoan($client, $edition);
        $loan->setDueAt((new \DateTimeImmutable())->modify('-36 hours'));
        $this->flush();

        $dryRun = $this->command('app:loans:mark-overdue');
        $dryRun->execute(['--dry-run' => true]);

        self::assertSame(LoanStatus::ACTIVE, $loan->getStatus());
        self::assertCount(0, $this->penaltyRepository()->findBy(['loan' => $loan, 'type' => PenaltyType::LATE]));

        $this->command('app:loans:mark-overdue')->execute([]);
        self::assertSame(LoanStatus::OVERDUE, $loan->getStatus());

        $this->command('app:loans:mark-overdue')->execute([]);
        $penalties = $this->penaltyRepository()->findBy(['loan' => $loan, 'type' => PenaltyType::LATE]);
        self::assertCount(1, $penalties);
        self::assertSame(40, $penalties[0]->getAmountCents());
    }

    public function testExpireApprovedRequestReleasesCopy(): void
    {
        $client = $this->createSubscribedClient();
        ['edition' => $edition, 'copy' => $copy] = $this->createEditionWithCopy($this->library);
        $request = $this->loanRequests()->request($client, $edition, $this->library);
        $this->loanRequests()->approve($request, $this->librarian);

        self::assertSame(RequestStatus::APPROVED, $request->getStatus());
        self::assertSame(CopyStatus::RESERVED_HOLD, $copy->getStatus());

        $request->setPickupExpiresAt((new \DateTimeImmutable())->modify('-1 day'));
        $this->flush();

        $this->command('app:requests:expire-approvals')->execute([]);

        self::assertSame(RequestStatus::CANCELED, $request->getStatus());
        self::assertSame(CopyStatus::AVAILABLE, $copy->getStatus());
        self::assertNull($request->getAssignedCopy());
    }

    public function testExpireReadyReservationOffersCopyToNextWaiter(): void
    {
        $firstClient = $this->createSubscribedClient();
        $secondClient = $this->createSubscribedClient();
        ['edition' => $edition, 'copy' => $copy] = $this->createEditionWithCopy($this->library);

        $first = $this->reservations()->reserve($firstClient, $edition, $this->library);
        $second = $this->reservations()->reserve($secondClient, $edition, $this->library);
        $copy->markReservedHold();
        $first->markReady((new \DateTimeImmutable())->modify('-1 day'), $copy);
        $this->flush();

        $this->command('app:reservations:expire')->execute([]);

        self::assertSame(ReservationStatus::EXPIRED, $first->getStatus());
        self::assertSame(ReservationStatus::READY, $second->getStatus());
        self::assertSame($copy, $second->getHeldCopy());
        self::assertSame(CopyStatus::RESERVED_HOLD, $copy->getStatus());
    }

    private function openLoan(User $client, \App\Entity\Edition $edition): Loan
    {
        $request = $this->loanRequests()->request($client, $edition, $this->library);
        $this->loanRequests()->approve($request, $this->librarian);

        return $this->loans()->checkout($request, $this->librarian);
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

    private function penaltyRepository(): PenaltyRepository
    {
        return $this->service(PenaltyRepository::class);
    }

    private function command(string $name): CommandTester
    {
        $application = new Application(self::$kernel);
        $application->setAutoExit(false);

        return new CommandTester($application->find($name));
    }
}
