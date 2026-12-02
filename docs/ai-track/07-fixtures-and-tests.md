# 07 — Données de démonstration et tests

## 1. Objectif

Le sujet demande des **données de démonstration réalistes** (quelques centaines de documents,
adhérents, prêts en cours et passés) et des **tests automatisés** sur les règles. Ce fichier décrit
les deux, ainsi que la recette manuelle. La tenue en charge est couverte séparément par des
scénarios **k6** (section 3.8).

---

## 2. Données de démonstration

### 2.1 Classe unique et ordre de chargement

Tout est produit par `src/DataFixtures/AppFixtures.php`, avec un **seed Faker fixe**
(`$this->faker->seed(20261130)`) : les données sont stables d'un chargement à l'autre.

Ordre de `load()` :

1. bibliothèques (`CENTRE`, `QUARTIER`) ;
2. formules (`Découverte`, `Standard`, `Famille`, `Étudiant`) ;
3. réglages globaux (`Setting`) ;
4. utilisateurs (admin, bibliothécaires, adhérents) ;
5. abonnements (un par adhérent, parfois un ancien abonnement expiré) ;
6. référentiels : auteurs, éditeurs, catégories, étiquettes ;
7. œuvres + éditions + contributions + catégories/étiquettes ;
8. exemplaires répartis entre les deux sites ;
9. prêts en cours ;
10. prêts passés ;
11. demandes isolées (rejetées, annulées, en attente, approuvées) ;
12. réservations (file, prêtes, expirées, honorées, annulées) ;
13. pénalités ;
14. transferts ;
15. marquage d'exemplaires spéciaux (abîmés, perdus, retirés).

### 2.2 Volumes observés

| Élément | Volume |
|---|---|
| Bibliothèques | 2 (`CENTRE`, `QUARTIER`) |
| Formules | 4 |
| Utilisateurs | 1 admin + 3 bibliothécaires + 120 adhérents (dont 5 inactifs) |
| Abonnements | 1 par adhérent + ~20 % d'anciens expirés |
| Œuvres | 120 |
| Éditions | ≈ 175 (1 à 2 par œuvre) |
| Exemplaires | ≈ 608 (2 à 5 par édition, répartis entre les deux sites) |
| Prêts | ≈ 325 (en cours et passés) |
| Demandes | ≈ 455 (tous statuts) |
| Réservations | ≈ 65 (waiting, ready, expired, fulfilled, cancelled) |
| Pénalités | 25 (late, lost, damaged ; certaines payées/graciées) |
| Transferts | 15 (requested, approved, in_transit, received) |

Les chiffres exacts peuvent varier légèrement selon la génération Faker ; ils restent dans ces
ordres de grandeur et suffisent pour les statistiques.

### 2.3 Répartition pensée pour la démo

- Chaque édition a des exemplaires sur un seul site ou sur les deux ; quelques exemplaires sont
  `damaged`, `lost` ou `retired`.
- Des éditions n'ont **aucun prêt** : elles alimentent « documents jamais empruntés ».
- Les prêts en cours ont des échéances passées et futures : certains sont **en retard** (donc
  pénalisables).
- Des files de réservation existent sur plusieurs éditions, avec des positions 1..n, une réservation
  `ready` et des réservations expirées.
- Un transfert `in_transit` illustre l'indisponibilité pendant le transport.
- Cinq adhérents sont désactivés pour illustrer le refus de connexion et d'emprunt.
- Les abonnements couvrent les quatre statuts (`active`, `expired`, `suspended`, `cancelled`) et
  les quatre formules.

### 2.4 Comptes de démonstration

Mot de passe identique pour tous : `password`.

| Rôle | Email |
|---|---|
| Administrateur | `admin@mediatheque.test` |
| Bibliothécaire | `librarian1@mediatheque.test` |
| Bibliothécaire | `librarian2@mediatheque.test` |
| Bibliothécaire | `librarian3@mediatheque.test` |
| Adhérent actif | `client006@mediatheque.test` (ou `clientNNN@mediatheque.test`) |

`client001` à `client005` sont inactifs : leur connexion est refusée.

### 2.5 Charger les données

```bash
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec php php bin/console doctrine:fixtures:load --no-interaction
```

`doctrine:fixtures:load` purge la base avant de recharger : c'est une remise à zéro de la démo.

---

## 3. Stratégie de test

PHPUnit 12, base MySQL 8 (`mediatheque_test`), cinq couches complémentaires (unitaire, service,
fonctionnelle, HTTP, commandes). Les tests de charge k6 s'ajoutent à cette pyramide (section 3.8)
mais ne remplacent pas les tests de règles.

### 3.1 Infrastructure

| Fichier | Rôle |
|---|---|
| `tests/Support/DatabaseTestCase.php` | `KernelTestCase` qui crée le schéma une fois, ouvre une transaction par test et la **rollback** dans `tearDown` (isolation), vide l'EntityManager. |
| `tests/Support/WebDatabaseTestCase.php` | `WebTestCase` + `KernelBrowser`, recrée le schéma, `disableReboot` pour garder le même conteneur, ferme l'EntityManager. |
| `tests/Support/CreatesDomainData.php` | Fabriques : `createLibrary`, `createDomainUser`, `createSubscribedClient`, `createPlan`, `createSubscription`, `createSetting`, `createEditionWithCopy`. |
| `tests/Support/InMemoryBookMetadataProvider.php` | Doublure de `BookMetadataProvider` pour tester l'import sans réseau. |

### 3.2 Couche unitaire — `tests/Unit/`

| Fichier | Ce qui est vérifié |
|---|---|
| `EntityTransitionsTest.php` | Transitions de `Copy`, `LoanRequest`, `Reservation`, `Loan`, `Subscription` ; refus des transitions invalides (ex. prêt rendu deux fois, réservation non prête qui expire, prêt en retard non prolongeable). |
| `LoanPolicyTest.php` | `dueAt = borrowedAt + loanDays`, `daysLate` arrondi au supérieur, montant de pénalité, `renewalDueAt`. |
| `OpenLibraryClientTest.php` | Mapping d'une notice complète, 404 → introuvable, champs absents → `null`, échec d'un auteur sans casser la notice, JSON invalide → exception, ISBN vide rejeté sans appel. |

### 3.3 Couche service — `tests/Service/`

`CirculationServiceTest.php` (MySQL, transaction annulée) couvre les règles de circulation :

- demande + approbation affecte un exemplaire tenu ;
- approbation impossible si l'exemplaire a disparu ;
- adhérent inactif / sans abonnement → refus ;
- plafond de prêts ;
- doublon de demande ;
- le retour sert le premier réservant ;
- prolongation bloquée par une réservation, sinon échéance étendue ;
- pénalité de retard idempotente ;
- annulation d'une demande approuvée libère l'exemplaire ;
- positions FIFO conservées ;
- réservation `ready` expirée → exemplaire proposé au suivant ;
- transfert bloque la disponibilité jusqu'à réception ;
- statistiques (rotation, plus empruntés) ;
- pénalité impayée bloque une nouvelle demande ;
- réservation `ready` convertie en prêt.

`EditionImportServiceTest.php` :

- import crée œuvre/édition/éditeur/contributeurs/exemplaires ;
- ISBN déjà présent refusé ;
- import par lot continue après un échec ;
- ISBN existant signalé `conflict`.

### 3.4 Couche fonctionnelle (parcours) — `tests/Feature/`

| Fichier | Parcours |
|---|---|
| `AdherentJourneyTest.php` | demande → approbation → retrait → retour ; retour tardif → une seule pénalité. |
| `TransferJourneyTest.php` | transfert automatique quand l'exemplaire n'est que dans l'autre site ; approbation après réception ; transfert non annulable après expédition. |
| `PenaltyJourneyTest.php` | exemplaire perdu / abîmé → prêt clôturé, exemplaire hors disponibilité, pénalité créée. |

### 3.5 Couche HTTP — `tests/Controller/`

| Fichier | Parcours |
|---|---|
| `SecurityAndAccessTest.php` | visiteur redirigé vers `/login` ; compte inactif refusé ; adhérent bloqué sur `/librarian` ; bibliothécaire traite les demandes mais pas `/admin/users` ; bibliothécaire et admin accèdent au back-office des demandes. |
| `ClientBorrowingFlowTest.php` | parcours complet via formulaires HTTP (connexion, demande, approbation, retrait, retour). |
| `IsbnImportControllerTest.php` | visiteur redirigé ; adhérent interdit ; bibliothécaire voit les deux formulaires ; aperçu et lot refusent un jeton CSRF manquant. |
| `AdminClientOnboardingTest.php` | création d'un client puis de son abonnement dans EasyAdmin. |

### 3.6 Couche commandes — `tests/Command/`

`ExpirationCommandsTest.php` :

- `app:loans:mark-overdue` en `--dry-run` puis exécution réelle, et **idempotence** ;
- `app:requests:expire-approvals` libère l'exemplaire ;
- `app:reservations:expire` propose l'exemplaire au suivant.

### 3.7 Matrice règles ↔ tests

| Règle | Test(s) |
|---|---|
| Plafond de prêts | `CirculationServiceTest::testLoanLimitIsEnforced` |
| Abonnement obligatoire | `...::testClientWithoutSubscriptionCannotRequest` |
| Compte actif | `...::testInactiveClientCannotRequest`, `SecurityAndAccessTest::testInactiveUserCannotLogIn` |
| Pénalité impayée bloquante | `...::testUnpaidPenaltyBlocksNewRequest` |
| Doublon | `...::testDuplicateRequestIsRefused` |
| Approbation avec exemplaire | `...::testRequestAndApprovalAssignsHeldCopy`, `...::testApprovalFailsWhenCopyDisappeared` |
| `dueAt` | `LoanPolicyTest::testDueDateIsBorrowedAtPlusPlanDays` |
| File FIFO / retour | `...::testReturnOffersCopyToFirstWaitingReservation`, `...::testReservationQueueKeepsFifoPositions` |
| Expiration `ready` | `...::testExpiredReadyReservationOffersCopyToNextWaiter`, `ExpirationCommandsTest` |
| Prolongation | `...::testRenewalIsBlockedByWaitingReservation`, `...::testRenewalExtendsDueDate` |
| Pénalité idempotente | `...::testOverduePenaltyIsIdempotent`, `ExpirationCommandsTest::testMarkOverdueIsDryRunnableAndIdempotent` |
| Annulation libère l'exemplaire | `...::testCancelApprovedRequestReleasesCopy` |
| Transfert | `...::testTransferBlocksAvailabilityUntilReceived`, `TransferJourneyTest` |
| Perdu / abîmé | `PenaltyJourneyTest` |
| Réservation honorée | `...::testReadyReservationCanBeConvertedToLoan` |
| Import Open Library | `OpenLibraryClientTest`, `EditionImportServiceTest`, `IsbnImportControllerTest` |
| Statistiques | `...::testStatisticsCountRotationAndMostBorrowed` |
| Accès par rôle | `SecurityAndAccessTest` |

### 3.8 Tests de charge — k6

La performance n'est pas vérifiée par PHPUnit mais par trois scénarios [k6](https://k6.io), en
**lecture seule** (connexion, catalogue, fiches, tableaux de bord, autocomplétion) : aucune donnée
métier n'est créée, donc les exécutions sont rejouables.

| Script | Profil | Objectif |
|---|---|---|
| `k6/load-test.js` | modèle ouvert : 8 it/s anonymes, 3 it/s adhérents, 1 it/s bibliothécaires | trafic attendu ; seuils erreurs < 1 %, p95 < 1 s, p99 < 2 s, checks > 99 %. |
| `k6/stress-test.js` | modèle fermé : paliers 50 → 100 → 200 VUs | monter jusqu'au point de rupture ; seuils assouplis (erreurs < 10 %, p95 < 3 s). |
| `k6/spike-test.js` | 5 → 150 VUs en 5 s, maintien 1 min | vérifier la reprise après un pic. |

Points techniques utiles à citer :

- les parcours sont répartis entre anonyme, adhérent et bibliothécaire (`k6/lib/journeys.js`,
  routage `__VU % 10`) ;
- les cookies de session sont capturés après `POST /login` puis réappliqués à chaque itération
  (`k6/lib/auth.js`), sinon les pages protégées répondent `302` vers `/login` ;
- le `POST /login` envoie `Origin`/`Referer` pour satisfaire la protection CSRF « same-origin » ;
- les mesures de référence sont faites en profil `prod` (`docker-compose.prod.yml`), car le mode
  `dev` gonfle les latences (p95 ~11 s contre ~300 ms en `prod`) ;
- chaque exécution écrit un résumé dans `k6/logs/<scénario>.summary.json` ; les journaux
  `before`/`after` sont conservés.

Résultats de référence (machine 4 vCPU, ~7,6 Gio de RAM) :

| Scénario | `checks` avant → après | `http_req_failed` avant → après | p95 avant → après |
|---|---|---|---|
| load | 35,51 % → **100 %** | 0 % → **0 %** | 11,14 s → **295 ms** |
| stress | 66,25 % → **98,79 %** | 0 % → 2,18 % | 13,46 s → **949 ms** |
| spike | 68,06 % → **98,76 %** | 0 % → 3,11 % | 16,99 s → **1,249 s** |

Les actions de réglage (PHP-FPM `pm.max_children = 20`, opcache figé, keepalive/gzip Nginx) et le
détail complet sont dans `k6-test.md`. Le monitoring InfluxDB + Grafana est optionnel
(`monitoring/README.md`).

---

## 4. Lancer les tests

Dans Docker (recommandé, avec `intl` et MySQL) :

```bash
docker compose exec -e APP_ENV=test php php bin/phpunit
```

En local (sans Docker) :

```bash
php bin/phpunit
```

La base `mediatheque_test` est créée par `docker/mysql/init/01-test-database.sql` et par la CI.

### État attendu

| Contexte | Résultat |
|---|---|
| Docker / CI | **64 tests, 239 assertions**, verts |
| CLI locale sans extension `intl` | le test de création EasyAdmin est ignoré (les champs de date EasyAdmin exigent `intl`), le reste passe |

Lints associés :

```bash
php bin/console lint:container
php bin/console lint:twig templates
php bin/console lint:yaml config
composer validate --no-check-publish
```

Tests de charge (application démarrée et fixtures chargées, idéalement en profil `prod`) :

```bash
k6 run k6/load-test.js
k6 run k6/stress-test.js
k6 run k6/spike-test.js
```

---

## 5. Intégration continue

`.github/workflows/ci.yml` (push et PR vers `main`/`develop`) :

1. service MySQL 8 avec healthcheck ;
2. `cp .env.example .env` ;
3. PHP 8.3 + extensions (`ctype`, `iconv`, `intl`, `mbstring`, `pdo_mysql`, `zip`) ;
4. `composer validate` puis `composer install` ;
5. création de `mediatheque_test` et des droits ;
6. `lint:container`, `lint:twig`, `lint:yaml` ;
7. `php bin/phpunit`.

La CI reproduit donc MySQL 8 comme en production et bloque une régression sur les branches
principales. Les tests **k6 ne sont pas exécutés en CI** : ils demandent l'application démarrée, les
fixtures chargées et une machine dédiée pour des chiffres stables ; ils restent une vérification
manuelle documentée.

---

## 6. Recette manuelle (démonstration en entretien)

1. Connexion en admin → `/admin` → créer un adhérent → créer son abonnement.
2. Connexion en adhérent (`client006`) → catalogue → filtrer par site → ouvrir une fiche.
3. Demander un emprunt ; vérifier la demande `pending` ; l'annuler ; recommencer.
4. Connexion en bibliothécaire → demandes → approuver (exemplaire mis de côté + échéance).
5. Enregistrer le retrait ; vérifier le prêt et l'échéance calculée.
6. Enregistrer le retour ; vérifier que l'exemplaire redevient disponible.
7. Réserver une édition indisponible ; rendre un exemplaire ; vérifier que le premier réservant
   passe `ready`, puis honorer la réservation.
8. Tenter une prolongation avec une réservation en attente → refus ; sans réservation → accepté.
9. Lancer `app:loans:mark-overdue` (éventuellement `--dry-run`) → statut `overdue` + pénalité.
10. Déclarer un exemplaire perdu → prêt clôturé, pénalité, disponibilité en baisse.
11. Créer un transfert, l'approuver, l'expédier, le réceptionner → exemplaire disponible à
    destination et réservation suivante proposée.
12. Importer une édition par ISBN (aperçu puis confirmation) ; tester un ISBN inconnu et un
    doublon ; importer un lot mixte → rapport par ISBN.
13. Consulter `/admin/statistics` avec et sans filtre de site.
14. Vérifier qu'un compte désactivé ne peut pas se connecter.
15. Relancer la pile avec `docker-compose.prod.yml`, charger les fixtures, lancer
    `k6 run k6/load-test.js` et vérifier les seuils (checks > 99 %, erreurs < 1 %).
16. `docker compose up` + `INSTALL.md` sur une machine vierge.

---

## 7. Ce que la suite ne couvre pas (assumé)

- Pas de test navigateur (pas de Selenium/Playwright).
- Les tests de charge k6 sont en **lecture seule** : ils ne couvrent pas les écritures concurrentes
  (deux approbations simultanées du dernier exemplaire, par exemple).
- Pas de test d'export Excel (fonctionnalité reportée).
- Pas de test de l'interface EasyAdmin au-delà de l'onboarding d'un adhérent.
- La couverture vise les **règles** et les **parcours critiques**, pas le rendu visuel.
