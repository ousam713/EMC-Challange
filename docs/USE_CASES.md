# Cas d’utilisation — De la création d’un adhérent au retour d’un document

Ce document décrit le parcours de bout en bout tel qu’implémenté dans l’application : création d’un adhérent, emprunt, retour, réservation, transfert, prolongation et gestion des incidents.

## Acteurs

- **Administrateur** : comptes, formules, réglages, catalogue, pénalités.
- **Adhérent** : catalogue, demandes, réservations, historique, profil.
- **Bibliothécaire** : circulation, demandes, prêts, réservations, transferts.
- **Tâches planifiées** : retards, expirations, demandes non retirées.

---

## UC-01 — Créer un adhérent, emprunter puis rendre un document

**Acteurs** : Administrateur, Adhérent, Bibliothécaire, tâches planifiées.

### 1. Création de l’adhérent (Administrateur)

1. Se connecter avec un compte `ROLE_ADMIN`.
2. Aller dans `/admin/user/new`.
3. Renseigner : prénom, nom, email, **Rôle = Adhérent**, Actif = oui, mot de passe (≥ 8 caractères).
4. Enregistrer → l’utilisateur est créé avec `ROLE_CLIENT`.
5. Aller dans `/admin/subscription/new` et créer son abonnement :
   - Adhérent : le client créé
   - Formule : par exemple `Standard`
   - Début : aujourd’hui
   - Fin : date future
6. Enregistrer → l’abonnement est `ACTIVE`. Sans abonnement actif et valide à la date du jour, tout emprunt est refusé (`SubscriptionExpiredException`).

> Le statut de l’abonnement n’est pas modifiable dans le formulaire : sa validité est calculée à partir de `startsAt` / `endsAt` et du statut `ACTIVE`.

### 2. Connexion et recherche (Adhérent)

1. Se connecter sur `/login`.
2. Arriver sur `/client/dashboard`.
3. Aller dans `/client/books`, rechercher un titre.
4. Ouvrir la fiche : disponibilité affichée par bibliothèque.
5. Choisir la bibliothèque de retrait, puis :
   - **Demander** (`POST /client/books/{id}/request`) si un exemplaire est disponible,
   - ou **Réserver** (`POST /client/books/{id}/reserve`) si tout est emprunté.

### 3. Demande d’emprunt (Adhérent → Bibliothécaire)

La demande crée un `LoanRequest` au statut `PENDING`.

Contrôles effectués par `LoanRequestService::request()` :

- compte actif ;
- abonnement en cours ;
- plafond de prêts simultanés non atteint ;
- aucune pénalité impayée ;
- pas de demande/prêt/réservation déjà actif sur la même édition ;
- recherche d’un exemplaire `AVAILABLE` dans la bibliothèque demandée.

Ensuite, le bibliothécaire ouvre `/librarian/requests/{id}` et peut :

- **Approuver** : affecte un exemplaire disponible, le passe en `RESERVED_HOLD`, fixe la date limite de retrait (`+ holdDays` de la formule) → statut `APPROVED` ;
- **Refuser** avec motif → `REJECTED` ;
- **Annuler** → `CANCELED`.

### 4. Retrait et création du prêt

1. L’adhérent se présente avant la date limite.
2. Le bibliothécaire clique **Enregistrer le prêt** (`POST /librarian/requests/{id}/checkout`).
3. `LoanService::checkout()` vérifie à nouveau :
   - pénalités impayées ;
   - plafond de prêts.
4. Création du `Loan` :
   - exemplaire → `BORROWED` ;
   - demande → `BORROWED` ;
   - `borrowedAt = maintenant` ;
   - `dueAt = borrowedAt + plan.loanDays`.

### 5. Retour du document

1. Le bibliothécaire va dans `/librarian/loans`.
2. Il choisit la bibliothèque de retour puis clique **Retour**.
3. `LoanService::returnLoan()` :
   - prêt → `RETURNED` ;
   - exemplaire → `AVAILABLE` ;
   - demande liée → `RETURNED` et désaffectation de l’exemplaire ;
   - calcul du retard ;
   - création d’une pénalité `LATE` si retard (idempotente) ;
   - appel à `ReservationService::handleReturnedCopy()`.

### 6. Après le retour

- Si une réservation `WAITING` existe pour cette édition dans cette bibliothèque :
  - la première de la file passe en `READY` ;
  - l’exemplaire passe en `RESERVED_HOLD` ;
  - `readyUntil = maintenant + holdDays`.
- Sinon l’exemplaire reste `AVAILABLE`.

---

## Variantes et cas d’erreur

### V1 — Aucun exemplaire dans la bibliothèque demandée, mais disponible dans l’autre site

`LoanRequestService::request()` crée automatiquement une demande de transfert (`Transfer` au statut `REQUESTED`).

Séquence nécessaire :

1. Approuver le transfert.
2. L’expédier → exemplaire `IN_TRANSIT`.
3. Le réceptionner → exemplaire déplacé vers la bibliothèque demandée, repassé `AVAILABLE`.
4. Seulement ensuite, approuver la demande d’emprunt.

### V2 — Aucun exemplaire disponible nulle part

`NoCopyAvailableException`. L’adhérent doit utiliser la réservation.

### V3 — Demande approuvée mais non retirée

La commande `app:requests:expire-approvals` annule la demande, libère l’exemplaire et propose la réservation suivante.

### V4 — Retard

- `app:loans:mark-overdue` passe les prêts échus en `OVERDUE`.
- Une pénalité `LATE` est créée : `jours de retard × penaltyPerLateDayCents`.
- Tant qu’une pénalité est `PENDING`, les demandes, retraits et prolongations sont bloqués.

### V5 — Prolongation

Depuis `/librarian/loans/{id}/renew`, si :

- le prêt est `ACTIVE` ;
- la formule autorise la prolongation ;
- le nombre maximum n’est pas atteint ;
- aucune réservation active n’existe sur l’édition + bibliothèque ;
- aucune pénalité impayée.

Alors `dueAt += renewalDays`, `renewalCount++`, et un `LoanRenewal` est historisé.

### V6 — Exemplaire perdu ou abîmé

Depuis `/librarian/loans/{id}/lost` ou `/damaged` :

- prêt clôturé ;
- exemplaire → `LOST` ou `DAMAGED` ;
- demande liée → `RETURNED` ;
- pénalité `LOST` ou `DAMAGED` créée avec montant et motif.

### V7 — Retour dans l’autre bibliothèque

La bibliothèque de retour est enregistrée dans `Loan.returnLibrary`.

Point d’attention actuel : l’exemplaire n’est pas déplacé dans `Copy.library` ; il reste rattaché à sa bibliothèque d’origine. Pour le faire changer de site, il faut un transfert explicite.

---

## UC-02 — Réservation avec file d’attente

1. L’adhérent réserve une **édition** dans une bibliothèque.
2. `ReservationService::reserve()` vérifie l’éligibilité, l’absence de doublon et le plafond `maxReservations`.
3. Statut `WAITING`, position = nombre de `WAITING` + 1.
4. File FIFO : `reservedAt ASC, id ASC`.
5. Au retour d’un exemplaire dans cette bibliothèque :
   - premier `WAITING` → `READY` ;
   - exemplaire → `RESERVED_HOLD` ;
   - `readyUntil` calculé selon la formule.
6. Le bibliothécaire peut **honorer** la réservation (`/librarian/reservations/{id}/fulfil`) → création du prêt, réservation `FULFILLED`.
7. Si non retirée à temps : `app:reservations:expire` → `EXPIRED`, exemplaire libéré, réservation suivante proposée.
8. L’adhérent peut annuler tant que la réservation est `WAITING` ou `READY`.

---

## UC-03 — Transfert entre les deux sites

1. Bibliothécaire → `/librarian/transfers`.
2. Choisir un exemplaire `AVAILABLE` et la bibliothèque de destination.
3. Contrôles :
   - bibliothèques différentes ;
   - destination active ;
   - exemplaire disponible ;
   - aucun transfert actif pour cet exemplaire.
4. Cycle :
   - `REQUESTED` → `APPROVED` ;
   - `APPROVED` → `IN_TRANSIT` : exemplaire `IN_TRANSIT`, indisponible ;
   - `IN_TRANSIT` → `RECEIVED` : exemplaire déplacé et `AVAILABLE`, puis réservation suivante proposée à destination.
5. Annulation possible uniquement avant l’expédition (`REQUESTED` ou `APPROVED`).

---

## UC-04 — Consultation et pilotage

- **Adhérent** : `/client/dashboard`, `/client/requests`, `/client/reservations`, `/profile`.
- **Bibliothécaire** : `/librarian/dashboard`, demandes, prêts, réservations, transferts, catalogue, historique adhérent.
- **Administrateur** : `/admin` (catalogue, comptes, formules, réglages, pénalités) et `/admin/statistics` (prêts, retards, rotation, documents jamais empruntés, activité par site).

---

## Couverture automatisée

Les parcours ci-dessus sont vérifiés par les tests suivants :

| Cas d’utilisation | Test |
|---|---|
| UC-01 création d’un client et de son abonnement | `tests/Controller/AdminClientOnboardingTest.php` |
| UC-01 demande, approbation, retrait, retour | `tests/Feature/AdherentJourneyTest.php` |
| UC-01 même parcours via les formulaires HTTP | `tests/Controller/ClientBorrowingFlowTest.php` |
| UC-02 réservation et file d’attente | `tests/Service/CirculationServiceTest.php` et `tests/Command/ExpirationCommandsTest.php` |
| UC-03 transfert entre sites | `tests/Feature/TransferJourneyTest.php` |
| V4 retard et pénalité | `tests/Feature/AdherentJourneyTest.php` et `tests/Command/ExpirationCommandsTest.php` |
| V5 prolongation | `tests/Service/CirculationServiceTest.php` |
| V6 exemplaire perdu ou abîmé | `tests/Feature/PenaltyJourneyTest.php` |

Exécution dans Docker :

```bash
docker compose exec -e APP_ENV=test php php bin/phpunit
```

État au 2026-12-01 : 49 tests et 178 assertions passent dans Docker et en CI. En CLI locale sans extension `intl`, le test EasyAdmin est ignoré.

---

## Points d’attention actuels

1. **Pénalités** : une pénalité impayée bloque bien les emprunts, mais il n’existe pas encore d’action UI pour la marquer `PAID` ou `WAIVED`. Les méthodes `PenaltyService::settle()` / `waive()` existent, mais aucune route ne les expose.
2. **Retour hors site** : historisé, mais ne déplace pas l’exemplaire.
3. **Demande d’emprunt** : l’exemplaire n’est réellement mis de côté qu’à l’approbation, pas au moment de la demande.
4. **Transfert automatique** : la demande d’emprunt peut créer un transfert, mais l’approbation de la demande échouera tant que le transfert n’est pas réceptionné.

---

## Diagramme des états principaux

```mermaid
stateDiagram-v2
    [*] --> PENDING: Demande créée
    PENDING --> APPROVED: Approbation
    PENDING --> REJECTED: Refus
    PENDING --> CANCELED: Annulation
    APPROVED --> BORROWED: Retrait
    APPROVED --> CANCELED: Non retirée / annulation
    BORROWED --> RETURNED: Retour
    BORROWED --> OVERDUE: Retard
    OVERDUE --> RETURNED: Retour
```

```mermaid
stateDiagram-v2
    [*] --> AVAILABLE
    AVAILABLE --> RESERVED_HOLD: Approbation / réservation
    RESERVED_HOLD --> BORROWED: Retrait
    RESERVED_HOLD --> AVAILABLE: Annulation / expiration
    BORROWED --> AVAILABLE: Retour
    AVAILABLE --> IN_TRANSIT: Expédition
    IN_TRANSIT --> AVAILABLE: Réception
    AVAILABLE --> DAMAGED: Exemplaire abîmé
    AVAILABLE --> LOST: Exemplaire perdu
    AVAILABLE --> RETIRED: Retrait définitif
```

```mermaid
sequenceDiagram
    actor A as Administrateur
    actor C as Adhérent
    actor B as Bibliothécaire
    participant S as Services
    participant DB as Base de données

    A->>S: Créer le compte adhérent
    A->>S: Créer l’abonnement
    C->>S: Demander une édition
    S->>DB: LoanRequest PENDING
    B->>S: Approuver la demande
    S->>DB: LoanRequest APPROVED + Copy RESERVED_HOLD
    C->>B: Se présente au retrait
    B->>S: Enregistrer le prêt
    S->>DB: Loan + Copy BORROWED
    C->>B: Rend le document
    B->>S: Enregistrer le retour
    S->>DB: Loan RETURNED + Copy AVAILABLE
    S->>DB: Pénalité si retard
    S->>DB: Réservation suivante READY si file d’attente
```
