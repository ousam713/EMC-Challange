# Tests de charge k6 — Médiathèque

Documentation détaillée des tests de performance [k6](https://k6.io) du projet.
Pour un rappel rapide, voir aussi [`k6/README.md`](k6/README.md).

## 1. Objectif

Les tests vérifient que l'application reste dans des budgets de latence et de
taux d'erreur acceptables sous trois profils de charge :

- **load** : trafic attendu en production ;
- **stress** : montée progressive jusqu'au point de rupture ;
- **spike** : pic soudain puis retour à la normale.

Ils sont **en lecture seule** (navigation, recherche, fiches, API
d'autocomplétion) : aucune donnée métier n'est créée ou modifiée, ce qui rend
les exécutions répétables.

## 2. Prérequis

1. L'application tourne (par défaut sur `http://127.0.0.1:8080`) :

   ```bash
   docker compose up -d
   ```

2. Les fixtures sont chargées :

   ```bash
   docker compose exec php bin/console doctrine:fixtures:load -n
   ```

3. k6 est installé :

   ```bash
   k6 version
   ```

## 3. Mesurer dans des conditions réalistes

Les seuils de latence n'ont de sens qu'en mode `prod` (`APP_ENV=prod`,
`APP_DEBUG=0`, opcache figé, cache Twig préchauffé). Le profil `dev` ajoute le
profiler et de la journalisation qui gonflent artificiellement les temps
(observé : p95 ~11 s en dev contre ~100–300 ms en prod).

Lancer la pile en prod :

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
```

Revenir au mode dev :

```bash
docker compose up -d --build
```

> L'image prod est étiquetée `mediatheque-php:prod`, distincte de l'image dev.
> Toujours utiliser `--build` lors du basculement pour éviter de réutiliser une
> image du mauvais profil.

## 4. Structure des fichiers

```
k6/
├── load-test.js        # scénario de charge nominale
├── stress-test.js      # montée jusqu'au point de rupture
├── spike-test.js       # pic soudain
├── README.md           # mémo rapide
├── lib/
│   ├── config.js       # URL, comptes, mot de passe
│   ├── auth.js         # connexion + persistance de session
│   ├── discovery.js    # récupération d'identifiants d'édition réels (setup)
│   ├── journeys.js     # parcours publics / adhérent / bibliothécaire
│   ├── runner.js       # wrappers + re-connexion de secours
│   └── summary.js      # export JSON + résumé lisible
└── logs/               # journaux avant/après et résumés JSON
```

## 5. Comptes de test et gestion de session

Comptes créés par `src/DataFixtures/AppFixtures.php`, mot de passe `password` :

| Rôle | Comptes |
| --- | --- |
| Adhérents | `client006@mediatheque.test` … `client120@mediatheque.test` |
| Bibliothécaires | `librarian1@mediatheque.test`, `librarian2`, `librarian3` |

Les 5 premiers clients (`client001` … `client005`) sont volontairement inactifs.

**Persistance de session.** k6 ne garantit pas la conservation des cookies de
session d'une itération à l'autre. Sans précaution, chaque requête protégée
après la première itération était redirigée en `302` vers `/login`, ce qui
faisait échouer la majorité des `checks` alors que `http_req_failed` restait à
0 %. `k6/lib/auth.js` corrige cela :

1. après un `POST /login` réussi, les cookies de session sont capturés ;
2. ils sont **réappliqués au début de chaque itération** (opération peu coûteuse,
   sans refaire de `bcrypt`) ;
3. si une page protégée est malgré tout renvoyée vers `/login`, le VU se
   reconnecte une fois et rejoue le parcours (`k6/lib/runner.js`).

**Répartition des comptes.** Les adhérents sont attribués par `__VU` sur la
plage `client006`…`client120`. Les bibliothécaires sont répartis sur les 3
comptes pour éviter que plusieurs VUs partagent la même session PHP (le verrou
de session sérialise les requêtes et crée des latences de queue trompeuses).

**CSRF.** L'application active la protection CSRF « same-origin » de Symfony
7.4 : le `POST /login` doit envoyer `Origin` (ou `Referer`) correspondant à
l'origine. Les helpers envoient donc `Origin: <BASE_URL>` et
`Referer: <BASE_URL>/login`, sans quoi la connexion est refusée (« Jeton CSRF
invalide »).

## 6. Les scénarios

### 6.1 Load — `load-test.js`

Modèle **ouvert** (`ramping-arrival-rate`) : le débit est imposé même quand le
serveur ralentit, ce qui révèle la saturation (un modèle fermé en VUs se
contente de ralentir les itérations et la masque).

| Scénario | Débit cible | Pré-alloués / max VUs |
| --- | --- | --- |
| `anonymous` | 8 itérations/s | 10 / 50 |
| `clients` | 3 itérations/s | 10 / 40 |
| `librarians` | 1 itération/s | 3 / 20 |

Profil : montée 30 s, plateau 2 min, descente 20 s.

| Seuil | Valeur |
| --- | --- |
| `http_req_failed` | `< 1 %` |
| `http_req_duration` | `p(95) < 1000 ms`, `p(99) < 2000 ms` |
| `checks` | `> 99 %` |

### 6.2 Stress — `stress-test.js`

Modèle fermé (`ramping-vus`), paliers 50 → 100 → 200 VUs sur 7 min. Objectif :
observer la dégradation et localiser le point de rupture.

| Seuil | Valeur |
| --- | --- |
| `http_req_failed` | `< 10 %` |
| `http_req_duration` | `p(95) < 3000 ms` |
| `checks` | `> 90 %` |

Le p99 n'est volontairement pas un seuil : au-delà de la capacité, une petite
fraction des requêtes atteint le timeout de 60 s. Le p99 reste présent dans le
résumé JSON pour l'analyse.

### 6.3 Spike — `spike-test.js`

Modèle fermé (`ramping-vus`) : base 5 VUs, saut à 150 VUs en 5 s, maintien
1 min, retour à 5 VUs. Objectif : vérifier que l'application se rétablit.

| Seuil | Valeur |
| --- | --- |
| `http_req_failed` | `< 10 %` |
| `http_req_duration` | `p(95) < 3000 ms` |
| `checks` | `> 90 %` |

### 6.4 Répartition des parcours (stress/spike)

Dans `mixed`, le VU est routé via `__VU % 10` :

- 6/10 : navigation publique ;
- 3/10 : parcours adhérent ;
- 1/10 : parcours bibliothécaire.

## 7. Variables d'environnement

| Variable | Défaut | Description |
| --- | --- | --- |
| `BASE_URL` | `http://127.0.0.1:8080` | URL de base de l'application |
| `K6_PASSWORD` | `password` | Mot de passe des comptes de test |
| `K6_LIBRARIAN_EMAIL` | — | Force un seul compte bibliothécaire (désactive la répartition) |

```bash
BASE_URL=http://127.0.0.1:8080 k6 run k6/load-test.js
```

## 8. Exécution et sorties

```bash
k6 run k6/load-test.js
k6 run k6/stress-test.js
k6 run k6/spike-test.js
```

Chaque exécution :

- affiche un résumé sur la sortie standard ;
- écrit un résumé exploitable dans `k6/logs/<scénario>.summary.json`.

Les journaux de référence sont conservés dans `k6/logs/` :
`<scénario>-before.log` (avant correctifs) et `<scénario>-after.log` (après).

## 9. Interpréter les métriques

- `http_req_failed` : requêtes dont le statut n'est pas attendu. Chaque requête
  déclare ses statuts attendus via `http.expectedStatuses` : un `302` vers
  `/login` sur une page protégée compte donc comme un échec (et non comme un
  succès, comme le fait le comportement par défaut de k6).
- `http_req_duration` : latence des requêtes (p90/p95/p99).
- `checks` : assertions métier (page 200, JSON valide, connexion réussie,
  tableau JSON d'autocomplétion).
- `iterations` : nombre d'itérations complétées.

Le `GET /` renvoie légitimement `302` pour un visiteur anonyme
(`HomeController`) : ce cas est explicitement attendu (`200` ou `302`), les
autres pages attendent `200`.

## 10. Résultats de référence

Machine de mesure : 4 vCPU, ~7,6 Gio de RAM, pile Docker (php-fpm, nginx,
MySQL). Les exécutions `before` ont été faites en mode `dev` avec
`pm.max_children = 5` ; les exécutions `after` en mode `prod` avec les réglages
décrits en section 11.

| Scénario | `checks` avant → après | `http_req_failed` avant → après | p95 avant → après |
| --- | --- | --- | --- |
| load | 35,51 % → **100 %** | 0 % → **0 %** | 11,14 s → **295 ms** |
| stress | 66,25 % → **98,79 %** | 0 % → 2,18 % | 13,46 s → **949 ms** |
| spike | 68,06 % → **98,76 %** | 0 % → 3,11 % | 16,99 s → **1,249 s** |

Lecture :

- le **load** est entièrement vert (checks 100 %, 0 % d'erreur, p99 ~1 s) : la
  correction de session et le passage en prod font passer la latence de ~11 s à
  ~300 ms ;
- **stress/spike** passent leurs seuils mais saturent volontairement la machine :
  `p99 = 60 s` et avertissements `request timeout`. C'est le plafond de charge
  recherché, pas une régression.

## 11. Réglages d'environnement pour la mesure

Appliqués via le profil `prod` :

- `docker/php/Dockerfile` : cible `prod` (`APP_ENV=prod`, `APP_DEBUG=0`) ;
- `docker/php/www.conf` : pool php-fpm `pm.max_children = 20` (au lieu de 5 par
  défaut), `pm.max_requests = 500` ;
- `docker/php/php-prod.ini` : `opcache.validate_timestamps = 0`, cache opcode
  agrandi ;
- `docker/nginx/default.conf` : keepalive FastCGI, gzip, cache statique 30 jours ;
- `docker-compose.prod.yml` : override de la pile.

L'entrypoint exécute `cache:warmup --env=prod` au démarrage du conteneur.

## 12. Monitoring Grafana (optionnel)

Une pile InfluxDB + Grafana est fournie dans `monitoring/` :

```bash
docker compose -f monitoring/docker-compose.yml up -d
k6 run --out influxdb=http://127.0.0.1:8086/k6 k6/load-test.js
./monitoring/start-grafana.sh   # puis http://localhost:3000
```

> La sortie InfluxDB est dépréciée dans k6 v2 (avertissement au démarrage).
> Pour une installation neuve, préférer une sortie Prometheus / OpenTelemetry,
> ou exploiter les résumés JSON de `k6/logs/`.

## 13. Dépannage

| Symptôme | Cause probable | Solution |
| --- | --- | --- |
| `checks` bas, `http_req_failed` à 0 % | sessions non persistées (ancien bug) | vérifier `k6/lib/auth.js` ; le cookie doit être réappliqué à chaque itération |
| `302` vers `/login` sur pages protégées | session perdue ou compte partagé | laisser la re-connexion de secours agir ; répartir les comptes |
| avertissements `request timeout` (60 s) | saturation php-fpm sous stress/spike | comportement attendu ; augmenter `pm.max_children` ou réduire la charge |
| `499` dans les logs nginx | requêtes annulées pendant la descente/interruption | normal en fin de scénario |
| `504` dans les logs nginx | file FastCGI saturée (> 60 s) | réduire la charge ou augmenter la capacité |
| connexion refusée « Jeton CSRF invalide » | en-têtes `Origin`/`Referer` absents | conserver les en-têtes envoyés par `auth.js` |
| latences très élevées | pile laissée en mode `dev` | relancer avec le profil `prod` |

## 14. Checklist avant de conclure un niveau

- [ ] la pile tourne en mode `prod` pour la mesure ;
- [ ] les fixtures sont chargées ;
- [ ] `k6 run k6/load-test.js` est vert (checks > 99 %, erreurs < 1 %) ;
- [ ] les scénarios stress/spike ont été exécutés et les résumés JSON conservés ;
- [ ] les journaux et résumés sont rangés dans `k6/logs/`.
