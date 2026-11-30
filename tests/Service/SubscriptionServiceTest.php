<?php

namespace App\Tests\Service;

use App\Entity\Subscription;
use App\Enum\SubscriptionStatus;
use App\Enum\UserRole;
use App\Service\SubscriptionService;
use App\Tests\Support\CreatesDomainData;
use App\Tests\Support\DatabaseTestCase;

class SubscriptionServiceTest extends DatabaseTestCase
{
    use CreatesDomainData;

    public function testNewClientReceivesDefaultActiveSubscription(): void
    {
        $plan = $this->createPlan();
        $client = $this->createClient();

        $subscription = $this->service(SubscriptionService::class)->provisionDefaultForClient($client);

        self::assertInstanceOf(Subscription::class, $subscription);
        self::assertSame($client, $subscription->getClient());
        self::assertSame($plan, $subscription->getPlan());
        self::assertSame(SubscriptionStatus::ACTIVE, $subscription->getStatus());
        self::assertNull($subscription->getEndsAt());
    }

    public function testClientWithExistingSubscriptionIsNotProvisionedAgain(): void
    {
        $client = $this->createClient();
        $this->createSubscription($client, status: SubscriptionStatus::EXPIRED);

        $subscription = $this->service(SubscriptionService::class)->provisionDefaultForClient($client);

        self::assertNull($subscription);
        self::assertCount(1, $this->entityManager->getRepository(Subscription::class)->findBy(['client' => $client]));
    }

    public function testStaffAccountIsNeverProvisioned(): void
    {
        $this->createPlan();
        $librarian = $this->createUser(UserRole::LIBRARIAN);

        self::assertNull($this->service(SubscriptionService::class)->provisionDefaultForClient($librarian));
    }
}
