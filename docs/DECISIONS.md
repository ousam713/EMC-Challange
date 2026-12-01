# Journal des décisions

Les décisions sont datées et conservées dans l'ordre chronologique. Une décision peut être revue plus tard ; elle n'est jamais supprimée.

## 2026-11-30 — Niveau 1 : modèle, migration, données de démonstration, back-office

### Décision 1 — Séparer œuvre, édition et exemplaire

**Décision.** Le catalogue utilise `Work` → `Edition` → `Copy`.

**Pourquoi.** Deux éditions d'un même roman ne sont pas le même objet : ISBN, éditeur, pagination, couverture et disponibilité diffèrent. Le prêt et la réservation ciblent l'édition ; l'exemplaire est l'objet physique réellement remis à l'adhérent.

**Conséquence.** Pas de `total_copies` sur l'édition : la disponibilité est calculée à partir des exemplaires `available`, par édition et par site.

### Décision 2 — Deux bibliothèques comme entités

**Décision.** Créer `Library` (`CENTRE`, `QUARTIER`) plutôt qu'un enum codé en dur.

**Pourquoi.** Le réseau peut grandir. Chaque exemplaire appartient à un site, et un prêt conserve le lieu de retrait et le lieu de retour. Les transferts et les statistiques par site deviennent naturels.

### Décision 3 — Un utilisateur, un rôle

**Décision.** Une seule entité `User` avec `role` (`UserRole::ADMIN`, `LIBRARIAN`, `CLIENT`).

**Pourquoi.** Les écrans et les filtres de l'ancienne application reposaient sur une table unique. Une hiérarchie d'entités aurait ajouté de la complexité sans bénéfice pour ce MVP. Les droits sont portés par les rôles Symfony (`ROLE_ADMIN`, `ROLE_LIBRARIAN`, `ROLE_CLIENT`).

### Décision 4 — Formules d'abonnement en données

**Décision.** `SubscriptionPlan` porte les règles configurables (prêts simultanés, durée, réservations, mise de côté, prolongations, cotisation). `Subscription` relie un adhérent à une formule.

**Pourquoi.** Le niveau 2 impose des règles différentes selon la formule. Les stocker en base évite des `if` par formule et permet à l'administrateur de les modifier sans redéploiement.

### Décision 5 — Historique des demandes append-only

**Décision.** `LoanRequest` garde un statut courant dénormalisé ; `LoanRequestStatusHistory` conserve toutes les transitions avec l'acteur et la date.

**Pourquoi.** Les listes ont besoin d'un statut rapide à requêter, tandis que l'audit exige l'historique complet. L'historique n'est jamais modifié, seulement complété.

### Décision 6 — Réservation sur l'édition, file FIFO

**Décision.** Une `Reservation` cible une édition et un site de retrait. La file est ordonnée par `reserved_at ASC, id ASC` et matérialisée par `queue_position`. Au retour d'un exemplaire, le premier `waiting` passe à `ready`, l'exemplaire passe à `reserved_hold` et `ready_until` fixe l'échéance de retrait.

**Pourquoi.** Réserver un exemplaire précis serait injuste et rigide : le premier adhérent en attente doit recevoir le prochain exemplaire rendu, quel qu'il soit.

### Décision 7 — Statuts protégés par les entités

**Décision.** Pas de setter public sur les statuts. Les transitions passent par des méthodes explicites : `Copy::markLoaned()`, `LoanRequest::approve()`, `Reservation::markReady()`, `Subscription::activate()`, etc.

**Pourquoi.** Une transition invalide doit échouer au plus près de la donnée, pas dans un contrôleur ou un template. Les services de niveau 2 pourront orchestrer ces méthodes dans une transaction.

### Décision 8 — Back-office EasyAdmin pour le niveau 1

**Décision.** Utiliser EasyAdmin pour gérer le catalogue, les comptes, les formules et consulter les objets de circulation. Les statuts ne sont pas éditables dans les formulaires ; ils évolueront via les services métier.

**Pourquoi.** Le niveau 1 demande un back-office pour les objets principaux. EasyAdmin fournit des écrans CRUD complets et cohérents en peu de temps, sans réinventer des formulaires. Les prêts et réservations restent en lecture/édition limitée pour ne pas contourner les règles du niveau 2.

### Décision 9 — Détails techniques

- **Doctrine ORM 3.8** : les index et contraintes d'unicité sont déclarés avec `#[ORM\Index]` et `#[ORM\UniqueConstraint]`, car `#[ORM\Table(indexes: ...)]` est déprécié et sans effet.
- **Mot réservé MySQL** : la colonne `condition` est renommée `item_condition` (le property PHP reste `condition`).
- **Horodatage** : les entités horodatables utilisent `#[ORM\HasLifecycleCallbacks]` avec `prePersist` / `preUpdate`.
- **Locale** : l'interface et le back-office sont en français (`fr`).
- **Sécurité** : connexion par formulaire sur l'entité `User`; `/admin` est réservé aux rôles `ROLE_ADMIN` et `ROLE_LIBRARIAN`; les comptes et les réglages sont réservés à `ROLE_ADMIN`.

## Réponses aux questions à trancher

### 1. Deux éditions d'un même roman sont-elles la même œuvre ?

Non. Elles partagent une `Work`, mais chacune est une `Edition` distincte avec son ISBN, son éditeur, sa pagination et sa couverture. Le prêt et la réservation ciblent l'édition.

### 2. Un adhérent peut-il réserver un document disponible uniquement dans l'autre site ?

Oui. La réservation porte sur l'édition et précise le site de retrait souhaité. Elle n'exige pas qu'un exemplaire soit déjà présent sur ce site : l'adhérent entre dans la file et sera servi au prochain retour.

La réservation **ne crée pas de transfert automatique**. C'est la **demande d'emprunt** qui crée un transfert lorsqu'un exemplaire est disponible uniquement dans l'autre site. Ce choix évite de déplacer un exemplaire pour une réservation qui peut être annulée ou expirée ; le transfert n'est déclenché que lorsqu'un adhérent est effectivement prêt à emprunter. Si le site de retrait ne possède aucun exemplaire, la réservation attend qu'un exemplaire y devienne disponible, par retour ou par transfert demandé par un bibliothécaire.

### 3. Combien de temps un document réservé reste-t-il mis de côté une fois revenu ?

**5 jours** par défaut (`ready_until = ready_at + 5 jours`). La durée est configurable par formule (`hold_days`) et par les réglages globaux (`reservation_hold_days`). À l'expiration, la réservation passe à `expired` et l'exemplaire est proposé au réservant suivant.

### 4. Comment représenter les auteurs multiples, les traducteurs, les illustrateurs ?

Avec `Author` et `EditionContribution`. Une contribution relie une édition à un auteur avec un `role` (`author`, `co_author`, `translator`, `illustrator`, `adapter`, `director`, `actor`, `narrator`) et une position d'affichage. La contrainte `(edition_id, author_id, role)` évite les doublons.

### 5. Que faire quand Open Library renvoie des données incomplètes ou différentes de celles du catalogue ?

Open Library est une **source de proposition**, jamais une source de vérité. Le bibliothécaire voit un aperçu des champs récupérés et confirme l'import ; le catalogue n'est jamais écrasé automatiquement. Concrètement : un ISBN inconnu renvoie « introuvable » et le bibliothécaire peut saisir la fiche manuellement ; les champs absents restent vides (aucune invention de pages ni de date) ; les dates sont analysées de façon tolérante (`1985`, `September 10, 1999`) avec repli sur l'année ; un échec de récupération d'un auteur n'annule pas la notice ; un ISBN déjà présent est signalé comme conflit et n'est pas dupliqué ; un import par lot traite chaque ISBN indépendamment et produit un rapport (importé, introuvable, déjà présent, erreur) sans interrompre le reste. Les sujets Open Library ne créent pas de catégories automatiquement.


## 2026-11-30 — Niveau 2 : décisions de règles métier

### Décision 10 — Charge active d'un adhérent

**Décision.** La charge active compte les prêts `active`/`overdue`, les demandes `approved` (exemplaire mis de côté) et les réservations `ready` (exemplaire prêt à retirer). Une demande `pending` et une réservation `waiting` ne consomment pas le plafond.

**Pourquoi.** Un exemplaire réservé mais non retiré reste indisponible pour les autres : il doit compter dans le plafond, sinon un adhérent peut immobiliser plus d'exemplaires que sa formule ne le permet.

### Décision 11 — Approbation d'une demande

**Décision.** L'approbation exige un exemplaire `available` au site demandé. Le service verrouille la ligne (`PESSIMISTIC_WRITE`), passe l'exemplaire à `reserved_hold`, l'affecte à la demande (`assigned_copy_id`) et fixe `pickup_expires_at = now + hold_days`. L'adhérent doit rester actif, abonné et sans pénalité impayée.

**Pourquoi.** Le verrou empêche deux bibliothécaires d'affecter le même dernier exemplaire. L'affectation explicite rend la remise et l'annulation fiables.

### Décision 12 — Prolongations

**Décision.** Une prolongation est refusée si le prêt n'est pas `active`, si la formule l'interdit, si `renewal_count >= max_renewals`, si une réservation `waiting` ou `ready` existe sur l'édition au site de retrait, ou si l'adhérent a une pénalité impayée. Sinon `due_at += renewal_days`, `renewal_count += 1` et une ligne `LoanRenewal` est créée.

**Pourquoi.** Le document doit revenir dès qu'un autre adhérent l'attend ; l'historique des prolongations reste auditable.

### Décision 13 — Pénalités de retard

**Décision.** Un prêt devient `overdue` lorsque `due_at < now`. Le nombre de jours de retard est arrondi au jour supérieur (`ceil`). La pénalité vaut `jours × penalty_per_late_day_cents` et n'est créée qu'une fois par prêt (`loan_id` + type `late`). Les pénalités perdu/abîmé sont saisies manuellement.

**Pourquoi.** L'arrondi supérieur est simple à expliquer au guichet et la contrainte d'idempotence permet de relancer la commande sans doublon.

### Décision 14 — File de réservation

**Décision.** La file est ordonnée par `reserved_at ASC, id ASC`. La position est recalculée après chaque insertion, annulation, expiration ou honoration. Au retour d'un exemplaire, le premier `waiting` passe à `ready`, l'exemplaire à `reserved_hold` et `ready_until = now + hold_days`. À l'expiration, l'exemplaire est proposé au suivant ou remis `available`.

**Pourquoi.** La file matérialisée donne une position lisible en interface tout en gardant l'ordre chronologique comme source de vérité.

### Décision 15 — Transferts et disponibilité

**Décision.** Un exemplaire avec un transfert `requested`, `approved` ou `in_transit` est exclu des requêtes de disponibilité. Il passe `in_transit` à l'expédition et `available` à la réception, dans la bibliothèque de destination.

**Pourquoi.** Un exemplaire en cours de transfert ne doit être ni prêté au site d'origine ni proposé au site d'arrivée avant réception.

### Décision 16 — Commandes planifiées

**Décision.** Trois commandes idempotentes et testables en `--dry-run` : `app:loans:mark-overdue`, `app:reservations:expire`, `app:requests:expire-approvals`. Les actions système utilisent un acteur `null` dans l'historique.

**Pourquoi.** Aucun identifiant utilisateur codé en dur ; les traitements peuvent être rejoués sans effet de bord.

### Décision 17 — Tests

**Décision.** La suite est organisée en quatre couches :

- **Unitaire** : transitions d'entités et calculs de `LoanPolicy`.
- **Service** : règles métier sur MySQL, via `DatabaseTestCase` et des transactions annulées après chaque test.
- **Fonctionnel HTTP** : connexion, formulaires, CSRF, redirections et parcours complets avec `WebDatabaseTestCase`, `KernelBrowser` et DomCrawler.
- **Commandes** : exécution de `app:loans:mark-overdue`, `app:reservations:expire` et `app:requests:expire-approvals` avec `CommandTester`, y compris `--dry-run` et idempotence.

La base de test est `mediatheque_test`, créée par `docker/mysql/init/01-test-database.sql` et par le workflow CI. Le suffixe `_test` est ajouté automatiquement par Doctrine en environnement `test`.

**État au 2026-12-01.** 49 tests et 178 assertions passent dans Docker et en CI. En CLI locale sans extension `intl`, le test de création d'un adhérent via EasyAdmin est ignoré, car les champs de date d'EasyAdmin exigent `intl`.

**Pourquoi.** Les règles critiques (plafond, file, prolongation, pénalité, transfert) sont vérifiées sur le même moteur que la production, et les parcours d'interface ne sont pas seulement testés au niveau des services.

## 2026-11-30 — Niveau 3 : décisions de produit

### Décision 18 — Interface volontairement simple

**Décision.** Les espaces adhérent et bibliothécaire utilisent un gabarit Twig commun en HTML simple et une feuille de style neutre (blanc, gris, bordures), sans Bootstrap ni AdminLTE. EasyAdmin reste le back-office des comptes, formules, réglages et catalogue.

**Pourquoi.** Le sujet valorise les règles et les tests ; une interface lisible et rapide à maintenir suffit, sans dépendance front supplémentaire.

### Décision 19 — Recherche

**Décision.** La recherche porte sur le titre de l'édition, le titre de l'œuvre, l'ISBN, l'auteur, l'éditeur, la catégorie et les étiquettes. Des filtres bibliothèque et catégorie sont disponibles ; la pagination est de 10 résultats pour l'adhérent et 20 pour le bibliothécaire.

**Pourquoi.** Corrige la limite du projet Laravel qui ne cherchait que par titre.

### Décision 20 — Statistiques

**Décision.** Les statistiques sont calculées sur une période et éventuellement un site : prêts, taux de retard, adhérents actifs, durée moyenne, taux de rotation, documents les plus empruntés, documents jamais empruntés et activité par site. Les exports `.xlsx` sont reportés.

**Pourquoi.** Les métriques du sujet sont couvertes sans ajouter une dépendance de génération de fichiers.

## 2026-11-30 — Corrections, CI et documentation

### Décision 21 — Abonnement créé explicitement par l'administrateur

**Décision.** La création d'un compte `ROLE_CLIENT` ne crée plus automatiquement un abonnement. L'administrateur doit créer l'abonnement dans `/admin/subscription/new`, en choisissant la formule et les dates.

**Historique.** Un premier correctif (`43e14f1`) avait ajouté la création automatique d'un abonnement `Découverte` actif. Il a été retiré par `3047454`, avec son test (`f3c6725`), après revue du comportement. L'historique Git conserve cet aller-retour, ce qui documente la décision.

**Pourquoi.** Un abonnement actif créé implicitement donne immédiatement le droit d'emprunter sans que l'administrateur ait choisi la formule, la date de début ou la date de fin. Pour un service payant, ce choix doit rester explicite et auditable. Un compte client sans abonnement reste utilisable pour se connecter et consulter le catalogue, mais les emprunts sont refusés par `SubscriptionExpiredException`.

### Décision 22 — Intégration continue GitHub Actions

**Décision.** Le workflow `.github/workflows/ci.yml` s'exécute sur les pushes et pull requests vers `main` et `develop`. Il démarre un service MySQL 8, installe les dépendances Composer, crée `mediatheque_test`, vérifie le conteneur Symfony, les templates Twig et les fichiers YAML, puis lance PHPUnit.

**Pourquoi.** Les règles métier et les parcours HTTP dépendent de MySQL et de la configuration Symfony. La CI rejoue ces vérifications sur une machine propre et empêche une régression d'atteindre `develop` ou `main`.

### Décision 23 — Cas d'utilisation documentés et testés de bout en bout

**Décision.** Le parcours « création d'un adhérent → demande → approbation → retrait → retour », ainsi que les réservations, transferts, prolongations et pénalités, sont décrits dans `docs/USE_CASES.md` et couverts par des tests dédiés :

- `AdherentJourneyTest` : parcours principal et pénalité de retard.
- `TransferJourneyTest` : transfert automatique, réception et règles d'annulation.
- `PenaltyJourneyTest` : exemplaire perdu ou abîmé.
- `ExpirationCommandsTest` : commandes planifiées, `--dry-run` et idempotence.
- `ClientBorrowingFlowTest` : parcours HTTP complet avec formulaires et CSRF.
- `AdminClientOnboardingTest` : création d'un client et de son abonnement dans EasyAdmin.

**Pourquoi.** Le sujet évalue à la fois les règles, les tests et l'historique. Relier chaque parcours documenté à un test nommé rend la couverture vérifiable et facilite la démonstration orale.

## Journal du 2026-11-30 — niveau 1

1. Choix du sujet 4 et lecture du cahier des charges.
2. Modélisation Work / Edition / Copy, deux bibliothèques, comptes et formules.
3. Ajout des entités de circulation : demandes, prêts, réservations, pénalités, transferts.
4. Migration initiale et correction du mot réservé MySQL `condition`.
5. Fixtures réalistes : 2 bibliothèques, 175 éditions, 608 exemplaires, 120 adhérents, 325 prêts, 455 demandes, 65 réservations et 25 pénalités.
6. Back-office EasyAdmin avec tableau de bord, CRUD catalogue/comptes et connexion par rôle.
7. Rédaction de `docs/MODELE.md` et de ce journal.

## Journal du 2026-11-30 — niveaux 2 et 3

1. Liaison des demandes et réservations aux exemplaires (`9e39fbd`).
2. Ajout des repositories et services de circulation (`a07cd54`).
3. Sécurité par rôles et voters, plus les trois commandes planifiées (`c5762fc`).
4. Tests des règles de circulation et de la file de réservation (`1f55452`).
5. Espace adhérent : catalogue, recherche, demandes, réservations, historique et profil (`a76af01`).
6. Espace bibliothécaire : demandes, prêts, réservations, transferts, catalogue et historique (`320ce27`).
7. Statistiques, protections de comptes et navigation avec le compte connecté (`af63b35`, `90eb4a1`).
8. Documentation des règles de niveaux 2 et 3 (`5be37e1`) et choix d'un compte de démonstration actif (`259ea1a`).

## Journal du 2026-11-30 — corrections, CI et décisions

1. Création automatique d'un abonnement pour les nouveaux clients (`43e14f1`), puis retrait après revue (`3047454`).
2. Tests d'accès au back-office des demandes (`274f05f`).
3. Fusion des pull requests #2, #3 et #4 dans `develop`, sans suppression des branches.
4. Ajout du workflow GitHub Actions (`68fcf0a`).
5. Ajout de `docs/USE_CASES.md` et des diagrammes d'état (`bed0cb8`).

## Journal du 2026-12-01 — tests de bout en bout

1. Extension du support de test HTTP pour réutiliser les fabriques de données (`WebDatabaseTestCase`).
2. Ajout des tests de parcours adhérent, transfert, pénalité et onboarding administrateur.
3. Ajout des tests des commandes planifiées, avec `--dry-run` et vérification d'idempotence.
4. Suite complète : 49 tests et 178 assertions dans Docker ; un test ignoré en CLI locale sans `intl`.

## 2026-12-01 — Niveau 4 : import Open Library

### Décision 24 — Open Library derrière une interface

**Décision.** Le client Open Library implémente `BookMetadataProvider` et renvoie un DTO typé `BookMetadata`. Un mapper sépare la lecture du JSON de la création des entités, et `EditionImportService` porte le cas d'usage d'import.

**Pourquoi.** Le test peut fournir une doublure en mémoire sans réseau, et l'API externe reste remplaçable sans toucher aux contrôleurs ni au modèle.

### Décision 25 — Aperçu puis confirmation

**Décision.** L'import à l'unité suit trois étapes : formulaire ISBN, aperçu des données proposées, puis confirmation. La confirmation relit Open Library avant de créer la fiche, afin qu'aucune valeur d'aperçu ne puisse être altérée côté client.

**Pourquoi.** Le sujet demande de gérer les données incomplètes ou différentes : le bibliothécaire garde le dernier mot et le catalogue reste la source de vérité.

### Décision 26 — Exemplaires et doublons

**Décision.** Le formulaire demande le nombre d'exemplaires par site ; le service crée les `Copy` correspondants avec un code d'inventaire déterministe. Un ISBN déjà présent au catalogue est refusé (conflit), y compris dans un lot.

**Pourquoi.** La fiche importée est immédiatement utilisable en circulation, et l'unicité ISBN est garantie de façon symétrique entre l'unité et le lot.

### Décision 27 — Lot robuste et rapport par ISBN

**Décision.** L'import par lot découpe la saisie (lignes, virgules, points-virgules), traite chaque ISBN isolément et renvoie un rapport `success`, `not_found`, `conflict` ou `error`. Une erreur n'interrompt jamais les ISBN suivants.

**Pourquoi.** Une notice manquante ou un doublon ne doit pas faire échouer tout un lot de saisie.

## Journal du 2026-12-01 — niveau 4

1. Ajout du DTO, de l'interface, du client HTTP et du mapper Open Library, avec exceptions dédiées.
2. Ajout de `EditionImportService` : aperçu, création de l'œuvre/édition/éditeur/contributeurs et exemplaires par site, refus des doublons.
3. Ajout de l'import par lot avec rapport détaillé par ISBN.
4. Ajout des écrans bibliothécaire (unitaire, aperçu, lot) et des liens depuis le catalogue.
5. Tests du client avec `MockHttpClient`, du service d'import et des accès/formulaires.
6. Suite complète : 64 tests et 228 assertions ; un test ignoré en CLI locale sans `intl`.

## 2026-12-01 — Niveau 5 : livraison Docker et installation

### Décision 28 — Docker Compose comme unique prérequis

**Décision.** La livraison fournit trois services (`nginx`, `php`, `mysql`) démarrés par `docker compose up`, sans installation locale de PHP, Composer ou MySQL.

**Pourquoi.** Le correcteur doit pouvoir lancer le projet sur une machine vierge en quelques commandes. L'environnement est identique au développement et à l'intégration continue (PHP 8.3, MySQL 8).

### Décision 29 — Conteneurs durcis et base non exposée publiquement

**Décision.** Les conteneurs s'exécutent en `read_only` lorsque c'est possible, avec `cap_drop: ALL`, `no-new-privileges` et des `tmpfs` pour les écritures temporaires. Nginx et MySQL ne sont publiés que sur `127.0.0.1`.

**Pourquoi.** La démonstration se fait en local ; exposer MySQL sur toutes les interfaces ou donner des privilèges inutiles n'apporte rien. Ces réglages réduisent la surface d'attaque sans gêner l'usage.

### Décision 30 — `INSTALL.md` comme source de vérité opérationnelle

**Décision.** Toute la procédure (prérequis, variables, migrations, fixtures, tests, tâches planifiées, dépannage) est centralisée dans `INSTALL.md`, et le `README.md` y renvoie.

**Pourquoi.** Le sujet demande explicitement un `INSTALL.md` ; un document unique évite la divergence entre plusieurs guides et documente aussi les cas d'erreur courants.

## Journal du 2026-12-01 — niveau 5

1. Vérification du démarrage complet de la pile Docker (Nginx, PHP-FPM, MySQL) et de l'accès aux espaces.
2. Rédaction de `INSTALL.md` : prérequis, démarrage, variables, accès, comptes, commandes, tests, planification, dépannage, sécurité.
3. Mise à jour du `README.md` (niveau 5 terminé, lien vers `INSTALL.md`, compte d'assertions).
4. Suite complète dans Docker : 64 tests et 239 assertions.

## 2026-12-01 — Hygiène des fichiers d'environnement

### Décision 31 — Ne plus versionner les fichiers d'environnement locaux

**Décision.** `.env` et `.env.dev` ne sont plus suivis par Git et sont ajoutés au `.gitignore`. Le modèle `.env.example` devient la référence à copier (`cp .env.example .env`). `.env.test` reste versionné car il ne contient que des valeurs de test.

**Pourquoi.** Un fichier d'environnement est propre à chaque machine et peut contenir des secrets. Garder un modèle explicite évite les fuites tout en conservant une installation reproductible.

**Conséquence.** Pour un nouveau clone, l'entrypoint Docker crée `.env` depuis `.env.example` au démarrage et `docker-compose.yml` injecte `APP_SECRET` et `DATABASE_URL`. La CI copie également `.env.example` vers `.env` avant les lints et les tests. Hors Docker, il faut créer `.env` à partir de `.env.example`.

## Journal du 2026-12-01 — hygiène des fichiers d'environnement

1. Retrait de `.env` et `.env.dev` de l'index Git, ajout au `.gitignore`.
2. `.env.example` complété : `APP_ENV`, `APP_SECRET`, `DATABASE_URL`, variables Docker.
3. Valeur par défaut `APP_SECRET` ajoutée dans `docker-compose.yml`.
4. `INSTALL.md` et `README.md` mis à jour (`cp .env.example .env`).
