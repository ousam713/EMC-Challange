# 02 — Modèle de données

Le modèle complet et son ERD détaillé sont dans `docs/MODELE.md`. Ce fichier présente le modèle
**tel qu'implémenté** et explique les choix qui se défendent à l'oral. Les noms de colonnes sont en
`snake_case` (stratégie de nommage Doctrine), les propriétés PHP en `camelCase`.

---

## 1. Principe de modélisation : Œuvre → Édition → Exemplaire

Le sujet demande explicitement si deux éditions d'un même roman sont la même œuvre. La réponse est
**non** :

```
Work « Les Misérables »
  ├── Edition 1 : ISBN 978-..., éditeur A, 1985, 1462 p.
  │     ├── Copy CENTRE-000123 (disponible)
  │     └── Copy QUARTIER-000045 (emprunté)
  └── Edition 2 : ISBN 978-..., éditeur B, 2010, version abrégée
        └── Copy CENTRE-000124 (disponible)
```

- L'**œuvre** (`Work`) est le titre abstrait ; elle regroupe les éditions.
- L'**édition** (`Edition`) est la variante publiée : ISBN, éditeur, couverture, pagination,
  langue, format. C'est elle que visent le prêt et la réservation.
- L'**exemplaire** (`Copy`) est l'objet physique, rattaché à un site, avec un code d'inventaire et
  un état.

Conséquence directe : `Edition` **ne porte pas** de `totalCopies`. La disponibilité se calcule à
partir des `Copy` de statut `available`.

---

## 2. Diagramme des relations (condensé)

```mermaid
erDiagram
    LIBRARY ||--o{ COPY : possede
    LIBRARY ||--o{ LOAN : retrait_retour
    LIBRARY ||--o{ LOAN_REQUEST : site_demande
    LIBRARY ||--o{ RESERVATION : site_retrait
    LIBRARY ||--o{ TRANSFER : depuis_vers

    WORK ||--o{ EDITION : a
    PUBLISHER ||--o{ EDITION : publie
    EDITION ||--o{ COPY : exemplaires
    EDITION ||--o{ EDITION_CONTRIBUTION : credits
    AUTHOR ||--o{ EDITION_CONTRIBUTION : contribue
    EDITION }o--o{ CATEGORY : classée
    EDITION }o--o{ TAG : etiquetee

    USER ||--o{ SUBSCRIPTION : souscrit
    SUBSCRIPTION_PLAN ||--o{ SUBSCRIPTION : definit
    USER ||--o{ LOAN_REQUEST : demande
    USER ||--o{ LOAN : emprunte
    USER ||--o{ RESERVATION : reserve
    USER ||--o{ PENALTY : doit

    LOAN_REQUEST ||--o{ LOAN_REQUEST_STATUS_HISTORY : historise
    LOAN_REQUEST ||--o| LOAN : aboutit_a
    LOAN_REQUEST ||--o| COPY : exemplaire_affecte
    COPY ||--o{ LOAN : est_prete
    COPY ||--o{ TRANSFER : circule
    LOAN ||--o{ LOAN_RENEWAL : prolonge
    LOAN ||--o{ PENALTY : genere
    RESERVATION ||--o| COPY : exemplaire_retire
    RESERVATION ||--o| LOAN : honoree_par
```

---

## 3. Entités du catalogue

### 3.1 `Work` — œuvre

| Colonne | Type | Contrainte |
|---|---|---|
| `id` | int | PK |
| `title` | varchar(255) | non nul |
| `original_title` | varchar(255) | nullable |
| `description` | text | nullable |
| `language` | varchar(8) | nullable (ISO 639-1) |
| `first_publication_year` | int | nullable |
| `created_at`, `updated_at` | datetime | horodatage |

Relation : `Work` 1—N `Edition`.

### 3.2 `Edition` — édition

| Colonne | Type | Contrainte |
|---|---|---|
| `id` | int | PK |
| `work_id` | FK `work` | non nul, `ON DELETE CASCADE` |
| `isbn` | varchar(20) | **unique**, nullable |
| `title` | varchar(255) | non nul |
| `subtitle` | varchar(255) | nullable |
| `description` | text | nullable |
| `publication_date` | date | nullable |
| `number_of_pages` | int | nullable |
| `cover_url` | varchar(500) | nullable |
| `language` | varchar(8) | nullable |
| `format` | varchar(20) | enum `EditionFormat` |
| `publisher_id` | FK `publisher` | nullable, `ON DELETE SET NULL` |
| `created_at`, `updated_at` | datetime | horodatage |

Relations : N—1 `Work`, N—1 `Publisher` ; 1—N `Copy` ; N—N `Category` (`edition_category`) ;
N—N `Tag` (`edition_tag`) ; 1—N `EditionContribution`.

> L'ISBN est nullable pour permettre les DVD ou notices incomplètes, mais lorsqu'il est présent il
> est unique : c'est la clé d'identité utilisée par l'import Open Library.

### 3.3 `Copy` — exemplaire

| Colonne | Type | Contrainte |
|---|---|---|
| `id` | int | PK |
| `edition_id` | FK `edition` | non nul, `ON DELETE CASCADE` |
| `library_id` | FK `library` | non nul, `ON DELETE RESTRICT` |
| `inventory_code` | varchar(64) | **unique**, non nul |
| `status` | varchar(20) | enum `CopyStatus`, défaut `available` |
| `item_condition` | varchar(20) | enum `CopyCondition`, défaut `good` |
| `shelf_location` | varchar(64) | nullable |
| `acquired_at` | date | nullable |
| `notes` | text | nullable |
| `created_at`, `updated_at` | datetime | horodatage |

- La colonne s'appelle `item_condition` parce que `condition` est un mot réservé MySQL ; la
  propriété PHP reste `$condition`.
- Un exemplaire ne peut pas être supprimé tant qu'une bibliothèque, un prêt ou un transfert le
  référence (`RESTRICT`), ce qui protège l'historique.

### 3.4 `EditionContribution` — crédits

| Colonne | Type | Contrainte |
|---|---|---|
| `id` | int | PK |
| `edition_id` | FK `edition` | non nul, cascade |
| `author_id` | FK `author` | non nul, cascade |
| `role` | varchar(30) | enum `ContributionRole` |
| `position` | int | défaut 0 (ordre d'affichage) |

Contrainte d'unicité : `(edition_id, author_id, role)` → un même auteur ne peut pas être crédité
deux fois dans le même rôle sur une édition.

### 3.5 `Author`, `Publisher`, `Category`, `Tag`

| Entité | Champs |
|---|---|
| `Author` | `id`, `name` (varchar 180, unique), `sort_name` (nullable) |
| `Publisher` | `id`, `name` (varchar 180, unique) |
| `Category` | `id`, `label` (varchar 120, unique), `description` (nullable) |
| `Tag` | `id`, `label` (varchar 80, unique) |

Toutes portent `created_at` / `updated_at`.

---

## 4. Comptes et abonnements

### 4.1 `User`

| Colonne | Type | Contrainte |
|---|---|---|
| `id` | int | PK |
| `first_name` | varchar(100) | non nul |
| `last_name` | varchar(100) | non nul |
| `email` | varchar(180) | **unique**, non nul, minuscules |
| `password` | varchar(255) | non nul (haché) |
| `role` | varchar(20) | enum `UserRole` |
| `is_active` | bool | défaut true |
| `last_login_at` | datetime | nullable, mis à jour à la connexion |
| `email_verified_at` | datetime | nullable |
| `avatar` | varchar(255) | nullable |
| `created_at`, `updated_at` | datetime | horodatage |

`User` implémente `UserInterface` et `PasswordAuthenticatedUserInterface`. `getRoles()` dérive les
rôles Symfony du champ `role` ; il n'y a **pas** d'héritage Doctrine (une seule table, un
discriminant), pour garder l'administration simple.

### 4.2 `SubscriptionPlan` — formule

| Colonne | Type | Défaut |
|---|---|---|
| `id` | int | PK |
| `name` | varchar(100) | unique |
| `max_loans` | int | 1 |
| `loan_days` | int | 8 |
| `max_reservations` | int | 2 |
| `hold_days` | int | 5 |
| `renewal_allowed` | bool | true |
| `max_renewals` | int | 1 |
| `renewal_days` | int | 8 |
| `fee_cents` | int | 0 (cotisation informative) |
| `is_active` | bool | true |

Les formules sont des **données**, pas des `if` dans le code : l'administrateur peut changer un
plafond ou une durée sans redéploiement.

### 4.3 `Subscription` — abonnement

| Colonne | Type | Contrainte |
|---|---|---|
| `id` | int | PK |
| `client_id` | FK `user` | non nul, `ON DELETE CASCADE` |
| `plan_id` | FK `subscription_plan` | non nul, `ON DELETE RESTRICT` |
| `starts_at` | date | non nul |
| `ends_at` | date | nullable (null = sans terme) |
| `status` | varchar(20) | enum `SubscriptionStatus` |

Index `(client_id, status)`. La validité d'un abonnement combine `status = active`, `starts_at <=
now` et (`ends_at` nul ou `>= now`) ; c'est ce que fait `SubscriptionRepository::findActiveForClient`.

---

## 5. Circulation

### 5.1 `LoanRequest` — demande d'emprunt

| Colonne | Type | Contrainte |
|---|---|---|
| `id` | int | PK |
| `client_id` | FK `user` | non nul, cascade |
| `edition_id` | FK `edition` | non nul, cascade |
| `requested_library_id` | FK `library` | non nul, restrict |
| `assigned_copy_id` | FK `copy` | nullable, `ON DELETE SET NULL` |
| `status` | varchar(20) | enum `RequestStatus`, défaut `pending` |
| `requested_at` | datetime | non nul |
| `processed_by_id` | FK `user` | nullable, set null |
| `processed_at` | datetime | nullable |
| `pickup_expires_at` | datetime | nullable |
| `notes` | text | nullable |

Index `(client_id, status)`, `(edition_id, status)`, `(requested_at)`.

- Le statut courant est **dénormalisé** sur la demande pour des listes rapides ; l'historique reste
  la source de vérité pour l'audit.
- `assigned_copy_id` mémorise l'exemplaire mis de côté à l'approbation : la remise, l'annulation et
  l'expiration savent ainsi quel exemplaire libérer.

### 5.2 `LoanRequestStatusHistory` — historique append-only

| Colonne | Type | Contrainte |
|---|---|---|
| `id` | int | PK |
| `loan_request_id` | FK `loan_request` | non nul, cascade |
| `status` | varchar(20) | enum `RequestStatus` |
| `actor_id` | FK `user` | nullable (null = tâche système) |
| `comment` | text | nullable |
| `created_at` | datetime | non nul |

Relation `OneToMany` ordonnée par `created_at ASC, id ASC`. Aucune ligne n'est modifiée ni
supprimée : on ne fait qu'ajouter.

### 5.3 `Loan` — prêt

| Colonne | Type | Contrainte |
|---|---|---|
| `id` | int | PK |
| `loan_request_id` | FK `loan_request` | nullable, set null |
| `copy_id` | FK `copy` | non nul, restrict |
| `client_id` | FK `user` | non nul, cascade |
| `pickup_library_id` | FK `library` | non nul, restrict |
| `return_library_id` | FK `library` | nullable, set null |
| `borrowed_at` | datetime | non nul |
| `due_at` | datetime | non nul |
| `returned_at` | datetime | nullable |
| `status` | varchar(20) | enum `LoanStatus`, défaut `active` |
| `renewal_count` | int | défaut 0 |

Index `(client_id, status)`, `(copy_id, status)`, `(due_at)`.

### 5.4 `LoanRenewal` — trace de prolongation

| Colonne | Type | Contrainte |
|---|---|---|
| `id` | int | PK |
| `loan_id` | FK `loan` | non nul, cascade |
| `previous_due_at` | datetime | non nul |
| `new_due_at` | datetime | non nul |
| `renewed_by_id` | FK `user` | nullable, set null |
| `created_at` | datetime | non nul |

### 5.5 `Reservation` — file d'attente

| Colonne | Type | Contrainte |
|---|---|---|
| `id` | int | PK |
| `client_id` | FK `user` | non nul, cascade |
| `edition_id` | FK `edition` | non nul, cascade |
| `library_id` | FK `library` | non nul, restrict |
| `status` | varchar(20) | enum `ReservationStatus`, défaut `waiting` |
| `queue_position` | int | défaut 1 |
| `reserved_at` | datetime | non nul |
| `ready_at` | datetime | nullable |
| `ready_until` | datetime | nullable (échéance de retrait) |
| `held_copy_id` | FK `copy` | nullable, set null |
| `fulfilled_loan_id` | FK `loan` | nullable, set null |

Index `(edition_id, library_id, status, queue_position)`. Ordre de file : `reserved_at ASC, id
ASC`. L'unicité « une seule réservation active par adhérent et édition » est garantie par
`BorrowingEligibilityService::assertNoDuplicateActiveRequest`.

### 5.6 `Penalty` — pénalité

| Colonne | Type | Contrainte |
|---|---|---|
| `id` | int | PK |
| `client_id` | FK `user` | non nul, cascade |
| `loan_id` | FK `loan` | nullable, set null |
| `type` | varchar(20) | enum `PenaltyType` |
| `amount_cents` | int | non nul, >= 0 |
| `status` | varchar(20) | enum `PenaltyStatus`, défaut `pending` |
| `reason` | varchar(255) | nullable |
| `settled_at` | datetime | nullable |

Index `(client_id, status)`.

### 5.7 `Transfer` — transfert inter-sites

| Colonne | Type | Contrainte |
|---|---|---|
| `id` | int | PK |
| `copy_id` | FK `copy` | non nul, restrict |
| `from_library_id` | FK `library` | non nul, restrict |
| `to_library_id` | FK `library` | non nul, restrict |
| `requested_by_id` | FK `user` | non nul, restrict |
| `status` | varchar(20) | enum `TransferStatus`, défaut `requested` |
| `requested_at` | datetime | non nul |
| `shipped_at` | datetime | nullable |
| `received_at` | datetime | nullable |
| `notes` | text | nullable |

Un exemplaire ne peut avoir qu'un seul transfert actif (`requested`, `approved` ou `in_transit`) ;
c'est vérifié par `TransferService`.

---

## 6. Paramétrage

### 6.1 `Setting` — réglages globaux (ligne unique)

| Colonne | Type | Défaut |
|---|---|---|
| `id` | int | PK |
| `loan_duration_max_days` | int | 8 |
| `max_concurrent_loans` | int | 1 |
| `reservation_hold_days` | int | 5 |
| `penalty_per_late_day_cents` | int | 0 |
| `currency` | varchar(3) | EUR |

`SettingsProvider::getSettings()` crée la ligne si elle n'existe pas, puis sert de repli. La
précédence réelle est décrite en `03-business-rules.md`.

---

## 7. Énumérations (enums PHP backed string)

Tous les statuts et rôles sont des enums `string`, stockés en `VARCHAR` : ajouter une valeur ne
nécessite pas de migration MySQL. Le trait `HasChoices` fournit les libellés français pour les
formulaires EasyAdmin.

| Enum | Valeurs |
|---|---|
| `UserRole` | `admin`, `librarian`, `client` |
| `RequestStatus` | `pending`, `approved`, `rejected`, `borrowed`, `returned`, `overdue`, `canceled` |
| `CopyStatus` | `available`, `borrowed`, `reserved_hold`, `in_transit`, `damaged`, `lost`, `retired` |
| `CopyCondition` | `new`, `good`, `fair`, `poor` |
| `ReservationStatus` | `waiting`, `ready`, `fulfilled`, `cancelled`, `expired` |
| `LoanStatus` | `active`, `returned`, `overdue` |
| `PenaltyType` | `late`, `lost`, `damaged`, `other` |
| `PenaltyStatus` | `pending`, `paid`, `waived` |
| `TransferStatus` | `requested`, `approved`, `in_transit`, `received`, `cancelled` |
| `ContributionRole` | `author`, `co_author`, `translator`, `illustrator`, `adapter`, `director`, `actor`, `narrator` |
| `EditionFormat` | `book`, `comic`, `dvd`, `other` |
| `SubscriptionStatus` | `active`, `expired`, `suspended`, `cancelled` |

> Attention à l'orthographe : `canceled` (un seul `l`) pour `RequestStatus`, `cancelled` (deux `l`)
> pour `ReservationStatus`, `TransferStatus` et `SubscriptionStatus`. C'est documenté et constant
> dans le code.

---

## 8. Contraintes et index

**Unicité :** `user.email`, `subscription_plan.name`, `author.name`, `publisher.name`,
`category.label`, `tag.label`, `edition.isbn`, `copy.inventory_code`.

**Unicité composite :** `edition_contribution(edition_id, author_id, role)`.

**Index de travail :**
- `loan_request(client_id, status)`, `loan_request(edition_id, status)`, `loan_request(requested_at)` ;
- `loan(client_id, status)`, `loan(copy_id, status)`, `loan(due_at)` ;
- `reservation(edition_id, library_id, status, queue_position)` ;
- `penalty(client_id, status)` ;
- `subscription(client_id, status)`.

**Politiques de suppression :**
- `CASCADE` : `user` → abonnements, demandes, prêts, réservations, pénalités ; `edition` → copies
  et contributions ; `loan_request` → historiques.
- `RESTRICT` : une `library` référencée par un exemplaire, un prêt ou un transfert ne se supprime
  pas ; une `copy` prêtée ne se supprime pas.
- `SET NULL` : les références d'audit facultatives (acteur, exemplaire affecté, prêt d'origine,
  exemplaire tenu, prêt honoré).

---

## 9. Comment la disponibilité est calculée

La disponibilité n'est jamais stockée sur l'édition. Elle est dérivée de `Copy.status` :

```
available(edition, library) = COUNT(copy WHERE edition = ? AND library = ? AND status = 'available')
available(edition)         = COUNT(copy WHERE edition = ? AND status = 'available')
```

Un exemplaire `reserved_hold`, `borrowed`, `in_transit`, `damaged`, `lost` ou `retired` **ne compte
pas** comme disponible. Les requêtes sont centralisées dans `CopyRepository` et exposées par
`CopyAvailabilityService`.

Bénéfices :
- une seule source de vérité (l'état physique de l'exemplaire) ;
- disponibilité correcte **par site** ;
- pas de double comptage entre « demande approuvée » et « prêt en cours ».

---

## 10. Horodatage et fuseaux

`TimestampableTrait` fournit `createdAt` / `updatedAt` avec les callbacks Doctrine
`PrePersist` / `PreUpdate`. Les dates métier (`borrowedAt`, `dueAt`, `readyUntil`) sont des
`DateTimeImmutable`. L'horloge applicative est injectée via `ClockInterface`, ce qui permet de
tester retards et expirations de façon déterministe.
