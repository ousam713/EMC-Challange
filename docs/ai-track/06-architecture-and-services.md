# 06 — Architecture, services et livraison

## 1. Principe d'architecture

Le flux est volontairement simple et à trois couches :

```
Contrôleur (fin)  →  Service (un cas d'usage)  →  Entité / Repository
```

- **Contrôleurs** : valident l'entrée HTTP (CSRF, identifiants), appellent **un** service, rendent
  une vue ou redirigent. Aucune règle métier.
- **Services** : un cas d'usage par méthode publique, exécuté dans une transaction
  (`EntityManager::wrapInTransaction`). Ils orchestrent les entités et les repositories.
- **Entités** : protègent leurs transitions d'état par des méthodes explicites
  (`Copy::markLoaned()`, `LoanRequest::approve()`, `Reservation::markReady()`,
  `Subscription::activate()`, etc.). Pas de setter public sur les statuts.
- **Repositories** : requêtes uniquement, aucune règle métier.

Ce découpage rend les règles testables sans HTTP (tests de service) et les parcours testables sans
navigateur (tests fonctionnels Symfony).

---

## 2. Arborescence réelle du code

```
src/
├── Controller/
│   ├── HomeController.php
│   ├── SecurityController.php
│   ├── ProfileController.php
│   ├── Admin/                  # EasyAdmin : Dashboard, 18 CRUD, StatisticsController
│   ├── Client/                 # Catalogue, Dashboard, LoanRequest, Reservation
│   └── Librarian/              # Autocomplete, Catalogue, ClientHistory, Dashboard,
│                               # IsbnImport, Loan, LoanRequest, Reservation, Transfer
├── DataFixtures/
│   └── AppFixtures.php         # données de démonstration (Faker, seed fixe)
├── Entity/                     # 20 entités + Trait/TimestampableTrait
├── Enum/                       # 12 enums + trait HasChoices
├── EventListener/
│   └── LoginSuccessListener.php
├── Exception/                  # 15 exceptions métier dédiées
├── Repository/                 # 14 repositories
├── Security/
│   ├── UserChecker.php
│   └── Voter/                  # LoanRequestVoter, LoanVoter, ReservationVoter
├── Service/
│   ├── BorrowingEligibilityService.php
│   ├── CatalogueService.php
│   ├── CopyAvailabilityService.php
│   ├── EditionImportService.php
│   ├── LoanPolicy.php
│   ├── LoanRequestService.php
│   ├── LoanRules.php
│   ├── LoanService.php
│   ├── PenaltyService.php
│   ├── ReservationService.php
│   ├── SettingsProvider.php
│   ├── StatisticsService.php
│   ├── TransferService.php
│   └── OpenLibrary/
│       ├── BookMetadata.php          # DTO
│       ├── BookMetadataProvider.php  # interface
│       ├── Isbn.php                  # normalisation
│       ├── OpenLibraryClient.php     # implémentation HTTP
│       └── OpenLibraryMapper.php     # JSON -> DTO
├── Command/
│   ├── ExpireApprovedRequestsCommand.php
│   ├── ExpireReservationsCommand.php
│   └── MarkOverdueLoansCommand.php
└── Kernel.php
```

Configuration :

```
config/
├── packages/
│   ├── security.yaml
│   ├── doctrine.yaml
│   ├── twig.yaml
│   └── ...
├── routes.yaml
└── services.yaml
```

Racine du dépôt (exploitation et qualité) :

```
docker/                  # Dockerfiles dev/prod, entrypoint, config php-fpm et nginx
docker-compose.yml       # pile dev : php-fpm + nginx + mysql
docker-compose.prod.yml  # override prod : APP_ENV=prod, image mediatheque-php:prod
k6/                      # scénarios load/stress/spike, helpers et logs
k6-test.md               # guide détaillé des tests de charge
monitoring/              # InfluxDB 1.8 + Grafana + dashboard k6
```

---

## 3. Responsabilité des services

| Service | Responsabilité | Méthodes publiques principales |
|---|---|---|
| `BorrowingEligibilityService` | Éligibilité et charge active | `rulesFor`, `assertCanBorrow`, `assertNoDuplicateActiveRequest`, `activeLoadCount` |
| `SettingsProvider` | Réglages et règles effectives | `getSettings`, `rulesFor`, `fallbackRules` |
| `LoanPolicy` | Calculs de dates et de pénalités | `dueAt`, `renewalDueAt`, `daysLate`, `latePenaltyCents` |
| `CopyAvailabilityService` | Disponibilité par édition/site | `availableAt`, `availableTotal`, `availabilityByLibrary`, `findAvailableCopy`, `requireAvailableCopy` |
| `LoanRequestService` | Cas d'usage de la demande | `request`, `approve`, `reject`, `cancel`, `expireApproval`, `findForClient` |
| `LoanService` | Cas d'usage du prêt | `checkout`, `checkoutReservation`, `returnLoan`, `renew`, `markOverdue`, `markLost`, `markDamaged` |
| `ReservationService` | File FIFO | `reserve`, `cancel`, `expire`, `offerNext`, `handleReturnedCopy`, `recomputeQueue` |
| `TransferService` | Circulation inter-sites | `request`, `approve`, `ship`, `receive`, `cancel` |
| `PenaltyService` | Pénalités | `createLatePenalty`, `createManualPenalty`, `settle`, `waive`, `hasUnpaid`, `unpaidTotalCents` |
| `CatalogueService` | Recherche et disponibilité | `search`, `libraries`, `categories`, `availability`, `availableAt` |
| `StatisticsService` | Indicateurs | `period`, `mostBorrowed`, `rotationByEdition`, `neverBorrowed`, `activityByLibrary` |
| `EditionImportService` | Import Open Library | `preview`, `findByIsbn`, `import`, `importMany` |
| `OpenLibraryClient` | Appel HTTP + erreurs | `lookup` |
| `OpenLibraryMapper` | Mapping JSON → DTO | `map`, `parseDate` |

`LoanRules` est un **objet-valeur immuable** (`final readonly`) qui transporte les règles effectives
d'une formule : plafond, durée de prêt, réservations, mise de côté, prolongations, pénalité, devise.
Cela évite de passer huit paramètres dans chaque service.

---

## 4. Transactions et concurrence

- Chaque cas d'usage mutant est enveloppé dans `wrapInTransaction()` : si une exception est levée,
  rien n'est partiellement écrit.
- Les points critiques prennent un **verrou pessimiste** (`LockMode::PESSIMISTIC_WRITE`) :
  - `CopyRepository::findAvailableForEditionAndLibrary(lock: true)` à l'approbation et à la
    réservation (`requireAvailableCopy`, `findAvailableCopy`) ;
  - `ReservationRepository::findNextWaiting(lock: true)` quand on sert la file.
- But : empêcher deux bibliothécaires d'affecter le même dernier exemplaire, ou deux réservations
  concurrentes de recevoir le même document.

```php
// Exemple de forme (LoanRequestService::approve)
$this->entityManager->wrapInTransaction(function (): void {
    $rules = $this->eligibilityService->assertCanBorrow($client);
    $copy  = $this->copyAvailabilityService->requireAvailableCopy($edition, $library, true);
    $copy->markReservedHold();
    $request->approve($librarian, $this->clock->now()->modify("+{$rules->reservationHoldDays} days"), $copy);
    $this->recordHistory($request, RequestStatus::APPROVED, $librarian);
    $this->entityManager->flush();
});
```

---

## 5. Protections portées par les entités

Les statuts ne sont modifiables que par des méthodes nommées qui vérifient la transition :

| Entité | Méthodes | Transition |
|---|---|---|
| `Copy` | `markLoaned`, `markReturned`, `markReservedHold`, `releaseHold`, `markInTransit`, `completeTransfer`, `markDamaged`, `markLost`, `markRetired` | Échoue avec `InvalidCopyTransitionException` si l'état n'est pas compatible. |
| `LoanRequest` | `approve`, `reject`, `markBorrowed`, `markReturned`, `markOverdue`, `cancel` | Table de transitions de la section 1 de `03-...`. |
| `Loan` | `markOverdue`, `markReturned`, `renew` | Actif → overdue/retour, prolongation interdite sur overdue. |
| `Reservation` | `markReady`, `fulfill`, `cancel`, `expire` | Seule une `waiting` devient `ready`, seule une `ready` est honorée/expirée. |
| `Transfer` | `approve`, `ship`, `receive`, `cancel` | Cycle ordonné. |
| `Penalty` | `markPaid`, `waive` | Settle et `settledAt`. |
| `Subscription` | `activate`, `expire`, `suspend`, `cancel`, `isCurrent` | Statut et validité. |

Les exceptions métier dédiées (`src/Exception/`) héritent de `BusinessRuleException` (ou
`\DomainException` selon le cas), ce qui permet aux contrôleurs d'attraper `\DomainException` et de
le transformer en flash d'erreur, sans exposer de détail technique.

---

## 6. Sécurité

### 6.1 Pare-feu (`config/packages/security.yaml`)

- Fournisseur : entité `User`, identifiant `email`.
- Hachage automatique des mots de passe.
- `form_login` avec CSRF, redirection par défaut vers `app_home`.
- `user_checker: App\Security\UserChecker` → refuse un compte `is_active = false`.
- `role_hierarchy: ROLE_ADMIN ⊃ ROLE_LIBRARIAN ⊃ ROLE_CLIENT`.

Contrôle d'accès :

| Préfixe | Rôles |
|---|---|
| `^/login`, `^/logout` | public |
| `^/admin/(user|subscription|setting)` | `ROLE_ADMIN` |
| `^/admin` | `ROLE_ADMIN`, `ROLE_LIBRARIAN` |
| `^/librarian` | `ROLE_LIBRARIAN`, `ROLE_ADMIN` |
| `^/client` | `ROLE_CLIENT`, `ROLE_LIBRARIAN`, `ROLE_ADMIN` |
| `^/profile` | `ROLE_USER` |

### 6.2 `UserChecker`

Refuse la connexion d'un compte désactivé avec un message dédié, avant toute authentification.

### 6.3 `LoginSuccessListener`

Écoute `LoginSuccessEvent` et met à jour `User.lastLoginAt`, pour l'affichage du profil et
l'historique.

### 6.4 Voters

Trois voters (`LoanRequestVoter`, `LoanVoter`, `ReservationVoter`) portent les règles fines
propriétaire / staff / statut, appelées par `denyAccessUnlessGranted()` dans les contrôleurs. Les
préfixes d'URL ne suffisent pas : un adhérent ne doit pas voir la demande d'un autre.

### 6.5 CSRF

Chaque `POST` vérifie un jeton nommé et lié à l'objet (`request_{id}`, `process_request_{id}`,
`return_loan_{id}`, `transfer_{id}`, `isbn_confirm`, etc.). Un jeton invalide affiche un flash
d'erreur et ne modifie rien.

---

## 7. Adaptateur Open Library (pattern Gateway)

```
EditionImportService  ──dépend de──▶  BookMetadataProvider (interface)
                                              ▲
                                              │ implémente
                                       OpenLibraryClient ──▶ OpenLibraryMapper ──▶ BookMetadata (DTO)
```

- L'interface `BookMetadataProvider` n'existe pas pour « faire joli » : elle permet une **doublure
  en mémoire** dans les tests (`tests/Support/InMemoryBookMetadataProvider.php`) et rend l'API
  remplaçable.
- `OpenLibraryClient` gère le HTTP : timeout 10 s, durée max 20 s, redirections, `User-Agent`,
  status 404 → `BookNotFoundException`, autre status hors 2xx → `MetadataProviderException`, JSON
  illisible → `MetadataProviderException`.
- `OpenLibraryMapper` transforme le JSON en DTO : titre, sous-titre, éditeur, date (tolérante),
  pages, langue (mapping des codes), couverture, sujets. Les champs absents restent `null`.
- `EditionImportService` porte le cas d'usage : aperçu, création de l'œuvre/édition/éditeur/
  contributeurs, exemplaires par site, refus des doublons d'ISBN, import par lot avec rapport.
- L'aperçu est **relu** à la confirmation : aucune valeur d'aperçu n'est reprise telle quelle du
  client. Open Library est une proposition, jamais une source de vérité.

---

## 8. Horloge injectable

Toutes les décisions dépendant du temps utilisent `Symfony\Component\Clock\ClockInterface` injecté
par le constructeur (`LoanPolicy`, `SettingsProvider`, `LoanRequestService`, `LoanService`,
`ReservationService`, commandes). Conséquence : les tests de retard et d'expiration sont
déterministes, sans dépendre de l'heure réelle.

---

## 9. Commandes et planification

| Commande | Service utilisé | Option |
|---|---|---|
| `app:loans:mark-overdue` | `LoanService::markOverdue` | `--dry-run` |
| `app:reservations:expire` | `ReservationService::expire` | `--dry-run` |
| `app:requests:expire-approvals` | `LoanRequestService::expireApproval` | `--dry-run` |

Elles sont idempotentes (la pénalité de retard n'est créée qu'une fois, l'expiration vérifie le
statut avant d'agir) et journalisent les actions système avec un acteur `null`.

Exemple de cron (documenté dans `INSTALL.md`) :

```cron
0  2 * * * php bin/console app:loans:mark-overdue
15 2 * * * php bin/console app:reservations:expire
30 2 * * * php bin/console app:requests:expire-approvals
```

---

## 10. Livraison Docker

Trois services (`docker-compose.yml`) :

| Service | Image | Rôle |
|---|---|---|
| `php` | construite depuis `docker/php/Dockerfile` (target `dev`) | PHP-FPM 8.3 + extensions (`pdo_mysql`, `intl`, `zip`, `mbstring`, `opcache`) |
| `nginx` | `nginxinc/nginx-unprivileged:1.27-alpine` | HTTP sur `127.0.0.1:8080`, FastCGI vers `php:9000` |
| `mysql` | `mysql:8.0` | Base `mediatheque`, exposée sur `127.0.0.1:3306` |

Points de durcissement :

- conteneurs `read_only` lorsque c'est possible, `cap_drop: ALL`, `no-new-privileges` ;
- `tmpfs` pour `/tmp` et les caches ;
- MySQL et Nginx publiés uniquement sur `127.0.0.1` ;
- `docker/php/docker-entrypoint.sh` crée `.env` depuis `.env.example` au premier démarrage ;
- `docker/mysql/init/01-test-database.sql` crée `mediatheque_test` au premier lancement.

`docker compose up -d --build` puis migrations et fixtures suffisent (voir `INSTALL.md`).

### 10.1 Profil `prod` et performance

`docker-compose.prod.yml` est un **override** de la pile dev, utilisé pour les tests de charge :

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
```

- image PHP cible `prod` (`APP_ENV=prod`, `APP_DEBUG=0`), distincte de l'image dev ;
- `docker/php/www.conf` : `pm.max_children = 20` (le défaut de l'image, 5, sature vers ~12 req/s),
  `pm.max_requests = 500` ;
- `docker/php/php-prod.ini` : opcache figé (`validate_timestamps = 0`), caches agrandis ;
- `docker/nginx/default.conf` : keepalive FastCGI, gzip, cache des fichiers statiques ;
- l'entrypoint exécute `cache:warmup --env=prod` au démarrage.

Ces réglages expliquent l'écart mesuré par k6 entre `dev` (p95 ~11 s) et `prod` (~300 ms sur le
scénario `load`). Le détail des scénarios et des résultats est dans `k6-test.md` et le fichier `07`.

### 10.2 Monitoring k6 — InfluxDB + Grafana

Le dossier `monitoring/` fournit une pile optionnelle :

```
k6 ──(InfluxDB line protocol)──▶ InfluxDB 1.8 ──(InfluxQL)──▶ Grafana
```

- `monitoring/docker-compose.yml` démarre InfluxDB (base `k6`, authentification désactivée en
  local) ;
- `monitoring/start-grafana.sh` lance Grafana avec le provisioning du dépôt ;
- le dashboard « k6 - Médiathèque » affiche VUs, requêtes/s, latences p50/p95/p99, erreurs, checks
  et réponses par statut ;
- lancement : `k6 run --out influxdb=http://127.0.0.1:8086/k6 k6/load-test.js`.

La sortie InfluxDB est dépréciée dans k6 v2 ; les résumés JSON de `k6/logs/` restent la référence.

---

## 11. Intégration continue

`.github/workflows/ci.yml` s'exécute sur les pushes et pull requests vers `main` et `develop` :

1. démarre un service MySQL 8 et crée `mediatheque_test` ;
2. copie `.env.example` vers `.env` ;
3. installe PHP 8.3 + extensions + Composer ;
4. `composer validate`, `lint:container`, `lint:twig`, `lint:yaml` ;
5. lance PHPUnit.

La CI reproduit donc l'environnement de production (MySQL 8) et empêche une régression d'atteindre
les branches principales. Les tests **k6 ne sont pas dans la CI** : ils demandent la pile démarrée
et sont lancés manuellement (voir `k6-test.md`).

---

## 12. Ordre de construction (ce qui a été fait, et pourquoi)

1. Squelette Symfony, Docker, base MySQL, migration initiale.
2. Modèle du domaine (catalogue, comptes, circulation) et fixtures de démonstration.
3. Back-office EasyAdmin pour rendre toutes les données consultables.
4. Services de circulation et protections d'état, avec tests de service.
5. Espaces adhérent et bibliothécaire (Twig), puis recherche et tableaux de bord.
6. Statistiques, sécurité par rôles et voters.
7. Import Open Library (DTO, interface, client, mapper, service, écrans) et tests.
8. Commandes planifiées, CI, `INSTALL.md`, durcissement Docker.
9. Tests de charge k6 (load/stress/spike), profil `prod`, réglages PHP-FPM/opcache/Nginx et
   monitoring InfluxDB + Grafana.

Cet ordre suit les niveaux du sujet et garantit qu'à chaque étape l'application reste démontrable :
le modèle et le back-office d'abord, les règles ensuite, le produit, puis l'ouverture externe et la
livraison.

---

## 13. Ce qui a été volontairement évité

Le MVP reste simple, sans sur-ingénierie :

- pas de CQRS, event sourcing, bus de messages ni architecture hexagonale complète ;
- pas de classe abstraite générique ni de factory pour tout ;
- une seule implémentation réelle de `BookMetadataProvider` + une doublure de test : l'interface
  sert donc vraiment ;
- pas d'héritage Doctrine pour les rôles : une table `User`, un champ `role` ;
- pas de framework front : Twig + CSS, ce qui réduit les dépendances et les points de panne ;
- pas d'API REST publique : seuls les endpoints JSON internes existent.
