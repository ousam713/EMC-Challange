<?php

namespace App\Service;

use App\Entity\Setting;
use App\Entity\User;
use App\Exception\SubscriptionExpiredException;
use App\Repository\SubscriptionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

class SettingsProvider
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly ClockInterface $clock,
    ) {
    }

    public function getSettings(): Setting
    {
        $setting = $this->entityManager->getRepository(Setting::class)->findOneBy([], ['id' => 'ASC']);

        if (null === $setting) {
            $setting = (new Setting())
                ->setLoanDurationMaxDays(8)
                ->setMaxConcurrentLoans(1)
                ->setReservationHoldDays(5)
                ->setPenaltyPerLateDayCents(0)
                ->setCurrency('EUR');
            $this->entityManager->persist($setting);
            $this->entityManager->flush();
        }

        return $setting;
    }

    public function rulesFor(User $client): LoanRules
    {
        $setting = $this->getSettings();
        $subscription = $this->subscriptionRepository->findActiveForClient($client, $this->clock->now());

        if (null === $subscription || null === $subscription->getPlan()) {
            throw new SubscriptionExpiredException();
        }

        $plan = $subscription->getPlan();

        return new LoanRules(
            maxConcurrentLoans: $plan->getMaxLoans(),
            loanDays: $plan->getLoanDays(),
            reservationHoldDays: $plan->getHoldDays(),
            maxReservations: $plan->getMaxReservations(),
            renewalAllowed: $plan->isRenewalAllowed(),
            maxRenewals: $plan->getMaxRenewals(),
            renewalDays: $plan->getRenewalDays(),
            penaltyPerLateDayCents: $setting->getPenaltyPerLateDayCents(),
            currency: $setting->getCurrency(),
        );
    }

    public function fallbackRules(): LoanRules
    {
        $setting = $this->getSettings();

        return new LoanRules(
            maxConcurrentLoans: $setting->getMaxConcurrentLoans(),
            loanDays: $setting->getLoanDurationMaxDays(),
            reservationHoldDays: $setting->getReservationHoldDays(),
            maxReservations: 1,
            renewalAllowed: true,
            maxRenewals: 1,
            renewalDays: $setting->getLoanDurationMaxDays(),
            penaltyPerLateDayCents: $setting->getPenaltyPerLateDayCents(),
            currency: $setting->getCurrency(),
        );
    }
}
