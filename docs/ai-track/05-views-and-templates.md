# 05 — Vues et templates

L'interface est **rendue côté serveur** avec Twig. Le front est volontairement simple : HTML
sémantique, tableaux et formulaires, une feuille de style unique (`public/css/front.css`) et aucune
dépendance JavaScript obligatoire. Le back-office utilise EasyAdmin et son propre thème, complété
par `public/css/admin.css`.

Ce choix est assumé (décision 18) : le sujet valorise les règles et les tests ; une interface
lisible et rapide à maintenir suffit, sans ajouter de framework front.

---

## 1. Arborescence réelle

```
templates/
├── base.html.twig                      # squelette Symfony par défaut (peu utilisé)
├── security/
│   └── login.html.twig                 # page de connexion
├── front/
│   ├── base.html.twig                  # gabarit commun adhérent + bibliothécaire
│   ├── profile.html.twig               # /profile (adapté au rôle)
│   ├── _partials/
│   │   ├── flash.html.twig             # messages flash
│   │   ├── pagination.html.twig        # pagination du catalogue
│   │   └── status_badge.html.twig      # badge de statut (enum ou chaîne)
│   ├── client/
│   │   ├── dashboard.html.twig
│   │   ├── books/
│   │   │   ├── index.html.twig         # catalogue + recherche
│   │   │   └── show.html.twig          # fiche + demande/réservation
│   │   ├── requests/
│   │   │   ├── index.html.twig
│   │   │   └── show.html.twig
│   │   └── reservations/
│   │       └── index.html.twig
│   └── librarian/
│       ├── dashboard.html.twig
│       ├── books/
│       │   ├── index.html.twig
│       │   ├── show.html.twig
│       │   ├── isbn.html.twig
│       │   ├── isbn_preview.html.twig
│       │   └── import.html.twig
│       ├── requests/
│       │   ├── index.html.twig
│       │   └── show.html.twig
│       ├── loans/
│       │   └── index.html.twig
│       ├── reservations/
│       │   └── index.html.twig
│       ├── transfers/
│       │   └── index.html.twig
│       └── clients/
│           ├── index.html.twig
│           └── show.html.twig
└── admin/
    ├── dashboard.html.twig             # tableau de bord EasyAdmin
    └── statistics/
        └── index.html.twig
```

---

## 2. Gabarits

### 2.1 `front/base.html.twig`

Gabarit commun des espaces adhérent et bibliothécaire.

- En-tête : lien vers `/`, navigation construite avec `is_granted(...)`.
  - Bibliothécaire (et admin, par héritage) : Tableau de bord, Demandes, Prêts, Réservations,
    Transferts, Catalogue, Adhérents.
  - Adhérent : Tableau de bord, Catalogue, Mes demandes, Mes réservations.
  - Admin : en plus, Back-office et Statistiques.
  - Toujours : nom complet + rôle, Mon profil, Déconnexion.
- Corps : `{% include 'front/_partials/flash.html.twig' %}` puis `{% block body %}`.
- Une seule feuille de style : `public/css/front.css`.

### 2.2 `security/login.html.twig`

Page de connexion autonome (carte centrée) : email, mot de passe, bouton, affichage de l'erreur
d'authentification et du dernier identifiant saisi. Le formulaire poste sur `/login` (géré par le
pare-feu, CSRF activé).

### 2.3 `admin/dashboard.html.twig`

Tableau de bord EasyAdmin : cartes d'indicateurs (fournies par `Admin\DashboardController::index`).
Le menu latéral est défini dans `configureMenuItems()` (Catalogue, Circulation, Comptes, Pilotage,
Paramètres).

---

## 3. Partiels partagés

| Partiel | Rôle | Variables |
|---|---|---|
| `_partials/flash.html.twig` | Affiche `app.flashes` en blocs `flash flash-{type}`. | — |
| `_partials/status_badge.html.twig` | Affiche un badge à partir d'un enum (`.value`, `.label`) ou d'une chaîne. | `status` |
| `_partials/pagination.html.twig` | Pagination numérotée qui préserve les filtres via `params|merge({page: n})`. | `nbPages`, `currentPage`, `route`, `params` |

Le badge de statut gère les deux styles d'écriture : `canceled` pour les demandes et `cancelled`
pour les réservations/transferts/abonnements ; c'est cohérent avec les enums.

---

## 4. Écrans adhérent

### 4.1 Tableau de bord — `client/dashboard.html.twig`

Données fournies par `Client\DashboardController::index` :

- `borrowed` (prêts ouverts), `pending`, `returned`, `overdue` ;
- `recent` (5 dernières demandes) ;
- `readyReservations` (réservations prêtes) ;
- `unpaidCents` (total des pénalités impayées).

Sections : compteurs, « Réservations prêtes », « Mes demandes récentes », « Raccourcis » (catalogue,
demandes, réservations, profil).

### 4.2 Catalogue et recherche — `client/books/index.html.twig`

Données : `paginator`, `editions`, `currentPage`, `nbPages`, `availability` (id édition → id site →
nombre), `libraries`, `categories`, `q`, `libraryId`, `categoryId`, `title`.

- Formulaire de filtres GET (`q`, `library`, `category`).
- Cartes d'édition : couverture, titre, auteurs, disponibilité par site.
- Actions par carte : « Demander » et « Réserver » (POST avec CSRF et `library_id`) ; la fiche
  complète est accessible par le titre.
- Pagination 10 par page.

### 4.3 Fiche d'édition — `client/books/show.html.twig`

Données : `edition`, `libraries`, `availability`, `authors`.

- Couverture, titre, ISBN, éditeur, date, pages, catégories, étiquettes, description.
- Disponibilité par site.
- Formulaire « Demander » (si un exemplaire est disponible) et formulaire « Réserver » (si tout est
  emprunté), avec sélection du site de retrait et jeton CSRF `request_{id}` / `reserve_{id}`.

### 4.4 Mes demandes — `client/requests/index.html.twig`

Données : `requests`, `status`, `q`. Filtre statut + recherche. Tableau : édition, date, statut
(badge), échéance de retrait éventuelle, actions (voir, annuler si `pending`). L'annulation est un
`POST` avec CSRF `cancel_request_{id}`.

### 4.5 Détail d'une demande — `client/requests/show.html.twig`

Données : `loanRequest`. Informations sur l'édition et le site, statut courant, échéance, historique
complet (`statusHistory` : statut, date, acteur, commentaire). Bouton d'annulation si `pending`.

### 4.6 Mes réservations — `client/reservations/index.html.twig`

Données : `reservations`, `status`, `q`. Tableau : édition, site, position dans la file, statut,
échéance de retrait (`readyUntil`), action annuler si `waiting`/`ready` (voter + CSRF).

---

## 5. Écrans bibliothécaire

### 5.1 Tableau de bord — `librarian/dashboard.html.twig`

Données : `totalCopies`, `availableCopies`, `borrowedCopies`, `overdueLoans`, `overdueList` (8),
`pendingRequests` (8), `readyReservations` (8), `activeTransfers`.

Sections : compteurs, « Demandes en attente » (avec lien vers le détail), « Réservations prêtes »,
« Prêts en retard ».

### 5.2 Demandes — `librarian/requests/index.html.twig`

Données : `requests`, `libraries`, `status`, `libraryId`, `q`. Filtres statut/site/texte. Tableau :
id, édition, adhérent, site, date, statut, lien détail.

### 5.3 Détail d'une demande — `librarian/requests/show.html.twig`

Données : `loanRequest`. Sections :

- informations édition + adhérent + site ;
- « Traiter la demande » : formulaire `status` ∈ `approved|rejected|canceled` (+ `reason` pour un
  refus), CSRF `process_request_{id}` ;
- « Remise de l'exemplaire » : bouton `checkout` (visible selon le statut/voter), CSRF
  `checkout_request_{id}` ;
- historique complet.

### 5.4 Prêts — `librarian/loans/index.html.twig`

Données : `loans`, `libraries`, `status`, `libraryId`, `q`. Tableau : id, édition, adhérent,
exemplaire, dates, statut, actions :

- retour (sélection éventuelle de la bibliothèque de retour) ;
- prolongation ;
- déclaration perdue / abîmée (montant en euros + motif).

Chaque action est un `POST` avec son propre jeton CSRF.

### 5.5 Réservations — `librarian/reservations/index.html.twig`

Données : `reservations`, `libraries`, `status`, `libraryId`, `q`. Tableau : édition, adhérent, site,
position, statut, échéance. Actions : honorer (si `ready`), expirer (si `ready`).

### 5.6 Transferts — `librarian/transfers/index.html.twig`

Données : `transfers`, `libraries`, `status`, `libraryId`, `q`.

- Formulaire « Demander un transfert » : choix d'un exemplaire disponible et du site de destination.
- Filtres.
- Tableau avec, selon le statut : approuver, expédier, réceptionner, annuler.

### 5.7 Catalogue — `librarian/books/index.html.twig` et `show.html.twig`

- Index : mêmes filtres que l'adhérent, pagination 20 ; boutons « Ajouter par ISBN » et « Importer un
  lot ».
- Fiche : édition, disponibilité par site, tableau des exemplaires (code, site, statut, état,
  emplacement).

### 5.8 Import Open Library

- `isbn.html.twig` : formulaire ISBN + nombre d'exemplaires par site + format ; POST vers
  `librarian_books_isbn_preview` (CSRF `isbn_preview`).
- `isbn_preview.html.twig` : aperçu des champs proposés, signalement d'un ISBN déjà présent, choix
  des exemplaires à créer, bouton de confirmation (CSRF `isbn_confirm`).
- `import.html.twig` : zone de texte multi-ISBN, exemplaires par site, format ; POST vers
  `librarian_books_import` (CSRF `isbn_import_batch`) ; affichage d'un rapport par ISBN
  (importé / introuvable / déjà présent / erreur).

### 5.9 Adhérents — `librarian/clients/index.html.twig` et `show.html.twig`

- Index : recherche texte + filtre actif/inactif ; lien vers la fiche.
- Fiche : identité, statut, demandes et prêts de l'adhérent.

---

## 6. Back-office et statistiques

### 6.1 Dashboard EasyAdmin — `admin/dashboard.html.twig`

Cartes : bibliothèques, œuvres, éditions, exemplaires, adhérents actifs, prêts en cours, demandes en
attente, réservations en attente.

### 6.2 Statistiques — `admin/statistics/index.html.twig`

Données : `libraries`, `libraryId`, `from`, `to`, `period`, `mostBorrowed`, `rotation`,
`neverBorrowed`, `activity`.

- Formulaire de filtres : site, date de début, date de fin.
- Cartes de la période : prêts, retards, taux de retard, adhérents actifs, durée moyenne, rotation.
- Tableaux : documents les plus empruntés, taux de rotation par édition, documents jamais empruntés,
  activité par site.

---

## 7. Contrats de données par template

| Template | Variables attendues |
|---|---|
| `front/profile.html.twig` | `user`, `subscription`, `penalties`, `requests`, `reservations`, `unpaidCents` |
| `front/client/dashboard.html.twig` | `borrowed`, `pending`, `returned`, `overdue`, `recent`, `readyReservations`, `unpaidCents` |
| `front/client/books/index.html.twig` | `title`, `paginator`, `editions`, `currentPage`, `nbPages`, `availability`, `libraries`, `categories`, `q`, `libraryId`, `categoryId` |
| `front/client/books/show.html.twig` | `edition`, `libraries`, `availability`, `authors` |
| `front/client/requests/index.html.twig` | `requests`, `status`, `q` |
| `front/client/requests/show.html.twig` | `loanRequest` |
| `front/client/reservations/index.html.twig` | `reservations`, `status`, `q` |
| `front/librarian/dashboard.html.twig` | `totalCopies`, `availableCopies`, `borrowedCopies`, `overdueLoans`, `overdueList`, `pendingRequests`, `readyReservations`, `activeTransfers` |
| `front/librarian/requests/index.html.twig` | `requests`, `libraries`, `status`, `libraryId`, `q` |
| `front/librarian/requests/show.html.twig` | `loanRequest` |
| `front/librarian/loans/index.html.twig` | `loans`, `libraries`, `status`, `libraryId`, `q` |
| `front/librarian/reservations/index.html.twig` | `reservations`, `libraries`, `status`, `libraryId`, `q` |
| `front/librarian/transfers/index.html.twig` | `transfers`, `libraries`, `status`, `libraryId`, `q` |
| `front/librarian/books/index.html.twig` | `paginator`, `editions`, `currentPage`, `nbPages`, `availability`, `libraries`, `categories`, `q`, `libraryId`, `categoryId` |
| `front/librarian/books/show.html.twig` | `edition`, `copies`, `authors`, `availability`, `libraries` |
| `front/librarian/books/isbn.html.twig` | `libraries`, `formats` |
| `front/librarian/books/isbn_preview.html.twig` | `metadata`, `format`, `copies`, `libraries`, `existing` |
| `front/librarian/books/import.html.twig` | `libraries`, `formats`, `report`, `isbns` |
| `front/librarian/clients/index.html.twig` | `clients`, `q`, `active` |
| `front/librarian/clients/show.html.twig` | `client`, `requests`, `loans` |
| `admin/dashboard.html.twig` | `stats` |
| `admin/statistics/index.html.twig` | `libraries`, `libraryId`, `from`, `to`, `period`, `mostBorrowed`, `rotation`, `neverBorrowed`, `activity` |
| `security/login.html.twig` | `last_username`, `error` |

---

## 8. Comportements front

- **Aucune confirmation JavaScript** : la confirmation est portée par le libellé du bouton et par
  le fait que chaque action est un formulaire `POST` explicite.
- **CSRF systématique** sur les formulaires mutants ; un jeton absent ou invalide ne change rien et
  affiche un flash d'erreur.
- **Accessibilité minimale** : `label` sur les champs, en-têtes de tableaux, contrastes simples.
- **Dates** : format `d/m/Y` (et `d/m/Y H:i` pour la dernière connexion) ; montants en euros avec
  `number_format(2, ',', ' ')`.
- **Pas de JavaScript applicatif** : pas de Stimulus/Turbo, pas d'AJAX côté écrans. Les endpoints
  JSON existent pour un usage interne et pourraient alimenter une modale plus tard.
- **Navigation par rôle** : un même gabarit sert les deux espaces ; les liens sont conditionnés par
  `is_granted`.
