# 01 — Périmètre, sites et rôles

## 1. Contexte métier

Le réseau gère **deux médiathèques de quartier** et un volume réaliste de documents (livres, bandes
dessinées, DVD). Les deux sites partagent un même catalogue logique, mais chaque exemplaire
physique appartient à **un seul** site. Le besoin couvre :

- le catalogue : œuvres, éditions et exemplaires répartis entre les deux sites ;
- les adhérents et leurs formules d'abonnement ;
- les emprunts, retours, prolongations et réservations ;
- les pénalités de retard, de perte et de dégradation ;
- le déplacement d'exemplaires d'un site à l'autre (transferts).

Le sujet est découpé en cinq niveaux cumulatifs ; l'application les couvre tous les cinq. Le
manuel `00-README.md` donne la correspondance niveau ↔ code.

---

## 2. Les deux sites

Les sites sont des **entités** (`Library`), pas des constantes codées en dur : le réseau peut
ouvrir un troisième site sans changer le modèle.

| Code | Nom | Adresse de démonstration | Horaires de démonstration |
|---|---|---|---|
| `CENTRE` | Médiathèque Centrale | 12 rue des Lettres | Mardi–Samedi 09:00–19:00 |
| `QUARTIER` | Médiathèque de Quartier | 4 place des Arts | Mercredi–Samedi 10:00–18:00 |

### Règles multi-sites

1. Chaque `Copy` appartient à exactement une `Library`.
2. Un `Loan` conserve le site de retrait (`pickupLibrary`) et le site de retour
   (`returnLibrary`) ; ils peuvent différer.
3. Une `LoanRequest` précise le site de retrait souhaité (`requestedLibrary`).
4. Une `Reservation` porte sur une **édition** et un **site de retrait** ; la file est propre au
   couple (édition, site).
5. Un `Transfer` porte le site d'origine, le site de destination et l'acteur qui l'a demandé.
6. La disponibilité s'affiche **par site** (badge ou compteur par bibliothèque) et la recherche
   peut être filtrée par site.

### Choix assumé : réservation inter-sites

Un adhérent peut réserver une édition qui n'est disponible que dans l'autre site : il entre dans la
file du site de retrait choisi et sera servi au prochain retour sur ce site, ou après un transfert
demandé par un bibliothécaire. La **réservation ne déclenche pas de transfert automatique** ; c'est
la **demande d'emprunt** qui en crée un lorsqu'un exemplaire n'existe que dans l'autre site. Le
détail et la justification sont dans `docs/DECISIONS.md` (question 2) et `08-...`.

---

## 3. Rôles et hiérarchie

Trois rôles, portés par un seul champ `User.role` (`UserRole`). Côté Symfony, la hiérarchie est :

```yaml
ROLE_ADMIN:     [ROLE_LIBRARIAN]
ROLE_LIBRARIAN: [ROLE_CLIENT]
```

Conséquence : un administrateur peut tout ce que peut un bibliothécaire, qui peut tout ce que peut
un adhérent. Les espaces restent séparés par des préfixes d'URL et `access_control`.

| Rôle | Rôle Symfony | Usage |
|---|---|---|
| Administrateur | `ROLE_ADMIN` | Comptes, formules, réglages, catalogue, pénalités, statistiques, back-office. |
| Bibliothécaire | `ROLE_LIBRARIAN` | Circulation : demandes, prêts, réservations, transferts, catalogue, historique adhérents. |
| Adhérent | `ROLE_CLIENT` | Catalogue, demandes, réservations, historique, profil. |

### Matrice des permissions

| Capacité | Adhérent | Bibliothécaire | Administrateur |
|---|---|---|---|
| Se connecter / se déconnecter | oui | oui | oui |
| Voir son profil | oui | oui | oui |
| Parcourir et rechercher le catalogue | oui | oui | oui |
| Voir la disponibilité par site | oui | oui | oui |
| Demander un emprunt | oui | non | non (rôle non adhérent) |
| Réserver une édition | oui | non | non |
| Annuler sa demande `pending` | oui | non | non |
| Annuler sa réservation `waiting`/`ready` | oui | non | non |
| Voir ses demandes / prêts / historique | oui | oui (les siens) | oui (les siens) |
| Traiter une demande (approuver/refuser/annuler) | non | oui | oui |
| Enregistrer un retrait (prêt) | non | oui | oui |
| Enregistrer un retour | non | oui | oui |
| Prolonger un prêt | non | oui | oui |
| Déclarer perdu / abîmé | non | oui | oui |
| Gérer la file de réservation | non | oui | oui |
| Créer / suivre un transfert | non | oui | oui |
| Importer depuis Open Library | non | oui | oui |
| Voir l'historique d'un adhérent | non | oui | oui |
| Gérer les utilisateurs (créer, modifier, désactiver) | non | non | oui |
| Gérer les formules et les abonnements | non | non | oui |
| Modifier les réglages globaux | non | non | oui |
| Voir les statistiques | non | non | oui |

> La restriction « `ROLE_ADMIN` seulement » pour les comptes, abonnements et réglages est appliquée
> à la fois par `access_control` (`^/admin/(user|subscription|setting)`) et par les contrôleurs
> EasyAdmin. Les bibliothécaires peuvent ouvrir `/admin` pour consulter les demandes, mais pas les
> comptes ni les réglages.

---

## 4. Préfixes d'URL et nommage

| Espace | Préfixe | Exemple de route |
|---|---|---|
| Racine / routeur par rôle | `/` | `app_home` |
| Connexion / déconnexion | `/login`, `/logout` | `app_login`, `app_logout` |
| Profil partagé | `/profile` | `profile_show` |
| Adhérent | `/client/...` | `client_dashboard`, `client_requests_index` |
| Bibliothécaire | `/librarian/...` | `librarian_requests_index`, `librarian_loans_index` |
| Back-office | `/admin/...` | `admin` (tableau de bord EasyAdmin) |
| Statistiques | `/admin/statistics` | `admin_statistics` |

`/` ne rend pas de page : il lit le rôle de l'utilisateur connecté et redirige vers
`admin` (admin), `librarian_dashboard` (bibliothécaire) ou `client_dashboard` (adhérent). Un
visiteur est renvoyé vers `app_login`.

---

## 5. Récits utilisateurs et critères d'acceptation

Les critères sont ceux réellement garantis par les contrôleurs et services.

### 5.1 Authentification

- Je me connecte avec email + mot de passe.
  - Succès → `/` puis mon espace selon mon rôle.
  - Échec → retour au formulaire avec un message d'erreur, toujours visiteur.
  - Compte désactivé → connexion refusée (`UserChecker`, message « Votre compte est désactivé. »).
- Je me déconnecte via `/logout`.
- Je consulte mon profil sur `/profile` (le contenu s'adapte au rôle).

### 5.2 Adhérent

- Je vois un tableau de bord avec les compteurs : prêts en cours, demandes en attente, retours,
  retards, réservations prêtes et total des pénalités impayées.
- Je parcours le catalogue paginé (10 par page) avec couverture, titre, auteurs et disponibilité.
- Je filtre par recherche texte, bibliothèque et catégorie.
- J'ouvre une fiche d'édition (`/client/books/{id}`) et je vois la disponibilité par site.
- Je **demande** un emprunt (`POST /client/books/{id}/request`) en choisissant mon site de retrait.
  - Refusé si compte inactif, sans abonnement, plafond atteint, pénalité impayée, doublon, ou
    aucun exemplaire disponible nulle part.
  - Si un exemplaire existe uniquement dans l'autre site, un transfert est créé automatiquement.
- Je **réserve** (`POST /client/books/{id}/reserve`) si tout est emprunté ; je vois ma position.
- Je peux annuler une demande `pending` (`POST /client/requests/{id}/cancel`) et une réservation
  `waiting`/`ready` (`POST /client/reservations/{id}/cancel`).
- Je consulte mes demandes (`/client/requests`) avec filtre de statut et recherche, et le détail
  avec l'historique complet.
- Je consulte mes réservations (`/client/reservations`) avec statut et échéance éventuelle.

### 5.3 Bibliothécaire

- Je vois un tableau de bord : exemplaires total/disponibles/empruntés, prêts en retard, demandes
  en attente, réservations prêtes et transferts actifs.
- Je liste et je filtre les demandes (`/librarian/requests`) par statut, site et texte.
- J'ouvre une demande et je l'**approuve** (affectation d'un exemplaire + échéance de retrait),
  la **refuse** avec motif, ou l'**annule**.
- J'enregistre le **retrait** (`POST /librarian/requests/{id}/checkout`) : crée le prêt.
- J'enregistre un **retour** (`POST /librarian/loans/{id}/return`) en choisissant éventuellement
  la bibliothèque de retour.
- Je **prolonge** un prêt (`POST /librarian/loans/{id}/renew`) si les règles l'autorisent.
- Je déclare un exemplaire **perdu** ou **abîmé** (`.../lost`, `.../damaged`) avec un montant et
  un motif.
- Je consulte la file des réservations, je l'**honore** (`.../fulfil`) ou je l'**expire**
  (`.../expire`).
- Je crée et suis les **transferts** (`/librarian/transfers`, puis `approve`, `ship`, `receive`,
  `cancel`).
- Je **recherche** et je consulte les éditions (`/librarian/books`, `/search`, `/{id}`).
- J'importe une édition par **ISBN** (aperçu puis confirmation) ou par **lot**.
- Je consulte la fiche et l'historique d'un adhérent (`/librarian/clients`, `/{id}`).

### 5.4 Administrateur

- Je vois le tableau de bord back-office avec les compteurs globaux.
- Je gère le catalogue via EasyAdmin (bibliothèques, œuvres, éditions, exemplaires, auteurs,
  contributions, éditeurs, catégories, étiquettes).
- Je gère les utilisateurs (créer, modifier, désactiver, supprimer selon les protections).
- Je gère les formules (`SubscriptionPlan`) et les abonnements (`Subscription`).
- Je consulte les demandes, prêts, réservations, pénalités et transferts.
- Je modifie les réglages globaux (`Setting`).
- Je consulte les statistiques sur `/admin/statistics` : prêts, taux de retard, adhérents actifs,
  durée moyenne, rotation, documents les plus empruntés, jamais empruntés, activité par site, avec
  filtre de site et de période.

### 5.5 Tâches planifiées

- `app:loans:mark-overdue` : marque les prêts échus `overdue` et crée la pénalité de retard.
- `app:reservations:expire` : expire les réservations `ready` non retirées et propose l'exemplaire
  au suivant.
- `app:requests:expire-approvals` : annule les demandes `approved` dont le délai de retrait est
  dépassé.

Chaque commande accepte `--dry-run` et est idempotente.

---

## 6. Périmètre et hors-périmètre

**Dans le périmètre livré :**

- application web rendue côté serveur (Twig) pour les adhérents et bibliothécaires ;
- back-office EasyAdmin pour l'administration ;
- authentification par session, sans inscription publique (les comptes sont créés par un
  administrateur) ;
- MySQL via Doctrine, migrations et fixtures de démonstration ;
- import Open Library à l'unité et par lot ;
- statistiques à l'écran ;
- Docker Compose et `INSTALL.md` ;
- tests unitaires, de service, fonctionnels HTTP et de commandes ;
- tests de charge k6 (load, stress, spike) et monitoring InfluxDB/Grafana.

**Hors périmètre (assumé) :**

- API REST publique pour des tiers (les seules réponses JSON sont la fiche d'édition, le détail
  de demande et l'autocomplétion interne) ;
- paiement en ligne des pénalités (on enregistre le statut, pas la transaction) ;
- notifications email/SMS de réservation ou de retard ;
- export `.xlsx` ;
- application mobile.
