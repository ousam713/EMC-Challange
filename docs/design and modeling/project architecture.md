# Médiathèque: data model, architecture, and the key service

## 1) Data model (put this in `docs/MODELE.md`)

```mermaid
erDiagram
    WORK ||--o{ EDITION : "has"
    WORK }o--o{ CONTRIBUTOR : "via WorkContribution"
    EDITION ||--o{ COPY : "physical copies"
    BRANCH ||--o{ COPY : "home branch"
    BRANCH ||--o{ COPY : "current branch"
    SUBSCRIPTION_PLAN ||--o{ MEMBER : "has"
    USER ||--o| MEMBER : "profile"
    MEMBER ||--o{ LOAN : "borrows"
    COPY ||--o{ LOAN : "is lent"
    EDITION ||--o{ RESERVATION : "queue per edition"
    MEMBER ||--o{ RESERVATION : "places"
    LOAN ||--o{ PENALTY : "may generate"
    MEMBER ||--o{ PENALTY : "owes"
    COPY ||--o{ TRANSFER : "moves"
    BRANCH ||--o{ TRANSFER : "from / to"

    WORK { int id string title string originalLanguage }
    EDITION { int id string isbn string publisher int year string format string coverUrl string language }
    CONTRIBUTOR { int id string name }
    WORK_CONTRIBUTION { int id string role "author|translator|illustrator" int position }
    COPY { int id string barcode string status "available|loaned|reserved_hold|in_transit|lost|damaged" string condition }
    BRANCH { int id string name string address }
    SUBSCRIPTION_PLAN { int id string name int maxLoans int loanDays int maxRenewals decimal fee decimal lateFeePerDay }
    MEMBER { int id string cardNumber string fullName string status date subscriptionEnd }
    LOAN { int id datetime borrowedAt date dueAt datetime returnedAt int renewals }
    RESERVATION { int id datetime createdAt string status "waiting|ready|fulfilled|cancelled|expired" datetime readyUntil int position }
    PENALTY { int id decimal amount string reason "late|lost|damaged" string status "due|paid|waived" }
    TRANSFER { int id string status "requested|in_transit|received" datetime requestedAt }
```

**Choices worth defending in DECISIONS.md:**
- **Reservation is on the Edition, not the Copy.** Whoever is first in the queue gets the next copy returned, which is simpler and fairer.
- **Work vs Edition:** two editions of the same novel share one Work (this answers question 1). The ISBN lives on Edition.
- **Contributors use a join entity (WorkContribution)** with a role and a position. This handles multiple authors, translators and illustrators (question 4).
- **Penalty is its own entity**, linked to a Loan, so you keep a history and can block new loans while an unpaid penalty exists.
- **Reserved copies get status `reserved_hold`** with `readyUntil` (for example 5 days), then they expire and the next person in the queue is notified.

## 2) Project architecture

```
mediatheque/
├── .github/workflows/ci.yml         # optional: run PHPUnit on push
├── docker/
│   ├── php/Dockerfile               # PHP 8.3-fpm + extensions (pdo_mysql, intl, zip)
│   ├── nginx/default.conf
│   └── entrypoint.sh                # wait for DB → migrate → load fixtures (once)
├── docker-compose.yml               # php, nginx, mysql:8, (phpmyadmin optional)
├── docs/
│   ├── MODELE.md                    # the Mermaid diagram + explanations
│   └── DECISIONS.md                 # dated journal + the 5 answers
├── src/
│   ├── Entity/                      # Work, Edition, Copy, Branch, Member, Loan, ...
│   ├── Enum/                        # CopyStatus, LoanStatus, ReservationStatus, ContributorRole
│   ├── Repository/
│   ├── Service/
│   │   ├── LoanService.php          # borrow, return, renew
│   │   ├── ReservationService.php   # queue logic (below)
│   │   ├── PenaltyService.php       # late fees, lost, damaged
│   │   ├── TransferService.php      # copy moves between branches
│   │   ├── StatsService.php         # rotation, top borrowed, never borrowed
│   │   └── OpenLibrary/
│   │       ├── OpenLibraryClient.php   # HttpClient, timeout, error handling
│   │       └── IsbnImporter.php        # single + batch import, merge policy
│   ├── Exception/                   # LoanLimitReached, CopyNotAvailable, ...
│   ├── Controller/
│   │   ├── Admin/                   # EasyAdmin CRUD controllers + dashboard
│   │   ├── CatalogController.php    # public search + detail
│   │   ├── MemberAreaController.php # my loans / reservations / history
│   │   ├── LibrarianController.php  # checkout, return, desk screens
│   │   ├── SecurityController.php
│   │   └── StatsController.php
│   ├── Command/
│   │   ├── ExpireReservationsCommand.php   # cron-able
│   │   └── ComputeOverduePenaltiesCommand.php
│   ├── DataFixtures/                # Faker: ~300 documents, members, past + current loans
│   └── Security/Voter/              # who can renew / cancel / see what
├── templates/                       # Twig (+ Turbo/Stimulus if you want)
├── tests/
│   ├── Unit/                        # services with mocked repos
│   └── Functional/                  # real DB: borrowing flow, queue flow
├── migrations/
├── .env.example
├── INSTALL.md
└── README.md
```

**Packages to install:** `symfony/orm-pack`, `symfony/security-bundle`, `easycorp/easyadmin-bundle`, `doctrine/doctrine-fixtures-bundle`, `fakerphp/faker`, `symfony/http-client`, `symfony/form`, `symfony/validator`, `symfony/twig-bundle`, `symfony/uid` (optional), `phpunit` via `symfony/test-pack`.

**Roles:** `ROLE_MEMBER`, `ROLE_LIBRARIAN`, `ROLE_ADMIN`, with a role hierarchy (admin ⊃ librarian ⊃ member).


Do this in order: `symfony new` → first commit and push → entities + migration → fixtures. I can write the full entity classes (with Doctrine attributes), the `docker-compose.yml` and `Dockerfile`, or the `INSTALL.md` skeleton. Tell me which one you want first, or say "all" and I'll generate them as files you can drop into the repo.
