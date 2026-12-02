# Médiathèque — Manuel d'architecture et de fonctionnement

Ce dossier décrit, dans l'ordre, **comment l'application a été construite** et **comment elle
fonctionne aujourd'hui**. Il sert de support de démonstration et d'entretien : chaque fichier
répond à une question que l'on peut poser sur le projet (périmètre, modèle, règles, routes,
écrans, architecture, données, tests, décisions).

L'application est un réseau de **deux médiathèques** (deux sites) qui gère un catalogue
(œuvres, éditions, exemplaires), des adhérents et leurs formules d'abonnement, des demandes
d'emprunt, des prêts, des retours, des prolongations, une file de réservation, des pénalités et
des transferts d'exemplaires entre les deux sites.

> Tout ce qui est décrit ici correspond au code livré dans `src/`, `templates/`, `tests/`,
> `k6/`, `monitoring/`, `config/` et `docker/`. Les fichiers `docs/MODELE.md`, `docs/DECISIONS.md` et
> `docs/USE_CASES.md` restent les documents de référence du rendu ; ce manuel les remet en
> perspective pour l'oral.

---

## 1. À lire dans quel ordre

| Fichier | Question à laquelle il répond |
|---|---|
| `00-README.md` | Vue d'ensemble, glossaire, niveaux atteints, ce qui est démontrable. |
| `01-scope-roles-and-libraries.md` | Quel est le besoin, quels sont les deux sites, qui a le droit de faire quoi. |
| `02-data-model.md` | Quelles entités, quels champs, quelles relations, quels enums. |
| `03-business-rules.md` | Quelles règles métier sont garanties, et par quel code. |
| `04-routes-and-controllers.md` | Toutes les URL, méthodes HTTP, contrôleurs et contrats JSON. |
| `05-views-and-templates.md` | Arborescence Twig, écrans par rôle, composants et behaviours front. |
| `06-architecture-and-services.md` | Organisation du code, services, transactions, sécurité, Docker. |
| `07-fixtures-and-tests.md` | Données de démonstration, stratégie de test, checklist de recette. |
| `08-decisions-and-build-journey.md` | Décisions structurantes, ordre de construction, limites et suite. |
| `09-concurrence.md` | Comment les accès concurrents sont gérés : transactions, verrous pessimistes, gardes d'état, limites. |

La **performance** et la **supervision** sont détaillées hors de ce dossier dans `k6-test.md`,
`k6/README.md` et `monitoring/README.md` ; le fichier `07` en donne la synthèse.

---

## 2. Résumé fonctionnel en un paragraphe

Un adhérent se connecte, parcourt le catalogue, consulte la disponibilité **par site**, puis
soit **demande** un emprunt (si un exemplaire est disponible), soit **réserve** l'édition (si tout
est emprunté). Un bibliothécaire traite la demande : il approuve en affectant un exemplaire
disponible (qui passe en *mis de côté*), refuse ou annule, puis enregistre le retrait (création du
prêt et calcul de l'échéance à partir de la formule). Au retour, l'exemplaire redevient
disponible et est immédiatement proposé au premier adhérent de la file de réservation. Les retards
produisent une pénalité idempotente ; les exemplaires perdus ou abîmés clôturent le prêt, quittent
la disponibilité et génèrent une pénalité. Les bibliothécaires peuvent prolonger un prêt (si
personne n'attend), déplacer un exemplaire entre les deux sites et importer une notice depuis Open
Library par ISBN. Un administrateur gère les comptes, les formules, les réglages, les pénalités et
consulte les statistiques.

---

## 3. Stack réellement utilisée

| Élément | Choix |
|---|---|
| Langage | PHP 8.3 (le `composer.json` accepte `>= 8.2`) |
| Framework | Symfony 7.4 |
| Base de données | MySQL 8 |
| ORM / schéma | Doctrine ORM 3.8 + migrations |
| Back-office | EasyAdmin 5 |
| Front | Twig + HTML/CSS simple |
| Tests automatisés | PHPUnit 12 (unitaires, services, parcours, HTTP, commandes) |
| Tests de charge | k6 (scénarios `load`, `stress`, `spike`) |
| Données de démo | DoctrineFixturesBundle + Faker |
| API externe | Open Library via `symfony/http-client` |
| Livraison | Docker Compose : Nginx + PHP-FPM + MySQL, profils `dev` et `prod` |
| Supervision | k6 → InfluxDB 1.8 → Grafana (dashboard « k6 - Médiathèque ») |
| CI | GitHub Actions (lints + PHPUnit sur MySQL 8 ; k6 lancé hors CI) |

---

## 4. Niveaux du sujet et ce qui est livré

Le sujet est cumulatif. Voici la correspondance entre les niveaux et le code.

| Niveau | Thème | Réalisation |
|---|---|---|
| **1** | Modéliser | Entités `Work/Edition/Copy`, `Library`, `User`, `SubscriptionPlan/Subscription`, `LoanRequest/LoanRequestStatusHistory`, `Loan`, `Reservation`, `Penalty`, `Transfer`, `Setting` ; 3 migrations ; fixtures réalistes ; back-office EasyAdmin. |
| **2** | Faire respecter les règles | Services de circulation transactionnels, transitions d'état protégées par les entités, file FIFO, prolongations conditionnelles, pénalités idempotentes, transferts, commandes planifiées, tests. |
| **3** | En faire un produit | Connexion par rôle, espace adhérent, espace bibliothécaire, catalogue avec recherche et filtres, statistiques par période et par site, tableaux de bord. |
| **4** | S'ouvrir au monde | Open Library derrière une interface `BookMetadataProvider`, aperçu puis confirmation, import unitaire et par lot avec rapport par ISBN. |
| **5** | Livrer | `docker compose up`, entrypoint, `INSTALL.md`, `README.md`, CI, profil `prod` et monitoring. |

En complément des niveaux, les **tests de charge k6** (load, stress, spike) et le **monitoring
InfluxDB/Grafana** vérifient la tenue en performance ; ils sont documentés dans
`k6-test.md`, `k6/README.md`, `monitoring/README.md` et le fichier `07` de ce manuel.

---

## 5. Glossaire (vocabulaire métier → nom dans le code)

| Terme métier (interface) | Concept | Entité / enum |
|---|---|---|
| Médiathèque / site | Bibliothèque physique | `Library` |
| Œuvre | Titre abstrait | `Work` |
| Édition | Variante publiée (ISBN) | `Edition` |
| Exemplaire | Objet physique prêté | `Copy` |
| Adhérent | Utilisateur qui emprunte | `User` avec `UserRole::CLIENT` |
| Bibliothécaire | Agent de circulation | `User` avec `UserRole::LIBRARIAN` |
| Administrateur | Gestion des comptes et du paramétrage | `User` avec `UserRole::ADMIN` |
| Formule d'abonnement | Règles de prêt durables | `SubscriptionPlan` |
| Abonnement | Lien daté adhérent ↔ formule | `Subscription` |
| Demande d'emprunt | Intention d'emprunter | `LoanRequest` |
| Historique de demande | Journal append-only des statuts | `LoanRequestStatusHistory` |
| Prêt | Exemplaire réellement remis | `Loan` |
| Prolongation | Report de l'échéance | `LoanRenewal` |
| Réservation | File d'attente sur une édition | `Reservation` |
| Pénalité | Retard, perte, dégradation | `Penalty` |
| Transfert | Déplacement entre deux sites | `Transfer` |
| Réglages | Valeurs globales de repli | `Setting` |

---

## 6. Comportements non négociables (garantis par le code)

1. `/` route chaque utilisateur connecté vers son espace ; un visiteur est renvoyé vers `/login`.
2. Un compte `is_active = false` ne peut pas se connecter (`UserChecker`) et ne peut pas emprunter.
3. Une demande d'emprunt exige : compte actif, abonnement en cours, plafond non atteint, aucune
   pénalité impayée, aucun doublon actif sur la même édition, et un exemplaire disponible (au site
   demandé, sinon un transfert est créé depuis l'autre site, sinon refus et réservation possible).
4. L'approbation exige un exemplaire `available` au site demandé ; elle le passe en
   `reserved_hold`, l'affecte à la demande et fixe l'échéance de retrait.
5. `dueAt = borrowedAt + plan.loanDays` (calcul unique dans `LoanPolicy`).
6. La file de réservation est FIFO par édition et par site ; le retour sert le premier `waiting`.
7. Une prolongation est refusée si une réservation active existe, si le plafond de prolongations
   est atteint ou si une pénalité est impayée.
8. Une pénalité de retard n'est créée qu'une fois par prêt (idempotence).
9. Un exemplaire en transit n'est disponible pour aucun des deux sites.
10. Les transitions d'état invalides lèvent une exception métier dédiée ; il n'existe pas de
    setter public sur les statuts.

---

## 7. Ce qui est démontrable en entretien

- Connexion avec les trois rôles, redirection automatique vers le bon espace.
- Création d'un adhérent + de son abonnement dans le back-office, puis refus d'emprunt sans
  abonnement actif.
- Parcours complet : demande → approbation → retrait → retour, avec historique visible.
- File de réservation : retour d'un exemplaire → premier réservant `ready` → retrait.
- Refus de prolongation quand quelqu'un attend.
- Retard → commande `app:loans:mark-overdue` → statut et pénalité.
- Transfert d'un exemplaire d'un site à l'autre avec indisponibilité pendant le transport.
- Import Open Library (aperçu puis confirmation) et import par lot avec rapport.
- Statistiques : rotation, plus empruntés, jamais empruntés, activité par site.
- Tests de charge k6 : `load` vert (checks 100 %, 0 % d'erreur, p95 ≈ 300 ms en profil `prod`) ;
  `stress`/`spike` exécutés, seuils documentés et résumés JSON conservés dans `k6/logs/`.
- Monitoring : lancer un test avec `--out influxdb=...` et lire le dashboard « k6 - Médiathèque »
  dans Grafana.
- Bascule `dev` ↔ `prod` avec `docker-compose.prod.yml` (PHP-FPM, opcache et Nginx réglés).
- `docker compose up` + `INSTALL.md` sur une machine vierge.

---

## 8. Limites connues (à assumer à l'oral)

Ces points sont documentés dans `docs/USE_CASES.md`, `docs/DECISIONS.md` et `k6-test.md` ; ils
montrent une lecture critique du rendu plutôt qu'un oubli.

1. **Pénalités** : une pénalité impayée bloque bien les emprunts, mais il n'existe pas encore
   d'écran pour la marquer payée ou graciée (`PenaltyService::settle()` / `waive()` existent sans
   route dédiée). Le back-office EasyAdmin permet de modifier son statut.
2. **Retour hors site** : la bibliothèque de retour est enregistrée dans `Loan.returnLibrary`,
   mais `Copy.library` ne change qu'après un transfert réceptionné.
3. **Mise de côté** : l'exemplaire n'est immobilisé qu'à l'approbation, pas à la création de la
   demande. C'est cohérent avec la règle « approuver exige un exemplaire disponible ».
4. **Transfert automatique** : une demande peut créer un transfert, mais son approbation échouera
   tant que le transfert n'est pas réceptionné ; c'est volontaire (on ne prête pas un exemplaire
   absent).
5. **Export Excel** : reporté ; les statistiques sont affichées à l'écran.
6. **Tests de charge en lecture seule** : les scénarios k6 n'écrivent pas de données métier et ne
   provoquent donc pas de concurrence d'écriture ; les verrous pessimistes sont couverts par revue
   de code, pas par un test parallèle.

---

## 9. Où trouver quoi dans le dépôt

| Besoin | Emplacement |
|---|---|
| Entités et transitions d'état | `src/Entity/`, `src/Enum/` |
| Règles métier | `src/Service/` |
| Requêtes | `src/Repository/` |
| Contrôleurs | `src/Controller/` (dont `Admin/` pour EasyAdmin) |
| Droits fins | `src/Security/Voter/`, `src/Security/UserChecker.php` |
| Commandes planifiées | `src/Command/` |
| Données de démonstration | `src/DataFixtures/AppFixtures.php` |
| Vues | `templates/front/`, `templates/admin/`, `templates/security/` |
| Tests | `tests/Unit`, `tests/Service`, `tests/Feature`, `tests/Command`, `tests/Controller` |
| Tests de charge | `k6/` (scénarios + `lib/` + `logs/`), `k6-test.md`, `k6/README.md` |
| Monitoring | `monitoring/` (InfluxDB + Grafana, dashboard k6) |
| Profil prod / performance | `docker-compose.prod.yml`, `docker/php/www.conf`, `docker/php/php-prod.ini`, `docker/nginx/default.conf` |
| Livraison | `docker/`, `docker-compose.yml`, `INSTALL.md` |
| CI | `.github/workflows/ci.yml` |
| Audit qualité / captures | `docs/QA_AUDIT.md`, `docs/screenshots/` |
| Journal des décisions / branches | `docs/DECISIONS.md`, `docs/GitFlow.md` |

---

## 10. Livrables de soumission

Le rendu s'envoie à `pfe@educationmedia.ma` **avant la date limite**. Il comporte quatre pièces :

| # | Livrable | Où / comment le produire |
|---|---|---|
| 1 | Lien du dépôt GitHub **public** | URL du dépôt (branche `develop` à jour). |
| 2 | Sujet choisi | **Sujet 4 — Réseau de deux médiathèques** (voir `docs/USE_CASES.md`). |
| 3 | Note conceptuelle d'une page (PDF) | Rédigée séparément ; s'appuyer sur `README.md` et `docs/USE_CASES.md` pour la synthèse. |
| 4 | **Documentation de la démarche (bonus)** | `docs/ai-track/` — manuel d'architecture et de fonctionnement, lisible directement dans le dépôt. |

Le point 4 est optionnel mais valorisé : il montre la démarche de construction, les décisions et les
vérifications. Elle est consolidée dans `docs/ai-track/`, accessible depuis le dépôt public.
