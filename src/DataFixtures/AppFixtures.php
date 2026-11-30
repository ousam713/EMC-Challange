<?php

namespace App\DataFixtures;

use App\Entity\Author;
use App\Entity\Category;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\EditionContribution;
use App\Entity\Library;
use App\Entity\Loan;
use App\Entity\LoanRequest;
use App\Entity\LoanRequestStatusHistory;
use App\Entity\Penalty;
use App\Entity\Publisher;
use App\Entity\Reservation;
use App\Entity\Setting;
use App\Entity\Subscription;
use App\Entity\SubscriptionPlan;
use App\Entity\Tag;
use App\Entity\Transfer;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\ContributionRole;
use App\Enum\CopyCondition;
use App\Enum\CopyStatus;
use App\Enum\EditionFormat;
use App\Enum\PenaltyStatus;
use App\Enum\PenaltyType;
use App\Enum\RequestStatus;
use App\Enum\SubscriptionStatus;
use App\Enum\TransferStatus;
use App\Enum\UserRole;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Faker\Generator;

class AppFixtures extends Fixture
{
    private Generator $faker;

    /**
     * @var array<int, User>
     */
    private array $librarians = [];

    public function load(ObjectManager $manager): void
    {
        $this->faker = Factory::create('fr_FR');
        $this->faker->seed(20261130);

        $libraries = $this->loadLibraries($manager);
        $plans = $this->loadPlans($manager);
        $this->loadSetting($manager);
        [$admin, $librarians, $clients] = $this->loadUsers($manager);
        $this->librarians = $librarians;
        $subscriptions = $this->loadSubscriptions($manager, $clients, $plans);
        [$authors, $publishers, $categories, $tags] = $this->loadCatalogMetadata($manager);
        $editions = $this->loadWorksAndEditions($manager, $authors, $publishers, $categories, $tags);
        $copies = $this->loadCopies($manager, $editions, $libraries);

        $currentSubscriptions = array_values(array_filter(
            $subscriptions,
            static fn (Subscription $subscription): bool => $subscription->isCurrent()
                && null !== $subscription->getClient()
                && $subscription->getClient()->isActive(),
        ));

        [$currentLoans, $currentBorrowDates] = $this->loadCurrentLoans($manager, $copies, $currentSubscriptions);
        $pastLoans = $this->loadPastLoans($manager, $copies, $subscriptions, $libraries, $currentBorrowDates);
        $this->loadStandaloneRequests($manager, $editions, $libraries, $clients, $copies);
        $this->loadReservations($manager, $editions, $libraries, $clients, $copies, $pastLoans);
        $this->loadPenalties($manager, $clients, array_merge($currentLoans, $pastLoans));
        $this->loadTransfers($manager, $copies, $libraries);
        $this->markSpecialCopies($copies);

        $manager->flush();
    }

    /**
     * @return array<int, Library>
     */
    private function loadLibraries(ObjectManager $manager): array
    {
        $centre = (new Library())
            ->setCode('CENTRE')
            ->setName('Médiathèque Centrale')
            ->setAddress('12 rue des Lettres')
            ->setPhone('05 22 00 00 01')
            ->setOpeningHours('Mardi–Samedi 09:00–19:00');

        $quartier = (new Library())
            ->setCode('QUARTIER')
            ->setName('Médiathèque de Quartier')
            ->setAddress('4 place des Arts')
            ->setPhone('05 22 00 00 02')
            ->setOpeningHours('Mercredi–Samedi 10:00–18:00');

        $manager->persist($centre);
        $manager->persist($quartier);

        return [$centre, $quartier];
    }

    /**
     * @return array<string, SubscriptionPlan>
     */
    private function loadPlans(ObjectManager $manager): array
    {
        $decouverte = (new SubscriptionPlan())
            ->setName('Découverte')
            ->setMaxLoans(1)
            ->setLoanDays(7)
            ->setMaxReservations(1)
            ->setHoldDays(4)
            ->setRenewalAllowed(false)
            ->setMaxRenewals(0)
            ->setRenewalDays(7)
            ->setFeeCents(0);

        $standard = (new SubscriptionPlan())
            ->setName('Standard')
            ->setMaxLoans(2)
            ->setLoanDays(14)
            ->setMaxReservations(3)
            ->setHoldDays(5)
            ->setRenewalAllowed(true)
            ->setMaxRenewals(1)
            ->setRenewalDays(14)
            ->setFeeCents(2500);

        $famille = (new SubscriptionPlan())
            ->setName('Famille')
            ->setMaxLoans(4)
            ->setLoanDays(21)
            ->setMaxReservations(5)
            ->setHoldDays(7)
            ->setRenewalAllowed(true)
            ->setMaxRenewals(2)
            ->setRenewalDays(21)
            ->setFeeCents(4500);

        $etudiant = (new SubscriptionPlan())
            ->setName('Étudiant')
            ->setMaxLoans(3)
            ->setLoanDays(21)
            ->setMaxReservations(4)
            ->setHoldDays(5)
            ->setRenewalAllowed(true)
            ->setMaxRenewals(1)
            ->setRenewalDays(21)
            ->setFeeCents(1500);

        foreach ([$decouverte, $standard, $famille, $etudiant] as $plan) {
            $manager->persist($plan);
        }

        return [
            'decouverte' => $decouverte,
            'standard' => $standard,
            'famille' => $famille,
            'etudiant' => $etudiant,
        ];
    }

    private function loadSetting(ObjectManager $manager): void
    {
        $setting = (new Setting())
            ->setLoanDurationMaxDays(14)
            ->setMaxConcurrentLoans(2)
            ->setReservationHoldDays(5)
            ->setPenaltyPerLateDayCents(20)
            ->setCurrency('EUR');

        $manager->persist($setting);
    }

    /**
     * @return array{0: User, 1: array<int, User>, 2: array<int, User>}
     */
    private function loadUsers(ObjectManager $manager): array
    {
        $password = password_hash('password', PASSWORD_BCRYPT);
        $now = new \DateTimeImmutable();

        $admin = (new User())
            ->setFirstName('Alice')
            ->setLastName('Martin')
            ->setEmail('admin@mediatheque.test')
            ->setPassword($password)
            ->setRole(UserRole::ADMIN)
            ->setEmailVerifiedAt($now->modify('-2 years'));

        $manager->persist($admin);

        $librarianData = [
            ['Karim', 'Benali', 'librarian1@mediatheque.test'],
            ['Sophie', 'Leroy', 'librarian2@mediatheque.test'],
            ['Yassine', 'El Amrani', 'librarian3@mediatheque.test'],
        ];

        $librarians = [];
        foreach ($librarianData as [$firstName, $lastName, $email]) {
            $librarian = (new User())
                ->setFirstName($firstName)
                ->setLastName($lastName)
                ->setEmail($email)
                ->setPassword($password)
                ->setRole(UserRole::LIBRARIAN)
                ->setEmailVerifiedAt($now->modify('-1 year'));

            $manager->persist($librarian);
            $librarians[] = $librarian;
        }

        $clients = [];
        for ($i = 1; $i <= 120; ++$i) {
            $client = (new User())
                ->setFirstName($this->faker->firstName())
                ->setLastName($this->faker->lastName())
                ->setEmail(sprintf('client%03d@mediatheque.test', $i))
                ->setPassword($password)
                ->setRole(UserRole::CLIENT)
                ->setIsActive($i > 5)
                ->setEmailVerifiedAt($now->modify(sprintf('-%d days', $this->faker->numberBetween(30, 900))));

            if (0 === $i % 17) {
                $client->setLastLoginAt($now->modify(sprintf('-%d days', $this->faker->numberBetween(1, 120))));
            }

            $manager->persist($client);
            $clients[] = $client;
        }

        return [$admin, $librarians, $clients];
    }

    /**
     * @param array<int, User>            $clients
     * @param array<string, SubscriptionPlan> $plans
     *
     * @return array<int, Subscription>
     */
    private function loadSubscriptions(ObjectManager $manager, array $clients, array $plans): array
    {
        $now = new \DateTimeImmutable();
        $planList = array_values($plans);
        $subscriptions = [];

        foreach ($clients as $client) {
            $plan = $this->faker->randomElement($planList);
            $startsAt = $now->modify(sprintf('-%d days', $this->faker->numberBetween(15, 700)));
            $roll = $this->faker->numberBetween(1, 100);

            if ($roll <= 80) {
                $status = SubscriptionStatus::ACTIVE;
                $endsAt = $this->faker->boolean(70)
                    ? $now->modify(sprintf('+%d days', $this->faker->numberBetween(30, 400)))
                    : null;
            } elseif ($roll <= 89) {
                $status = SubscriptionStatus::EXPIRED;
                $endsAt = $now->modify(sprintf('-%d days', $this->faker->numberBetween(1, 200)));
            } elseif ($roll <= 94) {
                $status = SubscriptionStatus::SUSPENDED;
                $endsAt = $now->modify(sprintf('+%d days', $this->faker->numberBetween(30, 200)));
            } else {
                $status = SubscriptionStatus::CANCELLED;
                $endsAt = $now->modify(sprintf('-%d days', $this->faker->numberBetween(1, 100)));
            }

            $subscription = (new Subscription())
                ->setClient($client)
                ->setPlan($plan)
                ->setStartsAt($startsAt)
                ->setEndsAt($endsAt);

            $this->applySubscriptionStatus($subscription, $status);

            $manager->persist($subscription);
            $subscriptions[] = $subscription;

            if ($this->faker->boolean(20)) {
                $old = (new Subscription())
                    ->setClient($client)
                    ->setPlan($plan)
                    ->setStartsAt($startsAt->modify('-2 years'))
                    ->setEndsAt($startsAt->modify('-1 year'));
                $old->expire();

                $manager->persist($old);
                $subscriptions[] = $old;
            }
        }

        return $subscriptions;
    }

    /**
     * @return array{0: array<int, Author>, 1: array<int, Publisher>, 2: array<int, Category>, 3: array<int, Tag>}
     */
    private function loadCatalogMetadata(ObjectManager $manager): array
    {
        $authors = [];
        for ($i = 0; $i < 60; ++$i) {
            $author = (new Author())
                ->setName($this->faker->unique()->name())
                ->setSortName($this->faker->lastName());

            $manager->persist($author);
            $authors[] = $author;
        }

        $publisherNames = [
            'Gallimard', 'Flammarion', 'Le Seuil', 'Albin Michel', 'Grasset', 'Stock',
            'Hachette', 'Larousse', 'Dupuis', 'Dargaud', 'Casterman', 'Glénat',
            'Delcourt', 'Actes Sud', 'Minuit', 'P.O.L.', "J'ai Lu", 'Presses de la Cité',
            'Bayard', 'Milan', 'Nathan', "L'École des loisirs", 'Rue de Sèvres',
        ];

        $publishers = [];
        foreach ($publisherNames as $name) {
            $publisher = (new Publisher())->setName($name);
            $manager->persist($publisher);
            $publishers[] = $publisher;
        }

        $categoryData = [
            ['Roman', 'Fiction romanesque contemporaine ou classique.'],
            ['Policier', 'Enquêtes, thrillers et romans noirs.'],
            ['Science-fiction', 'Anticipations et récits d’exploration.'],
            ['Fantasy', 'Mondes imaginaires et littérature de l’imaginaire.'],
            ['Bande dessinée', 'Albums et séries graphiques.'],
            ['Manga', 'Bandes dessinées japonaises.'],
            ['Essai', 'Réflexions, critique et sciences humaines.'],
            ['Poésie', 'Recueils et formes poétiques.'],
            ['Théâtre', 'Pièces et textes dramatiques.'],
            ['Jeunesse', 'Albums et romans pour le jeune public.'],
            ['Documentaire', 'Ouvrages documentaires et beaux livres.'],
            ['DVD', 'Films et séries en support vidéo.'],
        ];

        $categories = [];
        foreach ($categoryData as [$label, $description]) {
            $category = (new Category())->setLabel($label)->setDescription($description);
            $manager->persist($category);
            $categories[] = $category;
        }

        $tagLabels = [
            'classique', 'coup de cœur', 'adaptation', 'aventure', 'drame', 'énigme',
            'famille', 'guerre', 'historique', 'humour', 'jeunesse', 'mer', 'montagne',
            'mystère', 'prix littéraire', 'quotidien', 'road trip', 'société', 'voyage',
        ];

        $tags = [];
        foreach ($tagLabels as $label) {
            $tag = (new Tag())->setLabel($label);
            $manager->persist($tag);
            $tags[] = $tag;
        }

        return [$authors, $publishers, $categories, $tags];
    }

    /**
     * @param array<int, Author>    $authors
     * @param array<int, Publisher> $publishers
     * @param array<int, Category>  $categories
     * @param array<int, Tag>       $tags
     *
     * @return array<int, Edition>
     */
    private function loadWorksAndEditions(
        ObjectManager $manager,
        array $authors,
        array $publishers,
        array $categories,
        array $tags,
    ): array {
        $editions = [];

        for ($workIndex = 0; $workIndex < 120; ++$workIndex) {
            $title = ucfirst(rtrim($this->faker->unique()->words(3, true), '.'));
            $work = (new Work())
                ->setTitle($title)
                ->setDescription($this->faker->paragraph(3))
                ->setLanguage('fr')
                ->setFirstPublicationYear($this->faker->numberBetween(1900, 2024));

            $manager->persist($work);

            $editionCount = $this->faker->boolean(40) ? 2 : 1;
            for ($editionIndex = 0; $editionIndex < $editionCount; ++$editionIndex) {
                $isbn = $this->faker->unique()->isbn13();
                $publicationDate = $this->faker->dateTimeBetween(sprintf('-%d years', 45 - ($editionIndex * 10)), 'now');

                $edition = (new Edition())
                    ->setWork($work)
                    ->setIsbn($isbn)
                    ->setTitle($title)
                    ->setSubtitle($editionIndex > 0 ? $this->faker->randomElement(['Nouvelle édition', 'Édition illustrée', 'Édition de poche']) : null)
                    ->setDescription($this->faker->paragraph(2))
                    ->setPublicationDate(\DateTimeImmutable::createFromMutable($publicationDate))
                    ->setNumberOfPages($this->faker->numberBetween(80, 900))
                    ->setCoverUrl(sprintf('https://covers.openlibrary.org/b/isbn/%s-M.jpg', $isbn))
                    ->setLanguage('fr')
                    ->setFormat($this->randomFormat($workIndex, $editionIndex))
                    ->setPublisher($this->faker->randomElement($publishers));

                $categoryCount = $this->faker->numberBetween(1, 2);
                $shuffledCategories = $categories;
                shuffle($shuffledCategories);
                foreach (array_slice($shuffledCategories, 0, $categoryCount) as $category) {
                    $edition->addCategory($category);
                }

                $tagCount = $this->faker->numberBetween(0, 3);
                if ($tagCount > 0) {
                    $shuffledTags = $tags;
                    shuffle($shuffledTags);
                    foreach (array_slice($shuffledTags, 0, $tagCount) as $tag) {
                        $edition->addTag($tag);
                    }
                }

                $shuffledAuthors = $authors;
                shuffle($shuffledAuthors);
                $contributionCount = $this->faker->numberBetween(1, 2);
                for ($i = 0; $i < $contributionCount; ++$i) {
                    $contribution = (new EditionContribution())
                        ->setEdition($edition)
                        ->setAuthor($shuffledAuthors[$i])
                        ->setRole(0 === $i ? ContributionRole::AUTHOR : ContributionRole::CO_AUTHOR)
                        ->setPosition($i);

                    $manager->persist($contribution);
                }

                if (EditionFormat::COMIC === $edition->getFormat() && isset($shuffledAuthors[2])) {
                    $contribution = (new EditionContribution())
                        ->setEdition($edition)
                        ->setAuthor($shuffledAuthors[2])
                        ->setRole(ContributionRole::ILLUSTRATOR)
                        ->setPosition(2);

                    $manager->persist($contribution);
                } elseif ($this->faker->boolean(20) && isset($shuffledAuthors[2])) {
                    $contribution = (new EditionContribution())
                        ->setEdition($edition)
                        ->setAuthor($shuffledAuthors[2])
                        ->setRole(ContributionRole::TRANSLATOR)
                        ->setPosition(2);

                    $manager->persist($contribution);
                }

                $manager->persist($edition);
                $editions[] = $edition;
            }
        }

        return $editions;
    }

    private function randomFormat(int $workIndex, int $editionIndex): EditionFormat
    {
        if (0 === $workIndex % 9) {
            return EditionFormat::COMIC;
        }

        if (0 === $workIndex % 17) {
            return EditionFormat::DVD;
        }

        if (0 === ($workIndex + $editionIndex) % 29) {
            return EditionFormat::OTHER;
        }

        return EditionFormat::BOOK;
    }

    /**
     * @param array<int, Edition> $editions
     * @param array<int, Library> $libraries
     *
     * @return array<int, Copy>
     */
    private function loadCopies(ObjectManager $manager, array $editions, array $libraries): array
    {
        $copies = [];
        $sequence = 0;

        foreach ($editions as $edition) {
            $copyCount = $this->faker->numberBetween(2, 5);
            for ($i = 0; $i < $copyCount; ++$i) {
                ++$sequence;
                $library = $this->faker->randomElement($libraries);

                $copy = (new Copy())
                    ->setEdition($edition)
                    ->setLibrary($library)
                    ->setInventoryCode(sprintf('%s-%06d', $library->getCode(), $sequence))
                    ->setCondition($this->randomCondition())
                    ->setAcquiredAt(\DateTimeImmutable::createFromMutable($this->faker->dateTimeBetween('-10 years', 'now')))
                    ->setShelfLocation(sprintf('%s-%02d', strtoupper($this->faker->randomLetter()), $this->faker->numberBetween(1, 30)));

                if ($this->faker->boolean(10)) {
                    $copy->setNotes($this->faker->sentence(6));
                }

                $manager->persist($copy);
                $copies[] = $copy;
            }
        }

        return $copies;
    }

    private function randomCondition(): CopyCondition
    {
        $roll = $this->faker->numberBetween(1, 100);

        return match (true) {
            $roll <= 10 => CopyCondition::NEW,
            $roll <= 75 => CopyCondition::GOOD,
            $roll <= 95 => CopyCondition::FAIR,
            default => CopyCondition::POOR,
        };
    }

    /**
     * @param array<int, Copy>             $copies
     * @param array<int, Subscription>     $currentSubscriptions
     *
     * @return array{0: array<int, Loan>, 1: array<int, \DateTimeImmutable>}
     */
    private function loadCurrentLoans(ObjectManager $manager, array $copies, array $currentSubscriptions): array
    {
        $loans = [];
        $borrowDates = [];
        $loanCounts = [];
        $now = new \DateTimeImmutable();

        shuffle($copies);

        foreach ($copies as $copy) {
            if (!$this->faker->boolean(12) || CopyStatus::AVAILABLE !== $copy->getStatus()) {
                continue;
            }

            $chosen = null;
            for ($attempt = 0; $attempt < 20; ++$attempt) {
                if ([] === $currentSubscriptions) {
                    break;
                }

                /** @var Subscription $subscription */
                $subscription = $this->faker->randomElement($currentSubscriptions);
                $client = $subscription->getClient();
                $plan = $subscription->getPlan();

                if (null === $client || null === $plan) {
                    continue;
                }

                $clientKey = spl_object_id($client);
                $activeLoans = $loanCounts[$clientKey] ?? 0;
                if ($activeLoans < $plan->getMaxLoans()) {
                    $chosen = [$client, $plan];
                    break;
                }
            }

            if (null === $chosen) {
                continue;
            }

            [$client, $plan] = $chosen;
            $overdue = $this->faker->boolean(20);
            $loanDays = $plan->getLoanDays();

            $borrowedAt = $overdue
                ? $now->modify(sprintf('-%d days', $loanDays + $this->faker->numberBetween(1, 20)))
                : $now->modify(sprintf('-%d days', $this->faker->numberBetween(1, max(1, $loanDays - 1))));
            $dueAt = $borrowedAt->modify(sprintf('+%d days', $loanDays));

            $request = $this->createRequest($client, $copy->getEdition(), $copy->getLibrary(), $borrowedAt->modify('-1 day'));
            $this->addHistory($request, RequestStatus::PENDING, null, $borrowedAt->modify('-1 day'), 'Demande créée par l’adhérent.');
            $request->approve($this->faker->randomElement($this->librarians), $borrowedAt->modify(sprintf('+%d days', $plan->getHoldDays())));
            $request->setProcessedAt($borrowedAt->modify('-1 day'));
            $this->addHistory($request, RequestStatus::APPROVED, $request->getProcessedBy(), $borrowedAt->modify('-1 day'));
            $request->markBorrowed();
            $request->setPickupExpiresAt(null);
            $this->addHistory($request, RequestStatus::BORROWED, $request->getProcessedBy(), $borrowedAt);

            if ($overdue) {
                $request->markOverdue();
                $this->addHistory($request, RequestStatus::OVERDUE, null, $dueAt, 'Retard détecté automatiquement.');
            }

            $loan = (new Loan())
                ->setLoanRequest($request)
                ->setCopy($copy)
                ->setClient($client)
                ->setPickupLibrary($copy->getLibrary())
                ->setBorrowedAt($borrowedAt)
                ->setDueAt($dueAt);

            if ($overdue) {
                $loan->markOverdue();
            }

            $copy->markLoaned();
            $manager->persist($request);
            $manager->persist($loan);

            $clientKey = spl_object_id($client);
            $loanCounts[$clientKey] = ($loanCounts[$clientKey] ?? 0) + 1;
            $borrowDates[spl_object_id($copy)] = $borrowedAt;
            $loans[] = $loan;
        }

        return [$loans, $borrowDates];
    }

    /**
     * @param array<int, Copy>               $copies
     * @param array<int, Subscription>       $subscriptions
     * @param array<int, Library>            $libraries
     * @param array<int, \DateTimeImmutable> $currentBorrowDates
     *
     * @return array<int, Loan>
     */
    private function loadPastLoans(
        ObjectManager $manager,
        array $copies,
        array $subscriptions,
        array $libraries,
        array $currentBorrowDates,
    ): array {
        $loans = [];
        $now = new \DateTimeImmutable();
        $eligibleSubscriptions = array_values(array_filter(
            $subscriptions,
            static fn (Subscription $subscription): bool => null !== $subscription->getClient()
                && null !== $subscription->getPlan(),
        ));

        shuffle($copies);
        $selection = array_slice($copies, 0, min(250, count($copies)));

        foreach ($selection as $copy) {
            if ([] === $eligibleSubscriptions) {
                break;
            }

            /** @var Subscription $subscription */
            $subscription = $this->faker->randomElement($eligibleSubscriptions);
            $client = $subscription->getClient();
            $plan = $subscription->getPlan();

            if (null === $client || null === $plan) {
                continue;
            }

            $currentBorrowedAt = $currentBorrowDates[spl_object_id($copy)] ?? null;
            $borrowedAt = $currentBorrowedAt
                ? $currentBorrowedAt->modify(sprintf('-%d days', $this->faker->numberBetween(60, 300)))
                : $now->modify(sprintf('-%d days', $this->faker->numberBetween(60, 400)));

            $dueAt = $borrowedAt->modify(sprintf('+%d days', $plan->getLoanDays()));
            $returnedAt = $dueAt->modify(sprintf('%+d days', $this->faker->numberBetween(-4, 18)));

            if ($returnedAt >= $now->modify('-3 days')) {
                $returnedAt = $now->modify('-3 days');
            }

            if ($returnedAt <= $borrowedAt) {
                $returnedAt = $borrowedAt->modify('+1 day');
            }

            if ($currentBorrowedAt && $returnedAt >= $currentBorrowedAt) {
                $returnedAt = $currentBorrowedAt->modify('-1 day');
            }

            $late = $returnedAt > $dueAt;
            $requestedAt = $borrowedAt->modify(sprintf('-%d days', $this->faker->numberBetween(1, 3)));

            $request = $this->createRequest($client, $copy->getEdition(), $copy->getLibrary(), $requestedAt);
            $this->addHistory($request, RequestStatus::PENDING, null, $requestedAt, 'Demande créée par l’adhérent.');
            $request->approve($this->faker->randomElement($this->librarians), $borrowedAt->modify('+3 days'));
            $request->setProcessedAt($borrowedAt->modify('-1 day'));
            $this->addHistory($request, RequestStatus::APPROVED, $request->getProcessedBy(), $borrowedAt->modify('-1 day'));
            $request->markBorrowed();
            $request->setPickupExpiresAt(null);
            $this->addHistory($request, RequestStatus::BORROWED, $request->getProcessedBy(), $borrowedAt);

            if ($late) {
                $request->markOverdue();
                $this->addHistory($request, RequestStatus::OVERDUE, null, $dueAt, 'Retard détecté automatiquement.');
            }

            $request->markReturned();
            $this->addHistory($request, RequestStatus::RETURNED, $request->getProcessedBy(), $returnedAt);

            $returnLibrary = $this->faker->boolean(85)
                ? $copy->getLibrary()
                : $this->faker->randomElement($libraries);

            $loan = (new Loan())
                ->setLoanRequest($request)
                ->setCopy($copy)
                ->setClient($client)
                ->setPickupLibrary($copy->getLibrary())
                ->setReturnLibrary($returnLibrary)
                ->setBorrowedAt($borrowedAt)
                ->setDueAt($dueAt);

            if ($late) {
                $loan->markOverdue();
            }

            $loan->markReturned($returnedAt);

            $manager->persist($request);
            $manager->persist($loan);
            $loans[] = $loan;
        }

        return $loans;
    }

    /**
     * @param array<int, Edition> $editions
     * @param array<int, Library> $libraries
     * @param array<int, User>    $clients
     */
    private function loadStandaloneRequests(
        ObjectManager $manager,
        array $editions,
        array $libraries,
        array $clients,
        array $copies,
    ): void {
        $activeKeys = [];
        $now = new \DateTimeImmutable();

        $remaining = ['rejected' => 20, 'canceled' => 20, 'pending' => 60, 'approved' => 30];

        foreach ($remaining as $kind => $count) {
            for ($i = 0; $i < $count; ++$i) {
                $client = null;
                $edition = null;
                $key = null;

                for ($attempt = 0; $attempt < 10; ++$attempt) {
                    $candidateClient = $this->faker->randomElement($clients);
                    $candidateEdition = $this->faker->randomElement($editions);
                    $candidateKey = spl_object_id($candidateClient).'-'.spl_object_id($candidateEdition);

                    if (!isset($activeKeys[$candidateKey])) {
                        $client = $candidateClient;
                        $edition = $candidateEdition;
                        $key = $candidateKey;
                        break;
                    }
                }

                if (null === $client || null === $edition || null === $key) {
                    continue;
                }

                if (\in_array($kind, ['pending', 'approved'], true)) {
                    $activeKeys[$key] = true;
                }

                $requestedAt = $now->modify(sprintf('-%d days', $this->faker->numberBetween(1, 60)));
                $library = $this->faker->randomElement($libraries);

                $request = $this->createRequest($client, $edition, $library, $requestedAt);
                $this->addHistory($request, RequestStatus::PENDING, null, $requestedAt, 'Demande créée par l’adhérent.');

                if ('approved' === $kind) {
                    $assignedCopy = $this->findAvailableCopy($copies, $edition, $library);
                    if (null !== $assignedCopy) {
                        $assignedCopy->markReservedHold();
                    }

                    $request->approve(
                        $this->faker->randomElement($this->librarians),
                        $now->modify(sprintf('+%d days', 5)),
                        $assignedCopy,
                    );
                    $request->setProcessedAt($requestedAt->modify('+1 day'));
                    $this->addHistory($request, RequestStatus::APPROVED, $request->getProcessedBy(), $requestedAt->modify('+1 day'));
                } elseif ('rejected' === $kind) {
                    $request->reject($this->faker->randomElement($this->librarians));
                    $request->setProcessedAt($requestedAt->modify('+1 day'));
                    $this->addHistory($request, RequestStatus::REJECTED, $request->getProcessedBy(), $requestedAt->modify('+1 day'), 'Demande refusée par le bibliothécaire.');
                } elseif ('canceled' === $kind) {
                    $request->cancel();
                    $this->addHistory($request, RequestStatus::CANCELED, null, $requestedAt->modify('+1 day'), 'Demande annulée par l’adhérent.');
                }

                $manager->persist($request);
            }
        }
    }

    /**
     * @param array<int, Edition> $editions
     * @param array<int, Library> $libraries
     * @param array<int, User>    $clients
     * @param array<int, Copy>    $copies
     * @param array<int, Loan>    $pastLoans
     */
    private function loadReservations(
        ObjectManager $manager,
        array $editions,
        array $libraries,
        array $clients,
        array $copies,
        array $pastLoans,
    ): void {
        $now = new \DateTimeImmutable();
        $reservedKeys = [];

        $selectedEditions = $editions;
        shuffle($selectedEditions);

        foreach (array_slice($selectedEditions, 0, 20) as $edition) {
            $queueSize = $this->faker->numberBetween(1, 3);
            $library = $this->faker->randomElement($libraries);

            for ($position = 1; $position <= $queueSize; ++$position) {
                $client = $this->faker->randomElement($clients);
                $key = spl_object_id($client).'-'.spl_object_id($edition);

                if (isset($reservedKeys[$key])) {
                    continue;
                }

                $reservedKeys[$key] = true;
                $reservation = (new Reservation())
                    ->setClient($client)
                    ->setEdition($edition)
                    ->setLibrary($library)
                    ->setQueuePosition($position)
                    ->setReservedAt($now->modify(sprintf('-%d days', $this->faker->numberBetween(1, 20))));

                $manager->persist($reservation);
            }
        }

        foreach (array_slice($selectedEditions, 20, 12) as $edition) {
            $library = $this->faker->randomElement($libraries);
            $copy = $this->findAvailableCopy($copies, $edition, $library);

            if (null === $copy) {
                continue;
            }

            $client = $this->faker->randomElement($clients);
            $key = spl_object_id($client).'-'.spl_object_id($edition);
            if (isset($reservedKeys[$key])) {
                continue;
            }

            $reservedKeys[$key] = true;
            $copy->markReservedHold();

            $reservation = (new Reservation())
                ->setClient($client)
                ->setEdition($edition)
                ->setLibrary($library)
                ->setQueuePosition(1)
                ->setReservedAt($now->modify(sprintf('-%d days', $this->faker->numberBetween(1, 3))));
            $reservation->markReady($now->modify(sprintf('+%d days', 5)), $copy);

            $manager->persist($reservation);
        }

        foreach (array_slice($selectedEditions, 32, 5) as $edition) {
            $client = $this->faker->randomElement($clients);
            $reservation = (new Reservation())
                ->setClient($client)
                ->setEdition($edition)
                ->setLibrary($this->faker->randomElement($libraries))
                ->setQueuePosition(1)
                ->setReservedAt($now->modify('-10 days'));
            $reservation->markReady($now->modify('-6 days'));
            $reservation->expire();

            $manager->persist($reservation);
        }

        foreach (array_slice($pastLoans, 0, 5) as $loan) {
            $client = $loan->getClient();
            $edition = $loan->getCopy()?->getEdition();
            if (null === $client || null === $edition) {
                continue;
            }

            $reservation = (new Reservation())
                ->setClient($client)
                ->setEdition($edition)
                ->setLibrary($loan->getPickupLibrary())
                ->setQueuePosition(1)
                ->setReservedAt($loan->getBorrowedAt()->modify('-4 days'));
            $reservation->markReady($loan->getBorrowedAt()->modify('-2 days'), $loan->getCopy());
            $reservation->fulfill($loan);

            $manager->persist($reservation);
        }

        foreach (array_slice($selectedEditions, 37, 5) as $edition) {
            $reservation = (new Reservation())
                ->setClient($this->faker->randomElement($clients))
                ->setEdition($edition)
                ->setLibrary($this->faker->randomElement($libraries))
                ->setQueuePosition(1)
                ->setReservedAt($now->modify('-7 days'));
            $reservation->cancel();

            $manager->persist($reservation);
        }
    }

    /**
     * @param array<int, Copy> $copies
     */
    private function findAvailableCopy(array $copies, Edition $edition, Library $library): ?Copy
    {
        foreach ($copies as $copy) {
            if ($copy->getEdition() === $edition
                && $copy->getLibrary() === $library
                && CopyStatus::AVAILABLE === $copy->getStatus()
            ) {
                return $copy;
            }
        }

        return null;
    }

    /**
     * @param array<int, User> $clients
     * @param array<int, Loan> $loans
     */
    private function loadPenalties(ObjectManager $manager, array $clients, array $loans): void
    {
        $loansByClient = [];
        foreach ($loans as $loan) {
            $client = $loan->getClient();
            if (null === $client) {
                continue;
            }

            $loansByClient[spl_object_id($client)][] = $loan;
        }

        for ($i = 0; $i < 25; ++$i) {
            $client = $this->faker->randomElement($clients);
            $clientKey = spl_object_id($client);
            $loan = isset($loansByClient[$clientKey])
                ? $this->faker->randomElement($loansByClient[$clientKey])
                : null;

            $roll = $this->faker->numberBetween(1, 100);
            $type = match (true) {
                $roll <= 80 => PenaltyType::LATE,
                $roll <= 90 => PenaltyType::LOST,
                default => PenaltyType::DAMAGED,
            };

            $amount = match ($type) {
                PenaltyType::LATE => $this->faker->numberBetween(50, 400),
                PenaltyType::LOST => $this->faker->numberBetween(1500, 4000),
                PenaltyType::DAMAGED => $this->faker->numberBetween(500, 2000),
                PenaltyType::OTHER => $this->faker->numberBetween(100, 1000),
            };

            $penalty = (new Penalty())
                ->setClient($client)
                ->setLoan($loan)
                ->setType($type)
                ->setAmountCents($amount)
                ->setReason(match ($type) {
                    PenaltyType::LATE => 'Retard de retour constaté au guichet.',
                    PenaltyType::LOST => 'Exemplaire déclaré perdu par l’adhérent.',
                    PenaltyType::DAMAGED => 'Exemplaire rendu abîmé.',
                    PenaltyType::OTHER => 'Frais administratifs.',
                });

            $statusRoll = $this->faker->numberBetween(1, 100);
            if ($statusRoll <= 30) {
                $penalty->markPaid();
            } elseif ($statusRoll <= 40) {
                $penalty->waive();
            }

            $manager->persist($penalty);
        }
    }

    /**
     * @param array<int, Copy>    $copies
     * @param array<int, Library> $libraries
     */
    private function loadTransfers(ObjectManager $manager, array $copies, array $libraries): void
    {
        $created = 0;
        shuffle($copies);

        foreach ($copies as $copy) {
            if ($created >= 15 || CopyStatus::AVAILABLE !== $copy->getStatus()) {
                if ($created >= 15) {
                    break;
                }

                continue;
            }

            $copyLibrary = $copy->getLibrary();
            if (null === $copyLibrary) {
                continue;
            }

            $otherLibraries = array_values(array_filter(
                $libraries,
                static fn (Library $library): bool => $library !== $copyLibrary,
            ));

            if ([] === $otherLibraries) {
                continue;
            }

            $toLibrary = $this->faker->randomElement($otherLibraries);
            $transfer = (new Transfer())
                ->setCopy($copy)
                ->setFromLibrary($copyLibrary)
                ->setToLibrary($toLibrary)
                ->setRequestedBy($this->faker->randomElement($this->librarians))
                ->setNotes('Rééquilibrage des collections entre les deux sites.');

            $status = $this->faker->randomElement([
                TransferStatus::REQUESTED,
                TransferStatus::APPROVED,
                TransferStatus::IN_TRANSIT,
                TransferStatus::RECEIVED,
            ]);

            if (TransferStatus::APPROVED === $status) {
                $transfer->approve();
            } elseif (TransferStatus::IN_TRANSIT === $status) {
                $transfer->approve();
                $transfer->ship();
                $copy->markInTransit();
            } elseif (TransferStatus::RECEIVED === $status) {
                $transfer->approve();
                $transfer->ship();
                $transfer->receive();
                $copy->setLibrary($toLibrary);
            }

            $manager->persist($transfer);
            ++$created;
        }
    }

    /**
     * @param array<int, Copy> $copies
     */
    private function markSpecialCopies(array $copies): void
    {
        shuffle($copies);
        $quotas = [CopyStatus::DAMAGED->value => 10, CopyStatus::LOST->value => 5, CopyStatus::RETIRED->value => 5];

        foreach ($quotas as $status => $quota) {
            $marked = 0;
            foreach ($copies as $copy) {
                if ($marked >= $quota) {
                    break;
                }

                if (CopyStatus::AVAILABLE !== $copy->getStatus()) {
                    continue;
                }

                match ($status) {
                    CopyStatus::DAMAGED->value => $copy->markDamaged(),
                    CopyStatus::LOST->value => $copy->markLost(),
                    CopyStatus::RETIRED->value => $copy->markRetired(),
                    default => null,
                };

                ++$marked;
            }
        }
    }

    private function applySubscriptionStatus(Subscription $subscription, SubscriptionStatus $status): void
    {
        match ($status) {
            SubscriptionStatus::ACTIVE => $subscription->activate(),
            SubscriptionStatus::EXPIRED => $subscription->expire(),
            SubscriptionStatus::SUSPENDED => $subscription->suspend(),
            SubscriptionStatus::CANCELLED => $subscription->cancel(),
        };
    }

    private function createRequest(
        User $client,
        Edition $edition,
        Library $library,
        \DateTimeImmutable $requestedAt,
    ): LoanRequest {
        return (new LoanRequest())
            ->setClient($client)
            ->setEdition($edition)
            ->setRequestedLibrary($library)
            ->setRequestedAt($requestedAt);
    }

    private function addHistory(
        LoanRequest $request,
        RequestStatus $status,
        ?User $actor,
        \DateTimeImmutable $at,
        ?string $comment = null,
    ): void {
        $entry = (new LoanRequestStatusHistory())
            ->setStatus($status)
            ->setActor($actor)
            ->setComment($comment)
            ->setCreatedAt($at);

        $request->addStatusHistory($entry);
    }
}
