# 08 — Décisions structurantes et construction du projet

Ce fichier résume **pourquoi** le projet est fait ainsi et **comment** il a été construit. Le journal
complet, daté et versionné, est dans `docs/DECISIONS.md` ; les parcours détaillés sont dans
`docs/USE_CASES.md`. Ici, on garde ce qui se raconte en entretien : les arbitrages, leur
justification, l'ordre suivi et les limites.

---

## 1. Pourquoi ce sujet

Le sujet « réseau de médiathèques » combine trois difficultés intéressantes et vérifiables :

- un **domaine riche** : catalogue à trois niveaux, comptes et formules, circulation, pénalités ;
- des **règles d'état** faciles à casser (disponibilité, files, prolongations, retards) ;
- une **dimension multi-sites** qui oblige à raisonner disponibilité et transferts.

C'est un terrain idéal pour montrer de la modélisation, des transactions et des tests, plutôt qu'une
accumulation d'écrans.

---

## 2. Les cinq questions à trancher

### Q1 — Deux éditions d'un même roman sont-elles la même œuvre ?

**Non.** On distingue `Work` (titre abstrait), `Edition` (variante publiée : ISBN, éditeur,
pagination, couverture, langue, format) et `Copy` (objet physique, rattaché à un site).

- Le prêt et la réservation ciblent l'**édition**, car la disponibilité et les métadonnées en
  dépendent.
- L'œuvre regroupe les éditions pour l'affichage et la recherche.
- Pas de `totalCopies` sur l'édition : la disponibilité se calcule à partir des exemplaires
  `available`.

**Alternative rejetée :** une table `Book` plate, qui ne permet ni de distinguer les éditions, ni de
compter correctement les exemplaires par site.

### Q2 — Un adhérent peut-il réserver un document disponible uniquement dans l'autre site ?

**Oui.** La réservation porte sur l'édition et un **site de retrait**. Elle ne crée pas de transfert
automatique : l'adhérent entre dans la file et sera servi au prochain retour sur ce site.

C'est la **demande d'emprunt** qui crée un transfert lorsqu'un exemplaire est disponible uniquement
dans l'autre site. Ce choix évite de déplacer un exemplaire pour une réservation qui peut être
annulée ou expirée ; le transfert n'est déclenché que lorsqu'un adhérent est réellement prêt à
emprunter.

**Conséquence :** une demande issue d'un transfert reste `pending` et ne peut être approuvée
qu'après réception de l'exemplaire au site demandé.

### Q3 — Combien de temps un document réservé reste-t-il mis de côté une fois revenu ?

**5 jours par défaut.** `ready_until = ready_at + hold_days`, avec `hold_days` surchargé par la
formule et repli sur `reservation_hold_days` des réglages (minimum 1 jour).

À l'expiration, la réservation passe `expired`, l'exemplaire est libéré et proposé au réservant
suivant. La commande `app:reservations:expire` automatise le traitement ; l'écran bibliothécaire
permet aussi de l'expirer manuellement.

**Justification :** assez long pour venir au guichet, assez court pour ne pas bloquer la file.

### Q4 — Comment représenter les auteurs multiples, traducteurs et illustrateurs ?

Avec `Author` + `EditionContribution`, qui porte un `role` (`author`, `co_author`, `translator`,
`illustrator`, `adapter`, `director`, `actor`, `narrator`) et une `position` d'affichage.

- Contrainte d'unicité `(edition_id, author_id, role)` : pas de doublon.
- Un même auteur peut contribuer à plusieurs éditions dans des rôles différents.
- Le modèle couvre aussi les DVD (réalisateur, acteur, narrateur).

**Alternative rejetée :** un champ texte `authors`, impossible à filtrer proprement.

### Q5 — Que faire quand Open Library renvoie des données incomplètes ou différentes ?

Open Library est une **proposition**, jamais une source de vérité :

1. l'ISBN inconnu renvoie « introuvable » et le bibliothécaire peut saisir la fiche à la main ;
2. les champs absents restent vides (aucune invention de pages ou de date) ;
3. les dates sont analysées de façon tolérante (`1985`, `March 1985`, `1985-03-01`) avec repli sur
   l'année ;
4. un échec de récupération d'un auteur n'annule pas la notice ;
5. un ISBN déjà présent est signalé en **conflit**, sans doublon ;
6. l'import par lot traite chaque ISBN indépendamment et produit un rapport
   `importé / introuvable / déjà présent / erreur` sans interrompre le lot ;
7. les sujets Open Library ne créent pas de catégories automatiquement ;
8. l'aperçu est **relu** à la confirmation : aucune valeur d'aperçu n'est reprise du client.

---

## 3. Décisions d'architecture

| Décision | Choix | Pourquoi |
|---|---|---|
| Séparation des responsabilités | Contrôleur fin → Service → Entité/Repository | Règles testables sans HTTP, contrôleurs lisibles. |
| Un utilisateur, un rôle | `User` + `UserRole` (pas d'héritage Doctrine) | CRUD, filtres et statistiques simples. |
| Sites comme entités | `Library` (`CENTRE`, `QUARTIER`) | Le réseau peut grandir ; transferts et stats par site naturels. |
| Formules en données | `SubscriptionPlan` | Aucun `if` par formule ; modifiable sans redéploiement. |
| Demandes vs prêts vs réservations | Trois concepts distincts | Disponibilité, pénalités et prolongations sans ambiguïté. |
| Historique append-only | `LoanRequestStatusHistory` | Audit complet + statut dénormalisé pour les listes. |
| Statuts protégés | Méthodes d'entité, pas de setters publics | Une transition invalide échoue au plus près de la donnée. |
| Transactions | `wrapInTransaction` + verrous pessimistes | Pas de double affectation du dernier exemplaire. |
| Disponibilité dérivée | `Copy.status` + exclusion des transferts actifs | Une seule source de vérité, correcte par site. |
| Réservation FIFO | `reserved_at ASC, id ASC` + `queue_position` | Ordre équitable, position lisible en interface. |
| Horloge injectée | `ClockInterface` | Tests de retard/expiration déterministes. |
| Open Library | Interface + DTO + mapper | API remplaçable, test sans réseau. |
| Tests de charge | k6 + profil `prod` | Mesurer latence et erreurs dans des conditions réalistes, pas en `dev`. |
| Monitoring | InfluxDB 1.8 + Grafana | Visualiser les métriques k6 sans service payant, dashboard versionné. |
| Back-office | EasyAdmin | Écrans CRUD complets en peu de temps, sans réinventer les formulaires. |
| Front | Twig + CSS simple | Pas de dépendance front, focus sur les règles et les tests. |
| Livraison | Docker Compose + profils `dev`/`prod` + `INSTALL.md` | Une seule commande, environnement identique à la CI ; le profil `prod` sert aux mesures. |

### Décisions de détail à connaître

- **Orthographe des statuts** : `canceled` (un `l`) pour les demandes ; `cancelled` (deux `l`) pour
  réservations, transferts et abonnements. Constant dans le code et documenté.
- **Mot réservé MySQL** : la colonne `condition` devient `item_condition` (la propriété reste
  `$condition`).
- **Horodatage** : `TimestampableTrait` avec callbacks `PrePersist` / `PreUpdate`.
- **Locale** : interface et back-office en français.
- **Suppressions** : on privilégie la désactivation d'un compte ou le retrait d'un exemplaire
  (`retired`) à la suppression, pour conserver l'historique.
- **Exports Excel** : reportés ; statistiques à l'écran.
- **Notifications** : hors périmètre (le MVP n'envoie pas d'email métier).

---

## 4. Ordre de construction

Le projet a suivi les niveaux du sujet, en gardant l'application démontrable à chaque étape.

### 2026-11-30 — Niveaux 1 à 3

1. Choix du sujet et lecture du cahier des charges.
2. Modélisation `Work / Edition / Copy`, deux `Library`, comptes et formules.
3. Entités de circulation : demandes, prêts, réservations, pénalités, transferts.
4. Migration initiale (et correction du mot réservé MySQL).
5. Fixtures réalistes (bibliothèques, éditions, exemplaires, adhérents, prêts, demandes,
   réservations, pénalités).
6. Back-office EasyAdmin : tableau de bord, CRUD catalogue/comptes, connexion par rôle.
7. Rédaction de `docs/MODELE.md` et de `docs/DECISIONS.md`.
8. Liaison des demandes et réservations aux exemplaires.
9. Repositories et services de circulation.
10. Sécurité par rôles et voters, trois commandes planifiées.
11. Tests des règles de circulation et de la file.
12. Espace adhérent (catalogue, recherche, demandes, réservations, historique, profil).
13. Espace bibliothécaire (demandes, prêts, réservations, transferts, catalogue, historique).
14. Statistiques, protections de comptes, navigation avec l'utilisateur connecté.
15. Documentation des règles et choix d'un compte de démonstration actif.

### 2026-11-30 — Corrections et CI

1. Création automatique d'un abonnement pour un nouveau client, puis **retrait** après revue : un
   abonnement actif implicite donne un droit d'emprunt sans choix de formule ni de dates. Décision
   tracée dans l'historique Git.
2. Tests d'accès au back-office des demandes.
3. Merges de pull requests dans `develop`, sans supprimer les branches.
4. Ajout du workflow GitHub Actions.
5. Ajout de `docs/USE_CASES.md` et des diagrammes d'état.

### 2026-12-01 — Tests de bout en bout, puis niveaux 4 et 5

1. Extension du support HTTP pour réutiliser les fabriques de données.
2. Tests de parcours adhérent, transfert, pénalité et onboarding administrateur.
3. Tests des commandes avec `--dry-run` et idempotence.
4. Niveau 4 : DTO, interface, client HTTP et mapper Open Library ; `EditionImportService` ;
   aperçu + confirmation ; import par lot avec rapport ; écrans et tests.
5. Niveau 5 : vérification du démarrage Docker complet, rédaction de `INSTALL.md`, mise à jour du
   `README.md`.
6. Hygiène : `.env` et `.env.dev` ne sont plus versionnés ; `.env.example` devient la référence.

### 2026-12-02 — Performance, tests de charge et monitoring

1. Écriture des scénarios k6 `load` / `stress` / `spike`, en **lecture seule** (connexion, catalogue,
   fiches, tableaux de bord, autocomplétion).
2. Correction de la persistance de session (cookies réappliqués par itération) et des en-têtes
   `Origin`/`Referer` exigés par la protection CSRF « same-origin ».
3. Ajout du profil `prod` (`docker-compose.prod.yml`), réglage de PHP-FPM (`pm.max_children = 20`),
   opcache figé et Nginx (keepalive, gzip, cache statique).
4. Mesures avant/après en `dev` puis `prod` : `load` passe de ~11 s à ~300 ms de p95, checks 100 % ;
   `stress`/`spike` documentent le point de rupture (p99 = 60 s sous surcharge volontaire).
5. Conservation des journaux et résumés JSON dans `k6/logs/` ; ajout du monitoring InfluxDB +
   Grafana avec dashboard k6.
6. Documentation : `k6-test.md`, `k6/README.md`, `monitoring/README.md` et ce manuel.

### Branches et commits

Le dépôt suit un flux de type Git Flow, avec des branches conservées :

```
main
└── develop
    ├── feature/domain-enums
    ├── feature/catalog-entities
    ├── feature/circulation-entities
    ├── feature/database-migration
    ├── feature/demo-fixtures
    ├── feature/admin-back-office
    ├── feature/level-2-model-links
    ├── feature/level-2-tests
    ├── feature/level-3-front-office
    ├── feature/open-library-import
    ├── feature/level-5-docker-install
    ├── feature/ui-theme-and-search
    ├── feature/github-actions-ci
    ├── feature/load-tests-k6
    ├── feature/grafana-monitoring
    ├── feature/k6-test
    ├── docs/load-testing-monitoring
    ├── docs/concurrency
    └── fix/...
```

Convention de commit : `type(scope): description` avec `feat`, `fix`, `refactor`, `test`, `docs`,
`chore`, `ci`, `build`, et les scopes `backend`, `frontend`, `database`, `devops`. Les branches ne
sont jamais supprimées, pour garder la trace du travail.

---

## 5. Place de l'IA et vérification

L'IA a servi d'assistant de production (génération de squelettes d'entités, de services, de tests,
de vues et de documentation), jamais de source de vérité. La démarche a consisté à :

1. **découper** le besoin en niveaux et en cas d'usage avant de demander du code ;
2. **imposer** les conventions du dépôt (architecture en couches, enums, exceptions dédiées,
   transactions, CSRF) dans les consignes ;
3. **vérifier** chaque incrément par les tests (`php bin/phpunit`), les lints
   (`lint:container`, `lint:twig`, `lint:yaml`), la CI et, pour la performance, les scénarios k6
   rejoués en profil `prod` ;
4. **corriger ou refuser** ce qui ne respectait pas les règles — l'exemple le plus net est
   l'abonnement créé automatiquement, ajouté puis retiré après revue ;
5. **tracer** les décisions et les allers-retours dans `docs/DECISIONS.md` et dans l'historique Git.

La démarche de construction, les décisions et les allers-retours sont consolidés dans ce manuel
(`docs/ai-track/`), dans `docs/DECISIONS.md` et dans l'historique Git : c'est la trace de référence
du projet. Le point à raconter : l'IA accélère l'écriture, mais la valeur vient du découpage, des
critères d'acceptation et de la vérification systématique.

---

## 6. Ce que je ferais avec une semaine de plus

Par ordre de priorité :

1. **Pénalités** : écran de règlement / grâce côté bibliothécaire (les méthodes existent déjà) et
   recalcul explicite du montant au retour.
2. **Retour hors site** : proposer automatiquement un transfert de l'exemplaire vers son site
   d'origine, ou déplacer `Copy.library` selon une règle claire.
3. **Export `.xlsx`** des statistiques et des listes (clients, bibliothécaires, éditions).
4. **Pagination serveur** des listes de demandes, prêts, réservations et transferts.
5. **Notifications** de réservation prête et de retard (mailer + file).
6. **API REST** en lecture pour le catalogue, si un client mobile est envisagé.
7. **Tests supplémentaires** : test de concurrence réel (deux connexions en parallèle), interface
   EasyAdmin, couverture des stats par site.
8. **Performance** : revue des N+1 sur les listes, index supplémentaires si le volume augmente,
   scénarios k6 d'écriture (une fois la concurrence d'écriture testée).

---

## 7. Résumé à retenir pour l'entretien

- Un modèle à trois niveaux (œuvre/édition/exemplaire) qui rend la disponibilité correcte par site.
- Des formules en données, pas des `if`.
- Des entités qui protègent leurs états et des services transactionnels.
- Une file FIFO équitable, des prolongations conditionnées par l'attente, des pénalités
  idempotentes.
- Des transferts qui excluent l'exemplaire de la disponibilité.
- Un import Open Library prudent (aperçu, confirmation, conflits, rapport par ISBN).
- Des tests sur les règles et les parcours, une CI sur MySQL, une livraison Docker reproductible.
- Des tests de charge k6 (load/stress/spike) et un monitoring InfluxDB/Grafana, mesurés en profil
  `prod` pour des chiffres représentatifs.
- Des limites assumées et documentées plutôt que cachées.
