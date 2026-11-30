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

**Décision.** Une `Reservation` cible une édition et un site de retrait. La file est ordonnée par `created_at ASC, id ASC` et matérialisée par `queue_position`. Au retour d'un exemplaire, le premier `waiting` passe à `ready`, l'exemplaire passe à `reserved_hold` et `ready_until` fixe l'échéance de retrait.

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

Oui. La réservation porte sur l'édition et précise le site de retrait souhaité. Si l'exemplaire n'est disponible que dans l'autre site, un transfert est créé (niveau 2) puis l'exemplaire devient disponible au site de retrait.

### 3. Combien de temps un document réservé reste-t-il mis de côté une fois revenu ?

**5 jours** par défaut (`ready_until = ready_at + 5 jours`). La durée est configurable par formule (`hold_days`) et par les réglages globaux (`reservation_hold_days`). À l'expiration, la réservation passe à `expired` et l'exemplaire est proposé au réservant suivant.

### 4. Comment représenter les auteurs multiples, les traducteurs, les illustrateurs ?

Avec `Author` et `EditionContribution`. Une contribution relie une édition à un auteur avec un `role` (`author`, `co_author`, `translator`, `illustrator`, `adapter`, `director`, `actor`, `narrator`) et une position d'affichage. La contrainte `(edition_id, author_id, role)` évite les doublons.

### 5. Que faire quand Open Library renvoie des données incomplètes ou différentes de celles du catalogue ?

Le niveau 4 appliquera une politique de fusion prudente : compléter uniquement les champs vides, ne jamais écraser une valeur saisie manuellement sans confirmation, et présenter les différences au bibliothécaire avant enregistrement. Les ISBN manquants ou invalides sont rejetés avec un message explicite. Cette décision sera détaillée au niveau 4.


## Niveau 2 — décisions de règles métier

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

**Décision.** Tests unitaires des transitions d'entités et de `LoanPolicy`, tests d'intégration des services sur une base MySQL dédiée `mediatheque_test`, et tests fonctionnels de sécurité/connexion. La base de test est créée par `docker/mysql/init/01-test-database.sql`.

**Pourquoi.** Les règles critiques (plafond, file, prolongation, pénalité, transfert) sont vérifiées sur le même moteur que la production.

## Niveau 3 — décisions de produit

### Décision 18 — Interface volontairement simple

**Décision.** Les espaces adhérent et bibliothécaire utilisent un gabarit Twig commun en HTML simple et une feuille de style neutre (blanc, gris, bordures), sans Bootstrap ni AdminLTE. EasyAdmin reste le back-office des comptes, formules, réglages et catalogue.

**Pourquoi.** Le sujet valorise les règles et les tests ; une interface lisible et rapide à maintenir suffit, sans dépendance front supplémentaire.

### Décision 19 — Recherche

**Décision.** La recherche porte sur le titre de l'édition, le titre de l'œuvre, l'ISBN, l'auteur, l'éditeur, la catégorie et les étiquettes. Des filtres bibliothèque et catégorie sont disponibles ; la pagination est de 10 résultats pour l'adhérent et 20 pour le bibliothécaire.

**Pourquoi.** Corrige la limite du projet Laravel qui ne cherchait que par titre.

### Décision 20 — Statistiques

**Décision.** Les statistiques sont calculées sur une période et éventuellement un site : prêts, taux de retard, adhérents actifs, durée moyenne, taux de rotation, documents les plus empruntés, documents jamais empruntés et activité par site. Les exports `.xlsx` sont reportés.

**Pourquoi.** Les métriques du sujet sont couvertes sans ajouter une dépendance de génération de fichiers.

## Journal du 2026-11-30

1. Choix du sujet 4 et lecture du cahier des charges.
2. Modélisation Work / Edition / Copy, deux bibliothèques, comptes et formules.
3. Ajout des entités de circulation : demandes, prêts, réservations, pénalités, transferts.
4. Migration initiale et correction du mot réservé MySQL `condition`.
5. Fixtures réalistes : 2 bibliothèques, 175 éditions, 608 exemplaires, 120 adhérents, 325 prêts, 455 demandes, 65 réservations et 25 pénalités.
6. Back-office EasyAdmin avec tableau de bord, CRUD catalogue/comptes et connexion par rôle.
7. Rédaction de `docs/MODELE.md` et de ce journal.
