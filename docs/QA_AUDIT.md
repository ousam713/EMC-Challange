# Audit qualité — performances et parcours

Audit réalisé le **2 décembre 2026** sur la stack Docker locale (`http://localhost:8080`), données de démonstration chargées via `doctrine:fixtures:load`.

## Objectif

Vérifier que les pages répondent correctement pour chaque rôle (administrateur, bibliothécaire, adhérent), que les liens et boutons sont câblés vers des routes valides, et relever les métriques de performance front.

## Méthode

- Navigation réelle avec un navigateur (session authentifiée par rôle).
- Vérification du code HTTP de chaque route `GET` et de chaque lien interne.
- Contrôle de la présence du jeton CSRF sur tous les formulaires `POST`.
- Exécution de quelques actions `POST` représentatives (demande, annulation, prolongation).
- Trace de performance Chrome sur chaque tableau de bord.
- Rejeu de la suite PHPUnit dans Docker.

## Performances (LCP / TTFB / délai de rendu)

| Page | Rôle | LCP | TTFB | Délai de rendu | CLS |
|---|---|---|---|---|---|
| `/login` | public | 167 ms | 27 ms | 140 ms | 0,00 |
| `/admin` | administrateur | 488 ms | 136 ms | 352 ms | 0,00 |
| `/librarian/dashboard` | bibliothécaire | 252 ms | 132 ms | 120 ms | 0,00 |
| `/client/dashboard` | adhérent | 214 ms | 91 ms | 124 ms | 0,00 |

Les traces brutes sont conservées dans `docs/screenshots/perf-*.json.gz`. Le back-office administrateur est la page la plus lente (rendu côté serveur plus riche), mais reste sous 500 ms en local. Aucun décalage de mise en page (CLS) n'est observé. La seule ressource bloquante est `css/front.css`.

## Vérification des endpoints

### Administrateur

Toutes les pages testées répondent **200** :

- Tableau de bord : `/admin`
- Index CRUD : `user`, `setting`, `subscription`, `subscription-plan`, `library`, `work`, `edition`, `edition-contribution`, `copy`, `author`, `publisher`, `category`, `tag`, `loan`, `loan-request`, `reservation`, `penalty`, `transfer`
- Pages détail et édition d'un exemplaire de chaque entité
- `/admin/statistics` et `/admin/_ea_ui_kit`

### Bibliothécaire

- 130 liens internes collectés sur les tableaux de bord et listes : **tous en 200/302**.
- Formulaires d'action (demandes, prêts, réservations, transferts, import ISBN) : jeton CSRF présent et action rattachée à une route existante.
- Accès aux routes réservées à l'administrateur (`/admin/user`, `/admin/subscription`, `/admin/setting`) : **403**, comportement attendu.
- Actions `POST` testées : traitement/prolongation (`/librarian/loans/{id}/renew`) → redirection **200**.

### Adhérent

- 30 liens internes collectés : **tous en 200/302**.
- Actions `POST` testées : demande d'emprunt, réservation et annulation → **200**.
- Jeton CSRF présent sur tous les formulaires.

## Tests automatisés

```
docker compose exec -e APP_ENV=test php php bin/phpunit
OK (64 tests, 239 assertions)
```

Les lignes `AccessDeniedHttpException` affichées pendant l'exécution correspondent à des tests d'autorisation volontaires, pas à des échecs.

## Anomalies relevées

| Gravité | Constat | Statut |
|---|---|---|
| Mineure | `GET /favicon.ico` répondait **404** | **Corrigée** : `public/favicon.ico` et `public/favicon.svg` ajoutés et référencés dans `base.html.twig` (réponse 200). |

Aucune erreur serveur (5xx), aucun lien mort, aucun formulaire sans jeton CSRF.

## Références

- Captures par rôle : `docs/screenshots/admin-dashboard.png`, `docs/screenshots/librarian-dashboard.png`, `docs/screenshots/client-dashboard.png`.
- Tests : voir [`tests/README.md`](../tests/README.md).
