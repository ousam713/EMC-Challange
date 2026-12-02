# Installation — Médiathèque

Procédure d'installation et d'exploitation de l'application **Médiathèque** (PFE Challenge EMC — Sujet 4), niveau 5.

L'application s'exécute entièrement avec **Docker Compose** : aucun PHP, MySQL ou Composer n'est requis sur la machine hôte.

## Sommaire

- [Prérequis](#prérequis)
- [Démarrage rapide](#démarrage-rapide)
- [Accès à l'application](#accès-à-lapplication)
- [Comptes de démonstration](#comptes-de-démonstration)
- [Variables d'environnement](#variables-denvironnement)
- [Commandes courantes](#commandes-courantes)
- [Tests et qualité](#tests-et-qualité)
- [Tâches planifiées](#tâches-planifiées)
- [Architecture Docker](#architecture-docker)
- [Dépannage](#dépannage)
- [Arrêt et réinitialisation](#arrêt-et-réinitialisation)
- [Remarques de sécurité](#remarques-de-sécurité)

## Prérequis

| Outil | Version minimale |
|---|---|
| Docker Engine | 24 |
| Docker Compose (plugin `docker compose`) | 2.20 |
| Git | facultatif (si le dépôt est déjà disponible) |

Vérification :

```bash
docker --version
docker compose version
```

Les ports suivants doivent être libres sur la machine hôte : **8080** (HTTP) et **3306** (MySQL).

## Démarrage rapide

```bash
# 1. Se placer dans le dépôt
cd mediatheque

# 2. Environnement local (non versionné)
#    Docker crée .env depuis .env.example au démarrage du conteneur PHP.
#    Hors Docker, le créer manuellement :
cp .env.example .env
#    Adapter ensuite .env, ou créer .env.local pour vos surcharges

# 3. Construire les images et démarrer les services
docker compose up -d --build

# 4. Attendre que MySQL soit sain
docker compose ps

# 5. Créer le schéma de base de données
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction

# 6. Charger les données de démonstration
docker compose exec php php bin/console doctrine:fixtures:load --no-interaction
```

L'application est ensuite disponible sur <http://127.0.0.1:8080>.

> **Les étapes 5 et 6 sont obligatoires pour obtenir les données de démonstration.** `docker compose up` seul démarre l'application avec une base vide : sans migration, aucune table n'existe ; sans fixtures, le catalogue et les comptes de démonstration sont absents.

> Sur Linux, si des erreurs de permissions apparaissent sur `var/`, reconstruire en passant l'UID/GID de l'utilisateur courant :
>
> ```bash
> UID="$(id -u)" GID="$(id -g)" docker compose up -d --build
> ```

## Accès à l'application

| Espace | URL |
|---|---|
| Connexion | <http://127.0.0.1:8080/login> |
| Espace adhérent | <http://127.0.0.1:8080/client/dashboard> |
| Espace bibliothécaire | <http://127.0.0.1:8080/librarian/dashboard> |
| Back-office (administration) | <http://127.0.0.1:8080/admin> |
| Statistiques | <http://127.0.0.1:8080/admin/statistics> |

## Comptes de démonstration

Les données de démonstration (`doctrine:fixtures:load`) créent les comptes suivants, à destination des évaluateurs. Le mot de passe est identique pour tous : `password`.

| Rôle | Email | Mot de passe | Espace |
|---|---|---|---|
| Administrateur | `admin@mediatheque.test` | `password` | `/admin` |
| Bibliothécaire | `librarian1@mediatheque.test` | `password` | `/librarian/dashboard` |
| Adhérent | `client006@mediatheque.test` | `password` | `/client/dashboard` |

Les comptes `client001` à `client005` sont désactivés : leur connexion est volontairement refusée pour illustrer la règle « adhésion active ».

> Identifiants de démonstration uniquement. En production, changez les mots de passe et ne versionnez jamais de secrets réels.

## Variables d'environnement

Le fichier `.env` **n'est pas versionné** : il reste propre à chaque machine. Il est créé automatiquement depuis `.env.example` au démarrage du conteneur PHP, ou manuellement hors Docker. `.env.local` (non versionné) le surcharge. Les variables réelles de l'environnement restent prioritaires.

```bash
cp .env.example .env
```

| Variable | Rôle | Valeur par défaut Docker |
|---|---|---|
| `APP_ENV` | Environnement Symfony | `dev` |
| `APP_DEBUG` | Mode debug | `1` |
| `APP_SECRET` | Secret applicatif | `dev-only-change-me` (surcharger en local) |
| `MYSQL_DATABASE` | Nom de la base | `mediatheque` |
| `MYSQL_USER` | Utilisateur MySQL | `app` |
| `MYSQL_PASSWORD` | Mot de passe MySQL | `app` |
| `MYSQL_ROOT_PASSWORD` | Mot de passe root MySQL | `root` |
| `UID` / `GID` | UID/GID du conteneur PHP (Linux) | `1000` |

`docker-compose.yml` injecte automatiquement la bonne `DATABASE_URL` au service `php` (hôte `mysql`, port `3306`). La valeur présente dans `.env` ne sert qu'aux commandes exécutées hors conteneur.

Exemple de personnalisation :

```bash
cat > .env.local <<'EOF'
APP_SECRET=un-secret-long-et-aleatoire
MYSQL_PASSWORD=un-mot-de-passe-solide
EOF

docker compose up -d --build
```

## Commandes courantes

Toutes les commandes Symfony s'exécutent dans le conteneur `php` :

```bash
# Vérifier le schéma Doctrine
docker compose exec php php bin/console doctrine:schema:validate

# Recharger les données de démonstration
docker compose exec php php bin/console doctrine:fixtures:load --no-interaction

# Lister les routes
docker compose exec php php bin/console debug:router

# Vider le cache
docker compose exec php php bin/console cache:clear

# Ouvrir un shell dans le conteneur PHP
docker compose exec php bash

# Suivre les journaux
docker compose logs -f php
```

## Tests et qualité

La base de test `mediatheque_test` est créée automatiquement au premier démarrage de MySQL par le script `docker/mysql/init/01-test-database.sql`.

En environnement `test`, Doctrine ajoute automatiquement le suffixe `_test` au nom de base (`config/packages/doctrine.yaml`, `dbname_suffix`). Les tests utilisent donc `mediatheque_test`, jamais la base de démonstration `mediatheque`. Chaque classe de test recrée le schéma et insère ses propres données (`tests/Support/DatabaseTestCase.php`), sans dépendre des fixtures.

```bash
# Suite de tests complète dans Docker (environnement recommandé)
docker compose exec -e APP_ENV=test php php bin/phpunit

# Lints Symfony, Twig et YAML
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates
docker compose exec php php bin/console lint:yaml config

# Validation de composer.json
docker compose exec php composer validate --no-check-publish
```

Résultat attendu dans Docker : **64 tests, 239 assertions**, verts.

Les tests n'écrivent pas dans la base de démonstration : lancer PHPUnit n'efface pas les données chargées à l'étape 6 et ne nécessite pas de recharger les fixtures ensuite.

L'intégration continue GitHub Actions (`.github/workflows/ci.yml`) rejoue les mêmes vérifications sur MySQL 8 à chaque push ou pull request vers `main` et `develop`.

## Tâches planifiées

Trois commandes d'entretien sont fournies et acceptent l'option `--dry-run`. Elles sont idempotentes et peuvent être relancées sans créer de doublon.

```cron
0 2 * * * php bin/console app:loans:mark-overdue
15 2 * * * php bin/console app:reservations:expire
30 2 * * * php bin/console app:requests:expire-approvals
```

Depuis l'hôte avec Docker :

```bash
docker compose exec php php bin/console app:loans:mark-overdue
docker compose exec php php bin/console app:reservations:expire
docker compose exec php php bin/console app:requests:expire-approvals
```

## Architecture Docker

| Service | Image | Rôle | Port hôte |
|---|---|---|---|
| `nginx` | `nginxinc/nginx-unprivileged:1.27-alpine` | Serveur HTTP, FastCGI vers PHP | `127.0.0.1:8080` |
| `php` | construite depuis `docker/php/Dockerfile` (`target: dev`) | PHP-FPM 8.3 + Composer + extensions | interne `9000` |
| `mysql` | `mysql:8.0` | Base de données | `127.0.0.1:3306` |

- Le code source est monté dans `/var/www/html` (lecture seule pour Nginx, lecture/écriture pour PHP).
- Les données MySQL sont persistées dans le volume nommé `mysql_data`.
- Les conteneurs sont durcis : `read_only`, `cap_drop: ALL`, `no-new-privileges`, `tmpfs` pour les fichiers temporaires.
- `php.ini` désactive l'exposition de PHP, journalise vers la sortie standard et configure OPcache.

```text
Navigateur
   │  http://127.0.0.1:8080
   ▼
nginx ──FastCGI──▶ php-fpm ──▶ mysql
                         └──> var/ (cache, logs)
```

## Dépannage

| Symptôme | Solution |
|---|---|
| `bind: address already in use` sur 8080 ou 3306 | Libérer le port ou adapter le mapping dans `docker-compose.yml`. |
| MySQL redémarre en boucle | Vérifier `docker compose logs mysql` ; réinitialiser avec `docker compose down -v` si le volume est corrompu. |
| `SQLSTATE[HY000] [2002] Connection refused` | Attendre le statut `healthy` (`docker compose ps`) puis relancer la commande. |
| Erreur de permissions sur `var/` | Reconstruire avec `UID=$(id -u) GID=$(id -g) docker compose up -d --build`. |
| Page blanche ou erreur 500 | Consulter `docker compose logs -f php` et `var/log/dev.log`. |
| Modification du code non prise en compte | Le cache Symfony doit être vidé : `docker compose exec php php bin/console cache:clear`. |
| Tests indisponibles (« database not found ») | Vérifier que `mediatheque_test` existe ou relancer `docker compose down -v` puis le démarrage. |
| Identifiants modifiés mais base inchangée | Les variables MySQL ne s'appliquent qu'à la création du volume ; utiliser `docker compose down -v`. |

## Arrêt et réinitialisation

```bash
# Arrêter sans supprimer les données
docker compose down

# Arrêter et supprimer la base de données (destructif)
docker compose down -v

# Reconstruire les images après modification du Dockerfile
docker compose build --no-cache
docker compose up -d
```

## Remarques de sécurité

- La configuration fournie cible un usage **local et démonstratif**. Les mots de passe par défaut (`app`/`root`) doivent être changés via `.env.local` pour tout autre usage.
- MySQL n'est exposé que sur `127.0.0.1`, jamais sur toutes les interfaces.
- En production, servir l'application derrière un reverse proxy HTTPS, définir `APP_ENV=prod` et `APP_DEBUG=0`, et générer un `APP_SECRET` robuste.
- Ne jamais committer `.env.local` ni de secret réel : ces fichiers sont ignorés par Git.
