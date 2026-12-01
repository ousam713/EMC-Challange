# 04 — Routes, contrôleurs et contrats

L'application est majoritairement **rendue côté serveur** (Twig). Les seules réponses JSON sont
internes : fiche d'édition, détail de demande et autocomplétion. Toutes les routes sont déclarées
par attributs `#[Route]` et protégées par `access_control` et, pour les actions sensibles, par des
voters.

## 0. Conventions

- **HTML** : session + CSRF sur chaque formulaire mutant (`POST`).
- **JSON** : session exigée, mêmes rôles que le préfixe ; pas d'API publique.
- Les formulaires mutants vérifient un jeton CSRF nommé (`request_{id}`, `process_request_{id}`,
  `return_loan_{id}`, etc.). Un jeton invalide produit un flash `error` et une redirection.
- Les résultats sont communiqués par **flash messages** `success` / `error`.
- Dates JSON en ISO-8601 (`DATE_ATOM` ou `Y-m-d`) ; dates HTML au format `d/m/Y`.
- Pagination : catalogue adhérent **10 par page**, catalogue bibliothécaire **20 par page**. Les
  listes de demandes, prêts, réservations et transferts renvoient des tableaux (pas de pagination
  serveur).
- Les contrôleurs valident l'entrée et appellent **un** service ; ils ne portent pas de règle
  métier.

---

## 1. Racine et authentification

| Méthode | Chemin | Nom de route | Contrôleur | Accès | Comportement |
|---|---|---|---|---|---|
| GET | `/` | `app_home` | `HomeController::index` | tous | Redirige vers l'espace du rôle, ou `/login` si visiteur. |
| GET | `/login` | `app_login` | `SecurityController::login` | public | Formulaire ; si déjà connecté, redirige vers `/`. |
| POST | `/login` | — | pare-feu `form_login` | public | Authentifie (CSRF activé), redirige vers `/`. |
| GET | `/logout` | `app_logout` | `SecurityController::logout` | public | Intercepté par le pare-feu ; déconnexion. |
| GET | `/profile` | `profile_show` | `ProfileController::show` | authentifié | Profil adapté au rôle ; pour un adhérent : abonnement, pénalités, 5 dernières demandes, réservations, total impayé. |

`HomeController` :

| Rôle | Redirection |
|---|---|
| `ADMIN` | `admin` (tableau de bord EasyAdmin) |
| `LIBRARIAN` | `librarian_dashboard` |
| `CLIENT` | `client_dashboard` |
| visiteur | `app_login` |

---

## 2. Espace adhérent (`ROLE_CLIENT`)

| Méthode | Chemin | Nom | Contrôleur | Paramètres | Réponse |
|---|---|---|---|---|---|
| GET | `/client/dashboard` | `client_dashboard` | `Client\DashboardController::index` | — | HTML : prêts en cours, demandes `pending`, `returned`, retards, réservations `ready`, total impayé. |
| GET | `/client/books` | `client_books_index` | `Client\CatalogueController::index` | `q`, `library`, `category`, `page` | HTML : catalogue paginé 10, disponibilité par site. |
| GET | `/client/books/search` | `client_books_search` | `Client\CatalogueController::search` | idem | HTML : même rendu, titre « Recherche ». |
| GET | `/client/books/{id}` | `client_books_show` | `Client\CatalogueController::show` | `id` (digits) | HTML : fiche, disponibilité par site, formulaire demande/réservation. |
| GET | `/client/books/{id}/details` | `client_books_details` | `Client\CatalogueController::details` | `id` | **JSON** (voir §7). |
| GET | `/client/requests` | `client_requests_index` | `Client\LoanRequestController::index` | `status`, `q` | HTML : mes demandes. |
| GET | `/client/requests/{id}` | `client_requests_show` | `Client\LoanRequestController::show` | `id` | HTML : détail + historique ; voter `LOAN_REQUEST_VIEW`. |
| POST | `/client/books/{id}/request` | `client_books_request` | `Client\LoanRequestController::create` | `_token` (`request_{id}`), `library_id` | Flash + redirection vers mes demandes. |
| POST | `/client/requests/{id}/cancel` | `client_requests_cancel` | `Client\LoanRequestController::cancel` | `_token` (`cancel_request_{id}`) | Voter `LOAN_REQUEST_CANCEL`, flash, redirection. |
| GET | `/client/reservations` | `client_reservations_index` | `Client\ReservationController::index` | `status`, `q` | HTML : mes réservations. |
| POST | `/client/books/{id}/reserve` | `client_books_reserve` | `Client\ReservationController::reserve` | `_token` (`reserve_{id}`), `library_id` | Flash + redirection vers mes réservations. |
| POST | `/client/reservations/{id}/cancel` | `client_reservations_cancel` | `Client\ReservationController::cancel` | `_token` (`cancel_reservation_{id}`) | Voter `RESERVATION_CANCEL`, flash, redirection. |

Les erreurs métier (`NoCopyAvailableException`, `LoanLimitReachedException`,
`SubscriptionExpiredException`, `UnpaidPenaltyException`, `DuplicateRequestException`,
`ReservationException`) sont attrapées comme `\DomainException` et affichées en flash `error`.

---

## 3. Espace bibliothécaire (`ROLE_LIBRARIAN`, hérité par `ROLE_ADMIN`)

### 3.1 Tableau de bord et demandes

| Méthode | Chemin | Nom | Contrôleur | Paramètres | Réponse |
|---|---|---|---|---|---|
| GET | `/librarian/dashboard` | `librarian_dashboard` | `Librarian\DashboardController::index` | — | HTML : exemplaires total/dispo/empruntés, prêts en retard + liste (8), demandes en attente (8), réservations prêtes (8), transferts actifs. |
| GET | `/librarian/requests` | `librarian_requests_index` | `Librarian\LoanRequestController::index` | `status`, `library`, `q` | HTML : liste filtrable. |
| GET | `/librarian/requests/{id}` | `librarian_requests_show` | `Librarian\LoanRequestController::show` | `id` | HTML : détail + historique ; voter `LOAN_REQUEST_VIEW`. |
| POST | `/librarian/requests/{id}/process` | `librarian_requests_process` | `Librarian\LoanRequestController::process` | `_token` (`process_request_{id}`), `status` ∈ `approved|rejected|canceled`, `reason?` | Voter `LOAN_REQUEST_PROCESS`, flash, redirection vers le détail. |
| POST | `/librarian/requests/{id}/checkout` | `librarian_requests_checkout` | `Librarian\LoanRequestController::checkout` | `_token` (`checkout_request_{id}`) | Crée le prêt ; flash, redirection. |
| GET | `/librarian/requests/{id}/details` | `librarian_requests_details` | `Librarian\LoanRequestController::details` | `id` | **JSON** (voir §7). |

### 3.2 Prêts

| Méthode | Chemin | Nom | Paramètres | Effet |
|---|---|---|---|---|
| GET | `/librarian/loans` | `librarian_loans_index` | `status`, `library`, `q` | Liste des prêts. |
| POST | `/librarian/loans/{id}/return` | `librarian_loans_return` | `_token` (`return_loan_{id}`), `return_library_id?` | Voter `LOAN_RETURN`, retour + pénalité éventuelle + file. |
| POST | `/librarian/loans/{id}/renew` | `librarian_loans_renew` | `_token` (`renew_loan_{id}`) | Voter `LOAN_RENEW`, prolongation conditionnelle. |
| POST | `/librarian/loans/{id}/lost` | `librarian_loans_lost` | `_token` (`lost_loan_{id}`), `amount_euros`, `reason?` | Clôture + exemplaire perdu + pénalité. |
| POST | `/librarian/loans/{id}/damaged` | `librarian_loans_damaged` | `_token` (`damaged_loan_{id}`), `amount_euros`, `reason?` | Clôture + exemplaire abîmé + pénalité. |

Le montant saisi en euros est converti en centimes (`round(euros * 100)`).

### 3.3 Réservations

| Méthode | Chemin | Nom | Paramètres | Effet |
|---|---|---|---|---|
| GET | `/librarian/reservations` | `librarian_reservations_index` | `status`, `library`, `q` | Liste de la file. |
| POST | `/librarian/reservations/{id}/fulfil` | `librarian_reservations_fulfil` | `_token` (`fulfil_reservation_{id}`) | Transforme une réservation `ready` en prêt. |
| POST | `/librarian/reservations/{id}/expire` | `librarian_reservations_expire` | `_token` (`expire_reservation_{id}`) | Expire une réservation `ready` et sert le suivant. |

### 3.4 Transferts

| Méthode | Chemin | Nom | Paramètres | Effet |
|---|---|---|---|---|
| GET | `/librarian/transfers` | `librarian_transfers_index` | `status`, `library`, `q` | Liste. |
| POST | `/librarian/transfers` | `librarian_transfers_create` | `_token` (`create_transfer`), `copy_id`, `to_library_id` | Crée un transfert `requested`. |
| POST | `/librarian/transfers/{id}/{action}` | `librarian_transfers_transition` | `action` ∈ `approve|ship|receive|cancel`, `_token` (`transfer_{id}`) | Fait avancer ou annule le transfert. |

### 3.5 Catalogue et import

| Méthode | Chemin | Nom | Paramètres | Réponse |
|---|---|---|---|---|
| GET | `/librarian/books` | `librarian_books_index` | `q`, `library`, `category`, `page` | HTML paginé 20. |
| GET | `/librarian/books/search` | `librarian_books_search` | idem | HTML. |
| GET | `/librarian/books/{id}` | `librarian_books_show` | `id` | HTML : édition, exemplaires, disponibilité. |
| GET | `/librarian/books/isbn` | `librarian_books_isbn` | — | HTML : formulaire ISBN. |
| POST | `/librarian/books/isbn/preview` | `librarian_books_isbn_preview` | `_token` (`isbn_preview`), `isbn`, `copies_{libraryId}`, `format` | HTML : aperçu Open Library + exemplaires + éventuel doublon. |
| POST | `/librarian/books/isbn/confirm` | `librarian_books_isbn_confirm` | `_token` (`isbn_confirm`), mêmes champs | Relit Open Library, importe, redirige vers la fiche. |
| GET / POST | `/librarian/books/import` | `librarian_books_import` | GET : formulaire ; POST : `_token` (`isbn_import_batch`), `isbns`, `copies_{libraryId}`, `format` | HTML : rapport par ISBN. |

### 3.6 Autocomplétion et historique adhérents

| Méthode | Chemin | Nom | Paramètres | Réponse |
|---|---|---|---|---|
| GET | `/librarian/api/{type}/search` | `librarian_api_search` | `type` ∈ `author|publisher|category|tag`, `q` | **JSON** `[{id, label}]`, 7 résultats (10 pour `tag`), `[]` si `q` vide. |
| GET | `/librarian/clients` | `librarian_clients_index` | `q`, `active` | HTML : liste d'adhérents. |
| GET | `/librarian/clients/{id}` | `librarian_clients_show` | `id` | HTML : fiche + demandes + prêts. |

---

## 4. Back-office (`ROLE_ADMIN` / `ROLE_LIBRARIAN`)

EasyAdmin fournit le tableau de bord et les écrans CRUD. Le point d'entrée est déclaré par
`#[AdminDashboard(routePath: '/admin', routeName: 'admin')]` dans
`src/Controller/Admin/DashboardController.php`.

| Méthode | Chemin | Nom | Accès | Contenu |
|---|---|---|---|---|
| GET | `/admin` | `admin` | admin + bibliothécaire | Tableau de bord : bibliothèques, œuvres, éditions, exemplaires, adhérents actifs, prêts en cours, demandes en attente, réservations en attente. |
| GET | `/admin/statistics` | `admin_statistics` | `ROLE_ADMIN` (`#[IsGranted]`) | Statistiques filtrables `library`, `from`, `to`. |

Écrans CRUD EasyAdmin (créés/édités/supprimés selon les contrôleurs) :

| Domaine | Contrôleurs |
|---|---|
| Catalogue | `LibraryCrudController`, `WorkCrudController`, `EditionCrudController`, `CopyCrudController`, `AuthorCrudController`, `EditionContributionCrudController`, `PublisherCrudController`, `CategoryCrudController`, `TagCrudController` |
| Circulation | `LoanRequestCrudController`, `LoanCrudController`, `ReservationCrudController`, `PenaltyCrudController`, `TransferCrudController` |
| Comptes | `UserCrudController`, `SubscriptionPlanCrudController`, `SubscriptionCrudController` |
| Paramètres | `SettingCrudController` |

Règles d'accès :

- `^/admin/(user|subscription|setting)` → `ROLE_ADMIN` uniquement.
- Le reste de `^/admin` → `ROLE_ADMIN` ou `ROLE_LIBRARIAN`.
- Les statuts ne sont pas librement éditables dans les formulaires de circulation : ils évoluent
  par les services métier, pour ne pas contourner les règles.

---

## 5. Contrôleurs → services

| Contrôleur | Service(s) appelé(s) |
|---|---|
| `Client\LoanRequestController` | `LoanRequestService` |
| `Client\ReservationController` | `ReservationService` |
| `Client\CatalogueController` / `Librarian\CatalogueController` | `CatalogueService` |
| `Librarian\LoanRequestController` | `LoanRequestService`, `LoanService` |
| `Librarian\LoanController` | `LoanService` |
| `Librarian\ReservationController` | `ReservationService`, `LoanService` |
| `Librarian\TransferController` | `TransferService` |
| `Librarian\IsbnImportController` | `EditionImportService` |
| `Admin\StatisticsController` | `StatisticsService` |
| `ProfileController` | repositories (`Subscription`, `Penalty`, `LoanRequest`, `Reservation`) |

---

## 6. Dépôt : la couche données

Les repositories ne contiennent **que des requêtes** (aucune règle métier) :

| Repository | Méthodes notables |
|---|---|
| `CopyRepository` | `findAvailableForEditionAndLibrary(lock)`, `countAvailableForEditionAndLibrary`, `availabilityByLibrary`, `countByEdition`, `countByStatus`, `countAll` |
| `EditionRepository` | `search(q, library, category, availableOnly, page, perPage)`, `findNeverBorrowed` |
| `LoanRepository` | `countOpenForClient`, `findOpenForClientAndEdition`, `findForIndex`, `findActiveDueBefore`, `countInPeriod`, `mostBorrowedInPeriod`, `activityByLibraryInPeriod` |
| `LoanRequestRepository` | `findOpenForClientAndEdition`, `findForClient`, `findForIndex`, `findPending`, `findApprovedExpired`, `countApprovedForClient` |
| `ReservationRepository` | `findActiveForClientAndEdition`, `findNextWaiting(lock)`, `findWaitingQueue`, `hasActiveForEditionAndLibrary`, `countWaiting`, `countActiveForClient`, `findExpiredReady` |
| `TransferRepository` | `findActiveForCopy`, `findForIndex`, `countActive`, `hasActiveTransfer` |
| `SubscriptionRepository` | `findActiveForClient(client, now)` |
| `PenaltyRepository` | `findOneByLoanAndType`, `hasUnpaidForClient`, `unpaidTotalCents`, `findForClient` |

---

## 7. Contrats JSON

### 7.1 Fiche d'édition — `GET /client/books/{id}/details`

Succès (200) :

```json
{
  "success": true,
  "edition": {
    "id": 12,
    "title": "Les Misérables",
    "isbn": "9782070409228",
    "description": "...",
    "publication_date": "1985-01-01",
    "number_of_pages": 1462,
    "authors": ["Victor Hugo"],
    "availability_per_library": [
      { "library": "CENTRE", "available": 2 },
      { "library": "QUARTIER", "available": 0 }
    ]
  }
}
```

Introuvable (404) :

```json
{ "success": false, "message": "Édition introuvable." }
```

### 7.2 Détail de demande — `GET /librarian/requests/{id}/details`

Succès (200) :

```json
{
  "success": true,
  "request": {
    "id": 33,
    "status": "pending",
    "client": "Ada Lovelace",
    "edition": "Les Misérables",
    "library": "Médiathèque Centrale",
    "requested_at": "2026-11-30T10:00:00+00:00",
    "pickup_expires_at": null,
    "assigned_copy": null
  },
  "history": [
    {
      "status": "pending",
      "created_at": "2026-11-30T10:00:00+00:00",
      "actor": "Ada Lovelace",
      "comment": "Demande créée par l’adhérent."
    }
  ]
}
```

Introuvable (404) : `{ "success": false, "message": "Demande introuvable." }`.

### 7.3 Autocomplétion — `GET /librarian/api/{type}/search?q=...`

```json
[
  { "id": 1, "label": "Victor Hugo" },
  { "id": 9, "label": "Victorien Sardou" }
]
```

`type = author|publisher` renvoie `name` dans `label` ; `category|tag` renvoie `label`. Une requête
vide renvoie `[]` (comportement volontaire pour éviter de charger tout le référentiel).
