# Modèle de données — Réseau de médiathèques

## 1. Vue d'ensemble

Le domaine est découpé en quatre blocs :

- **Catalogue** : `Work` (œuvre abstraite) → `Edition` (édition publiée) → `Copy` (exemplaire physique).
- **Comptes** : `User` (rôle unique), `SubscriptionPlan` (formule) et `Subscription` (abonnement d'un adhérent).
- **Circulation** : `LoanRequest` (demande), `Loan` (prêt), `Reservation` (file d'attente), `Penalty` (pénalité) et `Transfer` (mouvement entre sites).
- **Paramétrage** : `Setting` (réglages globaux, une seule ligne).

Chaque exemplaire appartient à une `Library` (l'un des deux sites). Les lieux sont des entités et non des constantes, pour permettre l'ouverture d'un troisième site sans migration de code.

## 2. Diagramme ERD

```mermaid
erDiagram
    LIBRARY ||--o{ COPY : "possède"
    LIBRARY ||--o{ LOAN : "lieu de retrait / retour"
    LIBRARY ||--o{ LOAN_REQUEST : "site demandé"
    LIBRARY ||--o{ RESERVATION : "site de retrait"
    LIBRARY ||--o{ TRANSFER : "depuis / vers"

    WORK ||--o{ EDITION : "a"
    PUBLISHER ||--o{ EDITION : "publie"
    EDITION ||--o{ COPY : "exemplaires"
    EDITION ||--o{ EDITION_CONTRIBUTION : "crédits"
    AUTHOR ||--o{ EDITION_CONTRIBUTION : "contribue"
    EDITION }o--o{ CATEGORY : "classée"
    EDITION }o--o{ TAG : "étiquetée"

    USER ||--o{ SUBSCRIPTION : "souscrit"
    SUBSCRIPTION_PLAN ||--o{ SUBSCRIPTION : "définit"
    USER ||--o{ LOAN_REQUEST : "demande"
    USER ||--o{ LOAN : "emprunte"
    USER ||--o{ RESERVATION : "réserve"
    USER ||--o{ PENALTY : "doit"

    LOAN_REQUEST ||--o{ LOAN_REQUEST_STATUS_HISTORY : "historise"
    LOAN_REQUEST ||--o| LOAN : "aboutit à"
    LOAN_REQUEST ||--o| COPY : "exemplaire affecté"
    RESERVATION ||--o| COPY : "exemplaire mis de côté"
    COPY ||--o{ LOAN : "est prêté"
    LOAN ||--o{ LOAN_RENEWAL : "est prolongé"
    LOAN ||--o{ PENALTY : "génère"
    RESERVATION ||--o| LOAN : "est honorée par"
    COPY ||--o{ TRANSFER : "circule"

    WORK {
        int id
        string title
        string original_title
        string language
        int first_publication_year
    }
    EDITION {
        int id
        int work_id
        string isbn
        string title
        date publication_date
        string format
        int publisher_id
    }
    COPY {
        int id
        int edition_id
        int library_id
        string inventory_code
        string status
        string item_condition
        date acquired_at
    }
    LIBRARY {
        int id
        string code
        string name
        string address
        bool is_active
    }
    USER {
        int id
        string first_name
        string last_name
        string email
        string role
        bool is_active
    }
    SUBSCRIPTION_PLAN {
        int id
        string name
        int max_loans
        int loan_days
        int max_reservations
        int hold_days
    }
    SUBSCRIPTION {
        int id
        int client_id
        int plan_id
        date starts_at
        date ends_at
        string status
    }
    LOAN_REQUEST {
        int id
        int client_id
        int edition_id
        int requested_library_id
        int assigned_copy_id
        string status
        datetime requested_at
        datetime pickup_expires_at
    }
    LOAN {
        int id
        int copy_id
        int client_id
        datetime borrowed_at
        datetime due_at
        datetime returned_at
        string status
    }
    RESERVATION {
        int id
        int client_id
        int edition_id
        int library_id
        int held_copy_id
        string status
        int queue_position
        datetime ready_until
    }
    PENALTY {
        int id
        int client_id
        int loan_id
        string type
        int amount_cents
        string status
    }
    TRANSFER {
        int id
        int copy_id
        int from_library_id
        int to_library_id
        string status
    }
    SETTING {
        int id
        int loan_duration_max_days
        int max_concurrent_loans
        int reservation_hold_days
        int penalty_per_late_day_cents
    }
```

## 3. Choix de modélisation

### 3.1 Œuvre, édition, exemplaire

Le sujet demande explicitement si deux éditions d'un même roman sont la même œuvre. **Non** : l'œuvre est le titre abstrait (`Work`), chaque variante publiée est une `Edition` (ISBN, éditeur, couverture, pagination), et chaque objet physique est un `Copy` (code d'inventaire, site, état). Le prêt et la réservation ciblent donc une **édition**, pas l'œuvre : la disponibilité dépend de l'édition et du site.

Conséquence : `Edition` ne porte pas de `total_copies`. La disponibilité se calcule à partir des `Copy` de statut `available`, ce qui rend la donnée cohérente par site.

### 3.2 Bibliothèques

`Library` représente les deux médiathèques (`CENTRE`, `QUARTIER`). Chaque `Copy` appartient à exactement une bibliothèque. Un `Loan` conserve le lieu de retrait et le lieu de retour ; un `Transfer` porte le site d'origine et le site de destination. Les statistiques et la recherche pourront être filtrées par bibliothèque.

Limite actuelle : un retour enregistré dans l'autre bibliothèque est historisé dans `Loan.returnLibrary`, mais ne modifie pas `Copy.library`. L'exemplaire reste rattaché à son site d'origine tant qu'un transfert explicite n'est pas réceptionné.

### 3.3 Comptes et formules

Un seul `User` avec un champ `role` (`admin`, `librarian`, `client`) évite trois tables presque identiques. Les formules sont des données (`SubscriptionPlan`), pas des `if` dans le code : plafond de prêts, durée de prêt, réservations, mise de côté, prolongations et cotisation sont configurables. Un `Subscription` relie un adhérent à une formule avec des dates de début et de fin.

### 3.4 Demandes, prêts et historique

`LoanRequest` porte un statut dénormalisé pour les listes et un historique append-only (`LoanRequestStatusHistory`) pour l'audit. À l'approbation, `assigned_copy_id` mémorise l'exemplaire mis de côté pour cette demande : la remise, l'annulation et l'expiration savent ainsi quel exemplaire libérer. Un `Loan` référence l'exemplaire réellement prêté, l'adhérent, les dates et éventuellement la demande d'origine. Les prolongations sont tracées dans `LoanRenewal`.

### 3.5 Réservations

La réservation porte sur l'**édition** et sur un **site de retrait**. La file est ordonnée par `reserved_at ASC, id ASC`, matérialisée par `queue_position`. `held_copy_id` référence l'exemplaire mis de côté et `ready_until` stocke l'échéance de retrait (`reserved_hold`). Cette modélisation permet au retour d'un exemplaire de servir le premier adhérent en attente, puis de libérer ou réaffecter le même exemplaire à l'expiration.

La réservation ne crée pas de transfert automatique : elle attend qu'un exemplaire devienne disponible sur le site choisi. Le transfert automatique appartient à la **demande d'emprunt**, qui le déclenche lorsqu'un exemplaire est disponible uniquement dans l'autre site.

### 3.6 Pénalités et transferts

`Penalty` est une entité à part, liée à un prêt et à un adhérent, avec un montant en centimes et un statut (`pending`, `paid`, `waived`). `Transfer` décrit le mouvement d'un exemplaire entre les deux sites et empêche, par son statut `in_transit`, que l'exemplaire soit prêté ailleurs.

### 3.7 Paramètres

`Setting` est une ligne unique (créée par les fixtures) contenant les valeurs de repli : durée de prêt, nombre de prêts simultanés, durée de mise de côté et pénalité par jour. Les formules peuvent surcharger ces valeurs.

## 4. Enums et contraintes

Les statuts et rôles sont des **enums PHP backed string**, stockés en `VARCHAR(20)` : `UserRole`, `RequestStatus`, `CopyStatus`, `CopyCondition`, `ReservationStatus`, `LoanStatus`, `PenaltyType`, `PenaltyStatus`, `TransferStatus`, `ContributionRole`, `EditionFormat`, `SubscriptionStatus`. Ajouter une valeur ne nécessite pas de migration MySQL.

Les transitions d'état sont protégées par les entités : pas de setter public sur les statuts. Par exemple, `Copy::markLoaned()` refuse un exemplaire qui n'est pas `available`, et `LoanRequest` n'autorise que les transitions prévues.

## 5. Index et contraintes principaux

- Unicité : `user.email`, `subscription_plan.name`, `author.name`, `publisher.name`, `category.label`, `tag.label`, `edition.isbn`, `copy.inventory_code`.
- Unicité composite : `edition_contribution(edition_id, author_id, role)`.
- Index de travail : `loan_request(status, requested_at)`, `loan(status, due_at)`, `reservation(edition_id, library_id, status, queue_position)`, `copy(edition_id, library_id)` et `penalty(client_id, status)`.
- Les dates sont stockées en UTC et affichées dans le fuseau de l'application (`Europe/Paris` à terme).

## 6. Remarques de nommage

Le pack de spécifications utilise parfois `MembershipPlan` / `Membership` ou `Branch`. Le code retient `SubscriptionPlan` / `Subscription` / `Library` pour rester cohérent avec `AGENTS.md` et le vocabulaire du sujet (formule, abonnement, médiathèque). Le statut d'exemplaire réservé est `reserved_hold`, et l'échéance de retrait est `readyUntil`.
