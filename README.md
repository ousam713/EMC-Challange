# Médiathèque — Réseau de deux sites

Application de gestion d'un réseau de deux médiathèques, développée pour le **PFE Challenge EMC — Sujet 4**.

## État d'avancement

**Niveaux 1 à 5 terminés** : modèle de données, back-office, services métier testés, espaces adhérent et bibliothécaire, recherche, statistiques, import Open Library et livraison Docker documentée.

| Niveau | Sujet | État |
|---|---|---|
| 1 | Modéliser | Terminé |
| 2 | Faire respecter les règles | Terminé |
| 3 | En faire un produit | Terminé |
| 4 | Ouvrir sur Open Library | Terminé |
| 5 | Livrer avec Docker et `INSTALL.md` | Terminé |

## Stack

- PHP 8.3 / Symfony 7.4
- MySQL 8
- Doctrine ORM 3 + migrations
- Twig + EasyAdmin 5
- PHPUnit
- Docker Compose (PHP-FPM, Nginx, MySQL)

## Démarrage rapide

Procédure complète, dépannage et notes de sécurité : [`INSTALL.md`](INSTALL.md).

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec php php bin/console doctrine:fixtures:load --no-interaction
```

Ouvrir ensuite :

- Connexion : <http://127.0.0.1:8080/login>
- Espace adhérent : <http://127.0.0.1:8080/client/dashboard>
- Espace bibliothécaire : <http://127.0.0.1:8080/librarian/dashboard>
- Back-office : <http://127.0.0.1:8080/admin>

### Accès de démonstration (évaluation)

Comptes créés par les fixtures (`doctrine:fixtures:load`), mot de passe unique `password` :

| Rôle | Email | Mot de passe | Espace |
|---|---|---|---|
| Administrateur | `admin@mediatheque.test` | `password` | `/admin` |
| Bibliothécaire | `librarian1@mediatheque.test` | `password` | `/librarian/dashboard` |
| Adhérent | `client006@mediatheque.test` | `password` | `/client/dashboard` |

L'adhérent dispose de son espace personnel ; le back-office des comptes, formules et réglages reste réservé au rôle administrateur. Les comptes `client001` à `client005` sont volontairement désactivés : leur connexion est refusée pour illustrer la règle « adhésion active ».

> Identifiants de démonstration uniquement. En production, changez les mots de passe et ne versionnez jamais de secrets réels.

## Aperçu par rôle

| Administrateur (`/admin`) | Bibliothécaire (`/librarian/dashboard`) | Adhérent (`/client/dashboard`) |
|---|---|---|
| ![Tableau de bord administrateur](docs/screenshots/admin-dashboard.png) | ![Tableau de bord bibliothécaire](docs/screenshots/librarian-dashboard.png) | ![Tableau de bord adhérent](docs/screenshots/client-dashboard.png) |

## Ce qui fonctionne au niveau 1

- Catalogue : œuvres, éditions, exemplaires, auteurs, contributions, éditeurs, catégories et étiquettes.
- Comptes : utilisateurs avec rôles, formules d'abonnement et abonnements.
- Circulation consultable : demandes d'emprunt, prêts, réservations, pénalités et transferts.
- Réglages globaux (durée de prêt, plafond de prêts, mise de côté, pénalité par jour).
- Tableau de bord avec indicateurs clés.
- Connexion sécurisée et accès au back-office selon le rôle.
- Données de démonstration : 2 bibliothèques, 175 éditions, 608 exemplaires, 120 adhérents, 325 prêts, 455 demandes, 65 réservations, 25 pénalités et 15 transferts.

## Ce qui fonctionne aux niveaux 2 et 3

- Règles de prêt : compte actif, abonnement en cours, plafond de la formule, pénalité impayée, exemplaire disponible et absence de doublon.
- Demandes d'emprunt : création, approbation avec affectation d'un exemplaire, refus, annulation, remise et retour.
- Réservations : file FIFO par édition et bibliothèque, mise de côté de 5 jours, expiration et proposition au réservant suivant.
- Prolongations conditionnelles, pénalités de retard idempotentes, exemplaires perdus ou abîmés.
- Transferts entre les deux sites avec exclusion de la disponibilité pendant le transport.
- Espace adhérent : tableau de bord, catalogue et recherche, demande, réservation, historique et profil.
- Espace bibliothécaire : tableau de bord, demandes, prêts, réservations, transferts, catalogue et historique des adhérents.
- Statistiques : prêts, taux de retard, adhérents actifs, durée moyenne, rotation, documents les plus et jamais empruntés, activité par site.
- Commandes planifiées : `app:loans:mark-overdue`, `app:reservations:expire`, `app:requests:expire-approvals`.

## Ce qui fonctionne au niveau 4

- Récupération d'une notice Open Library à partir d'un ISBN (titre, sous-titre, auteurs, éditeur, date, pages, langue, sujets, couverture).
- Aperçu avant enregistrement : le bibliothécaire vérifie les données proposées puis confirme la création.
- Création de la fiche complète (œuvre, édition, éditeur, contributeurs) et des exemplaires par site, avec ISBN déjà présent signalé comme conflit.
- Import par lot : chaque ISBN est traité indépendamment et le rapport indique importé / introuvable / déjà présent / erreur, sans interrompre le lot.
- Aucune donnée du catalogue n'est écrasée : Open Library sert uniquement de proposition.

## Tests automatisés

La suite couvre les transitions d'entités, les calculs de prêt, les services métier sur MySQL, les parcours HTTP avec formulaires et CSRF, ainsi que les commandes planifiées.

| Fichier | Couverture |
|---|---|
| `tests/Unit/` | `LoanPolicy`, transitions d'état, client Open Library |
| `tests/Service/CirculationServiceTest.php` | plafonds, file de réservation, prolongations, transferts |
| `tests/Service/EditionImportServiceTest.php` | import ISBN, exemplaires par site, lot, doublons |
| `tests/Feature/AdherentJourneyTest.php` | demande → approbation → retrait → retour, retard |
| `tests/Feature/TransferJourneyTest.php` | transfert automatique, réception, annulation |
| `tests/Feature/PenaltyJourneyTest.php` | exemplaire perdu ou abîmé |
| `tests/Command/ExpirationCommandsTest.php` | commandes, `--dry-run`, idempotence |
| `tests/Controller/ClientBorrowingFlowTest.php` | parcours HTTP complet |
| `tests/Controller/IsbnImportControllerTest.php` | accès et formulaires d'import Open Library |
| `tests/Controller/AdminClientOnboardingTest.php` | création d'un client et de son abonnement dans EasyAdmin |

**État au 2026-12-01** : 64 tests et 239 assertions passent dans Docker et en CI. En CLI locale sans extension `intl`, le test EasyAdmin est ignoré car les champs de date requièrent `intl`.

L'intégration continue GitHub Actions (`.github/workflows/ci.yml`) rejoue les lints Symfony/Twig/YAML et PHPUnit sur MySQL 8 à chaque push ou pull request vers `main` et `develop`.

## Tests de charge et supervision

Des scénarios [k6](https://k6.io) couvrent la charge normale, le stress et les pics de trafic sur les parcours de lecture (catalogue, fiches, espaces adhérent et bibliothécaire). Les tests sont en lecture seule et donc rejouables.

```bash
k6 run k6/load-test.js
k6 run k6/stress-test.js
k6 run k6/spike-test.js
```

Les résultats se visualisent dans Grafana via InfluxDB : la stack (Docker Compose) et un dashboard prêt à l'emploi sont fournis dans `monitoring/`. Détails et commandes dans [`k6/README.md`](k6/README.md) et [`monitoring/README.md`](monitoring/README.md).

## Installation

L'application se lance intégralement avec Docker Compose (PHP-FPM, Nginx, MySQL 8). La procédure détaillée — prérequis, variables, tests, tâches planifiées, dépannage et sécurité — est décrite dans [`INSTALL.md`](INSTALL.md).

## Documentation

- [`INSTALL.md`](INSTALL.md) — installation Docker, exploitation et dépannage.
- [`docs/MODELE.md`](docs/MODELE.md) — diagramme ERD et choix de modélisation.
- [`docs/DECISIONS.md`](docs/DECISIONS.md) — journal daté des décisions et réponses aux questions du sujet.
- [`docs/USE_CASES.md`](docs/USE_CASES.md) — parcours de bout en bout, variantes et diagrammes d'état.
- [`docs/GitFlow.md`](docs/GitFlow.md) — organisation des branches et convention de commits.
- [`docs/QA_AUDIT.md`](docs/QA_AUDIT.md) — audit des performances et des parcours par rôle.
- [`tests/README.md`](tests/README.md) — organisation et exécution de la suite de tests.
- [`k6/README.md`](k6/README.md) — scénarios de charge, stress et pic avec k6.
- [`monitoring/README.md`](monitoring/README.md) — supervision InfluxDB + Grafana et dashboard.
- [`.github/workflows/ci.yml`](.github/workflows/ci.yml) — intégration continue GitHub Actions.

## Commandes utiles

```bash
# Vérifier le schéma
docker compose exec php php bin/console doctrine:schema:validate

# Recharger les données de démonstration
docker compose exec php php bin/console doctrine:fixtures:load --no-interaction

# Lister les routes
docker compose exec php php bin/console debug:router

# Créer la base de test (une fois)
docker compose exec mysql mysql -uroot -proot -e \
  "CREATE DATABASE IF NOT EXISTS mediatheque_test; GRANT ALL ON mediatheque_test.* TO 'app'@'%';"

# Lancer les tests dans Docker (recommandé, avec intl et MySQL)
docker compose exec -e APP_ENV=test php php bin/phpunit

# Lancer les tests en local (le test EasyAdmin est ignoré sans intl)
php bin/phpunit
```

## Tâches planifiées

```cron
0 2 * * * php bin/console app:loans:mark-overdue
15 2 * * * php bin/console app:reservations:expire
30 2 * * * php bin/console app:requests:expire-approvals
```

Chaque commande accepte `--dry-run` et peut être relancée sans créer de doublon.

## Convention de commits

Les commits suivent `type(scope): description` avec les types `feat`, `fix`, `refactor`, `test`, `docs`, `chore`, `ci`, `build` et les scopes `backend`, `frontend`, `database`, `devops`.
