<?php

namespace App\Tests\Support;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Library;
use App\Entity\Setting;
use App\Entity\Subscription;
use App\Entity\SubscriptionPlan;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\CopyStatus;
use App\Enum\SubscriptionStatus;
use App\Enum\UserRole;

trait CreatesDomainData
{
    private static int $sequence = 0;

    protected function createLibrary(string $code = 'CENTRE'): Library
    {
        $library = (new Library())
            ->setCode($code.'_'.(++self::$sequence))
            ->setName('Bibliothèque '.$code)
            ->setIsActive(true);

        $this->persist($library);
        $this->flush();

        return $library;
    }

    protected function createDomainUser(UserRole $role = UserRole::CLIENT, bool $active = true): User
    {
        $id = ++self::$sequence;
        $user = (new User())
            ->setFirstName('Prénom'.$id)
            ->setLastName('Nom'.$id)
            ->setEmail(sprintf('user%d@example.test', $id))
            ->setPassword(password_hash('password', PASSWORD_BCRYPT))
            ->setRole($role)
            ->setIsActive($active);

        $this->persist($user);
        $this->flush();

        return $user;
    }

    protected function createDomainClient(bool $active = true): User
    {
        return $this->createDomainUser(UserRole::CLIENT, $active);
    }

    protected function createLibrarian(): User
    {
        return $this->createDomainUser(UserRole::LIBRARIAN);
    }

    protected function createSubscribedClient(int $maxLoans = 2, bool $active = true): User
    {
        $client = $this->createDomainClient($active);
        $this->createSubscription($client, $this->createPlan(maxLoans: $maxLoans));

        return $client;
    }

    protected function createPlan(
        int $maxLoans = 2,
        int $loanDays = 14,
        int $holdDays = 5,
        int $maxReservations = 3,
        bool $renewalAllowed = true,
        int $maxRenewals = 1,
        int $renewalDays = 14,
    ): SubscriptionPlan {
        $plan = (new SubscriptionPlan())
            ->setName('Formule '.(++self::$sequence))
            ->setMaxLoans($maxLoans)
            ->setLoanDays($loanDays)
            ->setHoldDays($holdDays)
            ->setMaxReservations($maxReservations)
            ->setRenewalAllowed($renewalAllowed)
            ->setMaxRenewals($maxRenewals)
            ->setRenewalDays($renewalDays)
            ->setFeeCents(0);

        $this->persist($plan);
        $this->flush();

        return $plan;
    }

    protected function createSubscription(
        User $client,
        ?SubscriptionPlan $plan = null,
        SubscriptionStatus $status = SubscriptionStatus::ACTIVE,
    ): Subscription {
        $plan ??= $this->createPlan();
        $now = new \DateTimeImmutable();

        $subscription = (new Subscription())
            ->setClient($client)
            ->setPlan($plan)
            ->setStartsAt($now->modify('-1 day'))
            ->setEndsAt($now->modify('+1 year'));

        match ($status) {
            SubscriptionStatus::ACTIVE => $subscription->activate(),
            SubscriptionStatus::EXPIRED => $subscription->expire(),
            SubscriptionStatus::SUSPENDED => $subscription->suspend(),
            SubscriptionStatus::CANCELLED => $subscription->cancel(),
        };

        $this->persist($subscription);
        $this->flush();

        return $subscription;
    }

    protected function createSetting(int $penaltyPerLateDayCents = 20): Setting
    {
        $setting = $this->entityManager->getRepository(Setting::class)->findOneBy([], ['id' => 'ASC']);
        if (null !== $setting) {
            return $setting;
        }

        $setting = (new Setting())
            ->setLoanDurationMaxDays(14)
            ->setMaxConcurrentLoans(2)
            ->setReservationHoldDays(5)
            ->setPenaltyPerLateDayCents($penaltyPerLateDayCents)
            ->setCurrency('EUR');

        $this->persist($setting);
        $this->flush();

        return $setting;
    }

    /**
     * @return array{work: Work, edition: Edition, copy: Copy}
     */
    protected function createEditionWithCopy(Library $library, CopyStatus $status = CopyStatus::AVAILABLE): array
    {
        $id = ++self::$sequence;
        $work = (new Work())->setTitle('Œuvre '.$id);
        $edition = (new Edition())
            ->setWork($work)
            ->setTitle('Édition '.$id)
            ->setIsbn(sprintf('9780000%05d', $id));
        $copy = (new Copy())
            ->setEdition($edition)
            ->setLibrary($library)
            ->setInventoryCode('INV-'.$id)
            ->setCondition(\App\Enum\CopyCondition::GOOD);

        if (CopyStatus::AVAILABLE !== $status) {
            match ($status) {
                CopyStatus::BORROWED => $copy->markLoaned(),
                CopyStatus::RESERVED_HOLD => $copy->markReservedHold(),
                CopyStatus::IN_TRANSIT => $copy->markInTransit(),
                CopyStatus::DAMAGED => $copy->markDamaged(),
                CopyStatus::LOST => $copy->markLost(),
                CopyStatus::RETIRED => $copy->markRetired(),
                default => null,
            };
        }

        $this->persist($work, $edition, $copy);
        $this->flush();

        return ['work' => $work, 'edition' => $edition, 'copy' => $copy];
    }
}
