# 03 — Règles métier et workflows

Ce fichier est le **contrat de comportement** de l'application. Les tests de
`07-fixtures-and-tests.md` vérifient ces règles. Chaque règle indique le code qui la porte.

Principe général : **les entités protègent leurs transitions d'état**, les **services** orchestrent
un cas d'usage dans une transaction, les **contrôleurs** ne font que valider l'entrée et appeler un
service.

---

## 1. Machine à états des demandes d'emprunt

Statuts (`RequestStatus`) : `pending`, `approved`, `rejected`, `borrowed`, `returned`, `overdue`,
`canceled`.

Transitions autorisées, codées dans `LoanRequest::transitionTo()`
(`src/Entity/LoanRequest.php:257`) :

| Depuis | Vers autorisés | Acteur |
|---|---|---|
| `pending` | `approved`, `rejected`, `canceled` | bibliothécaire (`canceled` aussi par le propriétaire) |
| `approved` | `borrowed`, `canceled` | bibliothécaire |
| `borrowed` | `returned`, `overdue` | bibliothécaire / tâche planifiée |
| `overdue` | `returned` | bibliothécaire |
| `returned`, `rejected`, `canceled` | aucun (états terminaux) | — |

Règles :

- Réappliquer le statut courant ne lève pas d'erreur : `transitionTo()` retourne immédiatement si
  la cible est identique.
- Toute autre transition lève `InvalidStateTransitionException`.
- Chaque transition ajoute une ligne append-only dans `LoanRequestStatusHistory` avec l'acteur
  (ou `null` pour une tâche système) et un commentaire facultatif.
- Le statut courant est dénormalisé sur `LoanRequest.status` ; l'historique reste la source de
  vérité pour l'audit.

`LoanRequestStatusHistory` est ordonné par `created_at ASC, id ASC` (attribut `#[ORM\OrderBy]`).

---

## 2. Éligibilité à demander un emprunt

Implémenté dans `LoanRequestService::request()` (`src/Service/LoanRequestService.php:33`) et
`BorrowingEligibilityService` (`src/Service/BorrowingEligibilityService.php`).

Ordre exact des contrôles :

```
request(adherent, edition, site):
  1. assertCanBorrow(adherent)
       a. compte actif                       -> sinon AccountInactiveException
       b. abonnement actif et valide         -> sinon SubscriptionExpiredException
       c. aucune pénalité impayée            -> sinon UnpaidPenaltyException
       d. charge active < maxLoans de la formule -> sinon LoanLimitReachedException
  2. assertNoDuplicateActiveRequest(adherent, edition)
       - pas de demande ouverte (pending/approved/borrowed/overdue)
       - pas de prêt ouvert (active/overdue)
       - pas de réservation active (waiting/ready)
       -> sinon DuplicateRequestException
  3. chercher un exemplaire available au site demandé
       - si trouvé : on continue
       - sinon, chercher un exemplaire available dans l'autre site
           - si trouvé : créer un Transfer (requested) vers le site demandé
           - sinon : NoCopyAvailableException
  4. créer LoanRequest (pending) + historique PENDING
```

### Définition de la « charge active »

`BorrowingEligibilityService::activeLoadCount()` additionne :

```
prêts open (active, overdue)
+ demandes approved (exemplaire mis de côté, non retiré)
+ réservations ready (exemplaire prêt à retirer)
```

Une demande `pending` et une réservation `waiting` **ne consomment pas** le plafond : rien n'est
encore immobilisé. Une demande `approved` ou une réservation `ready` immobilise un exemplaire, donc
elle compte. C'est la décision 10 de `docs/DECISIONS.md`.

### Disponibilité qui ignore les transferts actifs

`CopyRepository` exclut de la disponibilité tout exemplaire ayant un transfert `requested`,
`approved` ou `in_transit`, **même si son statut est encore `available`** (il ne passe
`in_transit` qu'à l'expédition). Conséquence : dès qu'un transfert est demandé, l'exemplaire n'est
plus proposé. C'est la décision 15.

### Cas « disponible uniquement dans l'autre site »

`request()` crée le `Transfer` mais **la demande reste `pending`**. L'approbation échouera tant que
l'exemplaire n'est pas arrivé, car l'approbation exige un exemplaire `available` **au site
demandé**. Le bibliothécaire doit donc approuver → expédier → réceptionner le transfert, puis
approuver la demande. C'est volontaire : on ne prête pas un exemplaire absent.

---

## 3. Approbation d'une demande

`LoanRequestService::approve()` (`src/Service/LoanRequestService.php:64`) :

```text
approve(demande, bibliothecaire):
  1. re-vérifier l'éligibilité du client (assertCanBorrow)
  2. requireAvailableCopy(edition, siteDemandé, lock = true)
       - verrou PESSIMISTIC_WRITE pour éviter que deux approbations prennent le même exemplaire
       - sinon NoCopyAvailableException
  3. exemplaire.markReservedHold()      (available -> reserved_hold)
  4. demande.approve(bibliothecaire, now + holdDays, exemplaire)
       - statut approved, processedBy/processedAt, pickupExpiresAt, assignedCopy
  5. historique APPROVED
```

- L'échéance de retrait est `now + formules.holdDays` (repli sur les réglages).
- L'exemplaire affecté est mémorisé dans `LoanRequest.assignedCopy` : la remise, l'annulation et
  l'expiration savent quel exemplaire libérer.
- Un refus (`reject`) exige le statut `pending` (transition) et enregistre un motif.

---

## 4. Annulation

`LoanRequestService::cancel()` (`src/Service/LoanRequestService.php:98`) :

- Un **adhérent** ne peut annuler que **sa** demande et **uniquement** si elle est `pending`.
- Un **bibliothécaire** (ou admin) peut annuler une demande `pending` ou `approved`.
- Si un exemplaire était affecté et en `reserved_hold`, il est libéré (`releaseHold()`).
- Un historique `CANCELED` est ajouté, puis `ReservationService::offerNext()` est appelé pour
  proposer l'exemplaire au premier réservant du site.

Les réservations peuvent être annulées par leur propriétaire (ou le staff) tant qu'elles sont
`waiting` ou `ready` ; l'exemplaire éventuellement tenu est libéré et la file recalculée.

---

## 5. Cycle de vie d'un prêt

1. **Demande** (`pending`) — voir section 2.
2. **Approbation** (`approved`) — voir section 3.
3. **Retrait** (`POST /librarian/requests/{id}/checkout`) :

   `LoanService::checkout()` (`src/Service/LoanService.php:38`) :

   ```text
   - récupérer l'exemplaire affecté (ou celui fourni)
   - re-vérifier : pas de pénalité impayée, charge open < maxLoans
   - créer Loan(borrowedAt = now, dueAt = LoanPolicy::dueAt(now, règles))
   - exemplaire.markLoaned()          (available|reserved_hold -> borrowed)
   - demande.markBorrowed()           (approved -> borrowed)
   - pickupExpiresAt = null
   - historique BORROWED
   ```

4. **Retour** (`POST /librarian/loans/{id}/return`) :

   `LoanService::returnLoan()` (`src/Service/LoanService.php:124`) :

   ```text
   - daysLate = LoanPolicy::daysLate(loan, now)   (ceil des jours entiers)
   - loan.markReturned(now)                       (active|overdue -> returned)
   - enregistrer returnLibrary si fournie
   - exemplaire.markReturned()                    (borrowed -> available)
   - si la demande liée est borrowed/overdue : markReturned + désaffectation + historique
   - si daysLate > 0 : createLatePenalty(...)     (idempotent)
   - ReservationService::handleReturnedCopy(exemplaire)
   ```

   `handleReturnedCopy()` propose l'exemplaire au premier réservant **du site de l'exemplaire**
   (`copy.library`), pas nécessairement du site de retour. Un retour hors site est donc historisé
   dans `Loan.returnLibrary` mais ne déplace pas l'exemplaire.

5. **Retard** — voir section 9.

### Calcul de l'échéance (source unique)

`LoanPolicy` (`src/Service/LoanPolicy.php`) est le seul endroit qui calcule :

```php
dueAt       = borrowedAt + règles.loanDays
renewalDue  = dueAt + règles.renewalDays
daysLate    = ceil((now - dueAt) / 86400) si now > dueAt, sinon 0
lateCents   = daysLate * règles.penaltyPerLateDayCents
```

Aucun template ne code une durée en dur.

---

## 6. Prolongation

`LoanService::renew()` (`src/Service/LoanService.php:160`) refuse si :

1. la formule n'autorise pas la prolongation (`renewalAllowed = false`) ;
2. `renewalCount >= maxRenewals` ;
3. le prêt n'est pas `active` (un prêt `overdue` ne se prolonge pas) ;
4. une réservation `waiting` ou `ready` existe sur la même édition **et** le même site de retrait
   (`ReservationRepository::hasActiveForEditionAndLibrary`) ;
5. une pénalité est impayée.

Sinon : `dueAt += renewalDays`, `renewalCount += 1`, et une ligne `LoanRenewal` est créée avec
l'ancienne et la nouvelle échéance et l'acteur.

La règle 4 est la plus importante à expliquer : **le document doit revenir dès qu'un autre
adhérent l'attend**.

---

## 7. Pénalités

`PenaltyService` (`src/Service/PenaltyService.php`) :

- `createLatePenalty(loan, daysLate, règles)` : si une pénalité `late` existe déjà pour ce prêt,
  retourne `null` (idempotence). Sinon crée `amountCents = penaltyPerLateDayCents * max(0,
  daysLate)`.
- `createManualPenalty(loan, type, amountCents, reason)` : idempotent par `(loan, type)` ; utilisé
  pour `lost` et `damaged`.
- `settle()` / `waive()` : passent en `paid` / `waived` avec `settledAt`.
- `hasUnpaid()` / `unpaidTotalCents()` : une pénalité `pending` bloque demandes, approbations,
  retraits et prolongations.

Nuance réelle : la pénalité de retard est **créée au premier marquage en retard** (commande
`mark-overdue` ou retour). Lors d'un retour plus tardif, `createLatePenalty` retrouve la ligne et
ne la met pas à jour ; le montant reste celui calculé au premier marquage. C'est ce qui garantit
l'idempotence. Si l'on voulait un montant recalculé au retour, il faudrait une mise à jour
explicite (non implémentée).

Le back-office EasyAdmin permet de changer le statut d'une pénalité, même s'il n'y a pas d'écran
dédié côté bibliothécaire.

---

## 8. Exemplaire perdu ou abîmé

`LoanService::markLost()` / `markDamaged()` délèguent à `closeAsUnavailable()`
(`src/Service/LoanService.php:242`) :

```text
- loan.markReturned(now)
- exemplaire.markLost() ou markDamaged()
- demande liée (si borrowed/overdue) -> returned + désaffectation + historique
- createManualPenalty(type, montant saisi, motif)
```

L'exemplaire quitte alors la disponibilité (`lost`/`damaged`), mais l'historique du prêt et de la
demande est conservé. On ne supprime jamais un exemplaire qui a un historique : on le retire
(`retired`) le cas échéant.

---

## 9. Retard et commandes planifiées

Un prêt est en retard lorsque `status = active` et `due_at < now`
(`Loan::isOverdue()`). La commande `app:loans:mark-overdue` :

1. sélectionne les prêts `active` dont `due_at < now` ;
2. `Loan::markOverdue()` (active → overdue) ;
3. si la demande liée est `borrowed`, la passe `overdue` + historique avec acteur `null` ;
4. calcule `daysLate` et crée la pénalité `late` (idempotente) ;
5. accepte `--dry-run` et peut être relancée sans doublon.

Autres commandes :

| Commande | Effet |
|---|---|
| `app:reservations:expire` | réservations `ready` dont `ready_until < now` → `expired`, exemplaire libéré, suivant proposé. |
| `app:requests:expire-approvals` | demandes `approved` dont `pickup_expires_at < now` → `canceled`, exemplaire libéré, suivant proposé. |

Les trois sont idempotentes et utilisent un acteur `null` pour les actions système (aucun
identifiant utilisateur codé en dur).

---

## 10. File de réservation (FIFO)

`ReservationService` (`src/Service/ReservationService.php`) :

- `reserve(adherent, edition, site)` :
  - `assertCanBorrow` (compte actif, abonnement, pas de pénalité, plafond de prêts) ;
  - `assertNoDuplicateActiveRequest` ;
  - `countActiveForClient < maxReservations`, sinon `ReservationException` ;
  - crée `Reservation(waiting, queuePosition = countWaiting + 1)`.
- La file est ordonnée par `reserved_at ASC, id ASC` (`ReservationRepository::findWaitingQueue`).
- `queuePosition` est recalculée après chaque insertion, annulation, expiration ou honoration
  (`recomputeQueue`).
- `offerNext(edition, site)` :
  - prend le premier `waiting` (avec verrou) ;
  - cherche un exemplaire `available` au site (avec verrou) ;
  - passe l'exemplaire `reserved_hold`, la réservation `ready`, `ready_until = now + holdDays` ;
  - recalcule la file.
- `expire(reservation)` et `cancel(reservation)` libèrent l'exemplaire tenu puis `offerNext`.
- `handleReturnedCopy(copy)` appelle `offerNext(copy.edition, copy.library)`.

`readyUntil` utilise `reservationHoldDays` des réglages, surchargé par `holdDays` de la formule si
l'abonnement est valide, avec un minimum de 1 jour.

### Pourquoi une réservation peut exister même si un exemplaire est disponible

Le service ne l'interdit pas explicitement ; c'est le contrôle de doublon qui empêche un adhérent
d'avoir à la fois une demande/prêt/réservation active sur la même édition. L'interface oriente
vers « demander » quand un exemplaire est disponible et vers « réserver » sinon.

---

## 11. Transferts inter-sites

`TransferService` (`src/Service/TransferService.php`) :

`request(copy, siteDestination, acteur)` refuse si :

1. l'exemplaire n'a pas de site d'origine ;
2. le site de destination est le même que l'origine ;
3. le site de destination est inactif ;
4. l'exemplaire n'est pas `available` ;
5. un transfert actif existe déjà pour cet exemplaire.

Cycle : `requested → approved → in_transit → received` (ou `cancelled` avant expédition).

- `approve()` : `requested → approved`.
- `ship()` : `approved → in_transit` + `copy.markInTransit()`.
- `receive()` : `in_transit → received`, `copy.setLibrary(destination)`,
  `copy.completeTransfer()` (in_transit → available), puis `offerNext(edition, destination)`.
- `cancel()` : uniquement `requested` ou `approved`.

Pendant tout transfert actif (`requested`, `approved`, `in_transit`), l'exemplaire est exclu des
requêtes de disponibilité.

---

## 12. Réglages et précédence

`SettingsProvider` (`src/Service/SettingsProvider.php`) :

```text
formule de l'abonnement actif  >  ligne Setting  >  valeurs par défaut codées
```

`rulesFor(client)` exige un abonnement actif et valide ; s'il n'y en a pas, il lève
`SubscriptionExpiredException`. `fallbackRules()` sert uniquement au calcul de pénalité d'un prêt
dont l'abonnement a expiré entre-temps, pour ne pas bloquer la clôture du prêt.

`getSettings()` crée la ligne singleton si elle manque (idempotent).

---

## 13. Statistiques (définitions)

`StatisticsService` (`src/Service/StatisticsService.php`) calcule, sur une période et
éventuellement un site :

| Indicateur | Définition |
|---|---|
| `loans` | nombre de prêts dont `borrowed_at` est dans la période. |
| `overdue` | prêts de la période dont le statut est `overdue`. |
| `late_rate` | `overdue / loans × 100`, arrondi à 0,1. |
| `active_clients` | nombre de clients distincts ayant emprunté dans la période. |
| `average_duration` | moyenne de `returned_at - borrowed_at` sur les prêts rendus de la période. |
| `rotation` | `loans / copies` (nombre total d'exemplaires, éventuellement filtré par site). |
| `mostBorrowed` | éditions triées par nombre de prêts décroissant (top 10). |
| `rotationByEdition` | `loans / copies` par édition (top 10). |
| `neverBorrowed` | éditions sans aucun prêt (ou sans prêt sur le site filtré). |
| `activityByLibrary` | prêts groupés par site de retrait. |

Les statistiques sont exposées uniquement à `ROLE_ADMIN` sur `/admin/statistics`, avec filtres
`library`, `from`, `to`.

---

## 14. Autorisation (voters)

| Voter / attribut | Règle |
|---|---|
| `LoanRequestVoter::VIEW` | propriétaire ou staff. |
| `LoanRequestVoter::CANCEL` | propriétaire et statut `pending`, **ou** staff et statut `pending`/`approved`. |
| `LoanRequestVoter::PROCESS` | staff et statut `pending`/`approved`. |
| `LoanVoter::VIEW` | propriétaire ou staff. |
| `LoanVoter::RENEW` | propriétaire ou staff (mais aucune route adhérent n'expose la prolongation). |
| `LoanVoter::RETURN` | staff uniquement. |
| `ReservationVoter::VIEW` | propriétaire ou staff. |
| `ReservationVoter::CANCEL` | statut `waiting`/`ready` et (propriétaire ou staff). |

En plus des voters, `access_control` protège les préfixes d'URL, et `UserChecker` refuse les
comptes désactivés au login.

---

## 15. Cas limites couverts par les tests

- Demande refusée quand le client est au plafond (prêts + demandes approuvées + réservations prêtes).
- Demande refusée sans abonnement ou avec compte inactif.
- Doublon de demande/prêt/réservation sur la même édition refusé.
- Approbation impossible si l'exemplaire a disparu entre-temps.
- File de réservation : le premier réservant reçoit l'exemplaire rendu, les positions sont recalculées.
- Réservation `ready` expirée → exemplaire proposé au suivant.
- Prolongation refusée quand une réservation attend.
- Prolongation acceptée sinon, avec nouvelle échéance et compteur.
- Pénalité de retard créée une seule fois même si la commande est relancée.
- Exemplaire en transit indisponible ; réception → disponible au site d'arrivée.
- Exemplaire perdu/abîmé → prêt clôturé, exemplaire hors disponibilité, pénalité créée.
- Un adhérent ne peut pas accéder à l'espace bibliothécaire ni au back-office des comptes.
- Un compte désactivé ne peut pas se connecter.
