<?php

namespace App\Tests\Controller;

use App\Entity\Library;
use App\Entity\Loan;
use App\Entity\LoanRequest;
use App\Entity\User;
use App\Enum\CopyStatus;
use App\Enum\LoanStatus;
use App\Enum\RequestStatus;
use App\Tests\Support\WebDatabaseTestCase;

class ClientBorrowingFlowTest extends WebDatabaseTestCase
{
    private Library $library;
    private User $clientUser;
    private User $librarian;
    private int $editionId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSetting();
        $this->library = $this->createLibrary('CENTRE');
        $this->clientUser = $this->createSubscribedClient(maxLoans: 2);
        $this->librarian = $this->createLibrarian();
        ['edition' => $edition] = $this->createEditionWithCopy($this->library);
        $this->editionId = $edition->getId();
    }

    public function testClientBorrowsAndReturnsBookThroughHttpFlow(): void
    {
        $this->client->loginUser($this->clientUser);

        $crawler = $this->client->request('GET', '/client/books/'.$this->editionId);
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Confirmer la demande')->form();
        $form['library_id']->select((string) $this->library->getId());
        $this->client->submit($form);
        self::assertResponseRedirects('/client/requests');

        $request = $this->latestRequest();
        self::assertSame(RequestStatus::PENDING, $request->getStatus());
        self::assertSame($this->clientUser->getId(), $request->getClient()?->getId());

        $this->client->loginUser($this->librarian);
        $crawler = $this->client->request('GET', '/librarian/requests/'.$request->getId());
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Valider')->form(['status' => 'approved']);
        $this->client->submit($form);
        self::assertResponseRedirects('/librarian/requests/'.$request->getId());

        $request = $this->reloadRequest($request->getId());
        self::assertSame(RequestStatus::APPROVED, $request->getStatus());
        self::assertNotNull($request->getAssignedCopy());
        self::assertSame(CopyStatus::RESERVED_HOLD, $request->getAssignedCopy()->getStatus());

        $crawler = $this->client->request('GET', '/librarian/requests/'.$request->getId());
        $form = $crawler->selectButton('Enregistrer le prêt')->form();
        $this->client->submit($form);
        self::assertResponseRedirects('/librarian/requests/'.$request->getId());

        $loan = $this->latestLoan();
        self::assertSame(LoanStatus::ACTIVE, $loan->getStatus());
        self::assertSame(CopyStatus::BORROWED, $loan->getCopy()?->getStatus());
        self::assertSame(RequestStatus::BORROWED, $this->reloadRequest($request->getId())->getStatus());

        $crawler = $this->client->request('GET', '/librarian/loans');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Retour')->form();
        $form['return_library_id']->select((string) $this->library->getId());
        $this->client->submit($form);
        self::assertResponseRedirects('/librarian/loans');

        $loan = $this->reloadLoan($loan->getId());
        self::assertSame(LoanStatus::RETURNED, $loan->getStatus());
        self::assertSame(CopyStatus::AVAILABLE, $loan->getCopy()?->getStatus());
        self::assertSame(RequestStatus::RETURNED, $this->reloadRequest($request->getId())->getStatus());
    }

    private function latestRequest(): LoanRequest
    {
        $this->entityManager->clear();
        $request = $this->entityManager->getRepository(LoanRequest::class)->findOneBy([], ['id' => 'DESC']);
        self::assertInstanceOf(LoanRequest::class, $request);

        return $request;
    }

    private function reloadRequest(int $id): LoanRequest
    {
        $this->entityManager->clear();
        $request = $this->entityManager->getRepository(LoanRequest::class)->find($id);
        self::assertInstanceOf(LoanRequest::class, $request);

        return $request;
    }

    private function latestLoan(): Loan
    {
        $this->entityManager->clear();
        $loan = $this->entityManager->getRepository(Loan::class)->findOneBy([], ['id' => 'DESC']);
        self::assertInstanceOf(Loan::class, $loan);

        return $loan;
    }

    private function reloadLoan(int $id): Loan
    {
        $this->entityManager->clear();
        $loan = $this->entityManager->getRepository(Loan::class)->find($id);
        self::assertInstanceOf(Loan::class, $loan);

        return $loan;
    }
}
