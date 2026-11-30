# Médiathèque — Réseau de deux sites

Application de gestion d'un réseau de deux médiathèques, développée pour le **PFE Challenge EMC — Sujet 4**.

## État d'avancement

**Niveau 1 terminé** : modèle de données, migration MySQL, données de démonstration réalistes et back-office.

| Niveau | Sujet | État |
|---|---|---|
| 1 | Modéliser | ✅ Terminé |
| 2 | Faire respecter les règles | ⏳ À venir |
| 3 | En faire un produit | ⏳ À venir |
| 4 | Ouvrir sur Open Library | ⏳ À venir |
| 5 | Livrer avec Docker et `INSTALL.md` | ⏳ À venir |

## Stack

- PHP 8.3 / Symfony 7.4
- MySQL 8
- Doctrine ORM 3 + migrations
- Twig + EasyAdmin 5
- PHPUnit
- Docker Compose (PHP-FPM, Nginx, MySQL)

## Démarrage rapide

```bash
docker compose up -d
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec php php bin/console doctrine:fixtures:load --no-interaction
```

Ouvrir ensuite :

- Back-office : <http://127.0.0.1:8080/login>

### Comptes de démonstration

| Rôle | Email | Mot de passe |
|---|---|---|
| Administrateur | `admin@mediatheque.test` | `password` |
| Bibliothécaire | `librarian1@mediatheque.test` | `password` |
| Bibliothécaire | `librarian2@mediatheque.test` | `password` |
| Adhérent | `client001@mediatheque.test` | `password` |

Les adhérents peuvent se connecter, mais leur espace personnel arrive au niveau 3 ; le back-office est réservé aux rôles administrateur et bibliothécaire.

## Ce qui fonctionne au niveau 1

- Catalogue : œuvres, éditions, exemplaires, auteurs, contributions, éditeurs, catégories et étiquettes.
- Comptes : utilisateurs avec rôles, formules d'abonnement et abonnements.
- Circulation consultable : demandes d'emprunt, prêts, réservations, pénalités et transferts.
- Réglages globaux (durée de prêt, plafond de prêts, mise de côté, pénalité par jour).
- Tableau de bord avec indicateurs clés.
- Connexion sécurisée et accès au back-office selon le rôle.
- Données de démonstration : 2 bibliothèques, 175 éditions, 608 exemplaires, 120 adhérents, 325 prêts, 455 demandes, 65 réservations, 25 pénalités et 15 transferts.

## Prochaines étapes

- **Niveau 2** : services métier et tests — plafond de prêts par formule, réservations FIFO, prolongations conditionnelles, pénalités, exemplaires perdus ou abîmés.
- **Niveau 3** : espace adhérent, catalogue public avec recherche, statistiques.
- **Niveau 4** : import Open Library à l'unité et par lot.
- **Niveau 5** : `INSTALL.md` et environnement Docker finalisé.

## Documentation

- [`docs/MODELE.md`](docs/MODELE.md) — diagramme ERD et choix de modélisation.
- [`docs/DECISIONS.md`](docs/DECISIONS.md) — journal daté des décisions et réponses aux questions du sujet.
- [`docs/GitFlow.md`](docs/GitFlow.md) — organisation des branches et convention de commits.

## Commandes utiles

```bash
# Vérifier le schéma
docker compose exec php php bin/console doctrine:schema:validate

# Recharger les données de démonstration
docker compose exec php php bin/console doctrine:fixtures:load --no-interaction

# Lister les routes
docker compose exec php php bin/console debug:router

# Lancer les tests (niveau 2)
docker compose exec php php bin/phpunit
```

## Convention de commits

Les commits suivent `type(scope): description` avec les types `feat`, `fix`, `refactor`, `test`, `docs`, `chore`, `ci`, `build` et les scopes `backend`, `frontend`, `database`, `devops`.
