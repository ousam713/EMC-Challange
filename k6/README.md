# Tests de charge k6 — Médiathèque

Scripts [k6](https://k6.io) pour valider les performances de l'application sous
charge normale, en stress et en pic de trafic.

## Prérequis

1. L'application tourne (par défaut sur `http://127.0.0.1:8080`) :

   ```bash
   docker compose up -d
   ```

2. Les fixtures sont chargées (comptes et catalogue) :

   ```bash
   docker compose exec php bin/console doctrine:fixtures:load -n
   ```

3. k6 est installé : `k6 version`

## Lancer contre un build de production

Les seuils de latence n'ont de sens qu'en mode `prod` (`APP_ENV=prod`,
`APP_DEBUG=0`, opcache figé, cache Twig préchauffé). Le profil `dev` ajoute le
profiler et de la journalisation qui faussent les mesures :

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
```

Les tests sont ensuite lancés de la même façon (voir plus bas). Pour revenir au
mode dev : `docker compose up -d --build`.

## Comptes utilisés

Les scripts s'appuient sur les comptes créés par les fixtures
(`src/DataFixtures/AppFixtures.php`), mot de passe `password` :

- adhérents : `client006@mediatheque.test` … `client120@mediatheque.test`
  (les 5 premiers clients sont volontairement inactifs) ;
- bibliothécaire : `librarian1@mediatheque.test`.

Chaque VU se connecte une fois, conserve les cookies de session renvoyés par le
serveur, puis **les réapplique au début de chaque itération**
(`k6/lib/auth.js`). C'est indispensable : k6 ne garantit pas la persistance des
cookies de session d'une itération à l'autre, ce qui transformait auparavant
chaque requête authentifiée en redirection `302` vers `/login`. Si une requête
protégée est malgré tout renvoyée vers `/login`, le VU se reconnecte une fois et
rejoue le parcours (`k6/lib/runner.js`).

## Variables d'environnement

| Variable              | Défaut                          | Description                         |
| --------------------- | ------------------------------- | ----------------------------------- |
| `BASE_URL`            | `http://127.0.0.1:8080`         | URL de base de l'application         |
| `K6_PASSWORD`         | `password`                      | Mot de passe des comptes de test     |
| `K6_LIBRARIAN_EMAIL`  | `librarian1@mediatheque.test`   | Compte bibliothécaire               |

Exemple :

```bash
BASE_URL=http://127.0.0.1:8080 k6 run k6/load-test.js
```

## Les trois scénarios

| Fichier           | Objectif                                                       | Charge                                                              | Seuils (thresholds)                                  |
| ----------------- | -------------------------------------------------------------- | ------------------------------------------------------------------- | ---------------------------------------------------- |
| `load-test.js`    | Trafic attendu en production (catalogue + back-office)         | modèle ouvert : 8 it/s anonymes, 3 it/s adhérents, 1 it/s biblio     | erreurs < 1 %, p95 < 1 s, p99 < 2 s, checks > 99 %   |
| `stress-test.js`  | Trouver le point de rupture : montée progressive jusqu'à 200 VUs | paliers 50 → 100 → 200                                              | seuils assouplis (erreurs < 10 %, p95 < 3 s) — informatif |
| `spike-test.js`   | Pic soudain (annonce, campagne) puis retour à la normale       | 5 → 150 VUs en 5 s, maintien 1 min                                  | seuils assouplis — vérifie la reprise               |

Le test de charge utilise un **modèle ouvert** (`ramping-arrival-rate`) : le débit
reste imposé même quand le serveur ralentit, ce qui révèle la saturation (un
modèle fermé en VUs se contente de ralentir les itérations et masque le
problème).

Les tests sont **en lecture seule** (navigation, recherche, fiches, API
d'autocomplétion) : aucune donnée métier n'est créée ou modifiée, ce qui rend
les exécutions répétables.

```bash
k6 run k6/load-test.js
k6 run k6/stress-test.js
k6 run k6/spike-test.js
```

Chaque exécution écrit aussi un résumé JSON exploitable dans
`k6/logs/<scénario>.summary.json`.

## Note sur la protection CSRF

L'application active la protection CSRF « same-origin » de Symfony 7.4
(`config/packages/csrf.yaml`). La validation repose sur l'en-tête `Origin`
(ou `Referer`) et non sur la valeur du jeton. Les helpers `k6/lib/auth.js`
envoient donc `Origin: <BASE_URL>` et `Referer: <BASE_URL>/login` lors du
`POST /login`, sans quoi la connexion est refusée (« Jeton CSRF invalide »).

## Interpréter les résultats

- `http_req_failed` : requêtes hors du statut attendu. Chaque requête déclare
  ses statuts attendus (`http.expectedStatuses`) : une redirection `302` vers
  `/login` sur une page protégée compte donc comme un échec ;
- `http_req_duration` : latence (p95/p99) ;
- `checks` : assertions métier (page 200, JSON valide, connexion réussie).

En `stress`/`spike`, le trafic dépasse volontairement la capacité de la machine :
attendez-vous à des `499` (requêtes annulées pendant la descente en charge) et
des `504` (php-fpm saturé) dans les logs nginx. Ces scénarios sont informatifs :
seuls le taux d'erreur et le p95 sont utilisés comme seuils, le p99 du résumé
JSON sert à observer la dégradation.

En environnement `dev` (`APP_DEBUG=1`), les temps sont plus élevés
(recompilation Twig, profiler). Pour des chiffres représentatifs, lancez
l'application avec le profil `prod` décrit plus haut.

## Visualiser dans Grafana

Une stack InfluxDB + Grafana prête à l'emploi est fournie dans `monitoring/`
(voir `monitoring/README.md`). Démarrez InfluxDB, lancez un test en écrivant
dans InfluxDB, puis ouvrez le dashboard « k6 - Médiathèque » dans Grafana :

```bash
docker compose -f monitoring/docker-compose.yml up -d
k6 run --out influxdb=http://127.0.0.1:8086/k6 k6/load-test.js
./monitoring/start-grafana.sh   # puis http://localhost:3000
```

> La sortie InfluxDB est dépréciée dans k6 v2 (avertissement au démarrage).
> Pour une installation neuve, préférez une sortie Prometheus / OpenTelemetry,
> ou les résumés JSON produits dans `k6/logs/`.
