<?php

namespace App\Service;

use App\Entity\Subscription;
use App\Entity\SubscriptionPlan;
use App\Entity\User;
use App\Enum\UserRole;
use App\Repository\SubscriptionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

class SubscriptionService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly ClockInterface $clock,
    ) {
    }

    public function provisionDefaultForClient(User $client): ?Subscription
    {
        if (UserRole::CLIENT !== $client->getRole()) {
            return null;
        }

        if (null !== $this->subscriptionRepository->findOneBy(['client' => $client])) {
            return null;
        }

        $now = $this->clock->now();

        $plan = $this->defaultPlan();
        if (null === $plan) {
            return null;
        }

        return $this->entityManager->wrapInTransaction(function () use ($client, $plan, $now): Subscription {
            $subscription = (new Subscription())
                ->setClient($client)
                ->setPlan($plan)
                ->setStartsAt($now);

            $this->entityManager->persist($subscription);
            $this->entityManager->flush();

            return $subscription;
        });
    }

    private function defaultPlan(): ?SubscriptionPlan
    {
        $plan = $this->entityManager->getRepository(SubscriptionPlan::class)
            ->findOneBy(['name' => 'Découverte', 'isActive' => true]);

        if (null !== $plan) {
            return $plan;
        }

        return $this->entityManager->getRepository(SubscriptionPlan::class)
            ->findOneBy(['isActive' => true], ['feeCents' => 'ASC', 'id' => 'ASC']);
    }
}
