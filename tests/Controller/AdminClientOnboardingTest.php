<?php

namespace App\Tests\Controller;

use App\Entity\Subscription;
use App\Entity\User;
use App\Enum\SubscriptionStatus;
use App\Enum\UserRole;
use App\Tests\Support\WebDatabaseTestCase;

class AdminClientOnboardingTest extends WebDatabaseTestCase
{
    public function testAdminCreatesClientAndSubscriptionThroughBackOffice(): void
    {
        if (!\extension_loaded('intl')) {
            self::markTestSkipped('EasyAdmin date fields require the PHP intl extension.');
        }

        $admin = $this->createDomainUser(UserRole::ADMIN);
        $plan = $this->createPlan();
        $this->client->loginUser($admin);

        $crawler = $this->client->request('GET', '/admin/user/new');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Créer')->form();
        $form['User[firstName]'] = 'Nouveau';
        $form['User[lastName]'] = 'Adhérent';
        $form['User[email]'] = 'nouveau@example.test';
        $form['User[role]']->select('2');
        $form['User[isActive]']->tick();
        $form['User[plainPassword]'] = 'password123';
        $this->client->submit($form);
        self::assertResponseRedirects();

        $user = $this->entityManager->getRepository(User::class)->findOneBy(['email' => 'nouveau@example.test']);
        self::assertInstanceOf(User::class, $user);
        self::assertSame(UserRole::CLIENT, $user->getRole());
        self::assertNull($this->entityManager->getRepository(Subscription::class)->findOneBy(['client' => $user]));

        $crawler = $this->client->request('GET', '/admin/subscription/new');
        self::assertResponseIsSuccessful();

        $select = $crawler->filter('#Subscription_client_autocomplete')->getNode(0);
        self::assertNotNull($select);
        $option = $select->ownerDocument->createElement('option');
        $option->setAttribute('value', (string) $user->getId());
        $option->nodeValue = $user->getFullName();
        $select->appendChild($option);

        $form = $crawler->selectButton('Créer')->form();
        $form['Subscription[client][autocomplete]']->select((string) $user->getId());
        $form['Subscription[plan]']->select((string) $plan->getId());
        $form['Subscription[startsAt]'] = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $form['Subscription[endsAt]'] = (new \DateTimeImmutable('+1 year'))->format('Y-m-d');
        $this->client->submit($form);
        self::assertResponseRedirects();

        $this->entityManager->clear();
        $subscription = $this->entityManager->getRepository(Subscription::class)->findOneBy(['client' => $user->getId()]);

        self::assertInstanceOf(Subscription::class, $subscription);
        self::assertSame($plan->getId(), $subscription->getPlan()?->getId());
        self::assertSame(SubscriptionStatus::ACTIVE, $subscription->getStatus());
    }
}
