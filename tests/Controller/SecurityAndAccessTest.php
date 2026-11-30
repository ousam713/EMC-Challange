<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Enum\UserRole;
use App\Tests\Support\WebDatabaseTestCase;

class SecurityAndAccessTest extends WebDatabaseTestCase
{
    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/client/dashboard');

        self::assertResponseRedirects('/login');
    }

    public function testInactiveUserCannotLogIn(): void
    {
        $this->createUser('inactive@example.test', UserRole::CLIENT, false);

        $crawler = $this->client->request('GET', '/login');
        $form = $crawler->selectButton('Se connecter')->form([
            '_username' => 'inactive@example.test',
            '_password' => 'password',
        ]);
        $this->client->submit($form);

        $this->client->request('GET', '/client/dashboard');
        self::assertResponseRedirects('/login');
    }

    public function testClientCanAccessClientSpaceButNotLibrarianSpace(): void
    {
        $this->createUser('client@example.test', UserRole::CLIENT, true);
        $this->login('client@example.test');

        $this->client->request('GET', '/client/dashboard');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/librarian/dashboard');
        self::assertResponseStatusCodeSame(403);
    }

    public function testLibrarianCanProcessRequestsButNotAdminUsers(): void
    {
        $this->createUser('librarian@example.test', UserRole::LIBRARIAN, true);
        $this->login('librarian@example.test');

        $this->client->request('GET', '/librarian/dashboard');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/admin/user');
        self::assertResponseStatusCodeSame(403);
    }

    public function testLibrarianCanAccessLoanRequestBackOffice(): void
    {
        $this->createUser('librarian@example.test', UserRole::LIBRARIAN, true);
        $this->login('librarian@example.test');

        $this->client->request('GET', '/admin/loan-request');
        self::assertResponseIsSuccessful();
    }

    public function testAdminCanAccessLoanRequestBackOffice(): void
    {
        $this->createUser('admin@example.test', UserRole::ADMIN, true);
        $this->login('admin@example.test');

        $this->client->request('GET', '/admin/loan-request');
        self::assertResponseIsSuccessful();
    }

    private function createUser(string $email, UserRole $role, bool $active): User
    {
        $user = (new User())
            ->setFirstName('Test')
            ->setLastName('Utilisateur')
            ->setEmail($email)
            ->setPassword(password_hash('password', PASSWORD_BCRYPT))
            ->setRole($role)
            ->setIsActive($active);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function login(string $email): void
    {
        $crawler = $this->client->request('GET', '/login');
        $form = $crawler->selectButton('Se connecter')->form([
            '_username' => $email,
            '_password' => 'password',
        ]);
        $this->client->submit($form);
    }
}
