<?php

namespace App\Tests\Controller;

use App\Tests\Support\WebDatabaseTestCase;

class IsbnImportControllerTest extends WebDatabaseTestCase
{
    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/librarian/books/isbn');

        self::assertResponseRedirects('/login');
    }

    public function testClientCannotAccessImport(): void
    {
        $this->client->loginUser($this->createDomainClient());

        $this->client->request('GET', '/librarian/books/isbn');

        self::assertResponseStatusCodeSame(403);
    }

    public function testLibrarianSeesBothImportForms(): void
    {
        $this->client->loginUser($this->createLibrarian());

        $this->client->request('GET', '/librarian/books/isbn');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Open Library');

        $this->client->request('GET', '/librarian/books/import');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'lot d\'ISBN');
    }

    public function testPreviewRejectsMissingCsrfToken(): void
    {
        $this->client->loginUser($this->createLibrarian());

        $this->client->request('POST', '/librarian/books/isbn/preview', ['isbn' => '9782070409228']);

        self::assertResponseRedirects('/librarian/books/isbn');
    }

    public function testBatchRejectsMissingCsrfToken(): void
    {
        $this->client->loginUser($this->createLibrarian());

        $this->client->request('POST', '/librarian/books/import', ['isbns' => '9782070409228']);

        self::assertResponseRedirects('/librarian/books/import');
    }
}
