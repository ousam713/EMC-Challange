# Monitoring k6 — InfluxDB + Grafana

Visualisation des résultats des tests de charge k6 dans Grafana.

```
k6  ──(InfluxDB line protocol)──▶  InfluxDB 1.8  ──(InfluxQL)──▶  Grafana
```

## 1. Démarrer InfluxDB

```bash
docker compose -f monitoring/docker-compose.yml up -d
```

InfluxDB écoute sur `http://127.0.0.1:8086`, base `k6`, authentification
désactivée (usage local uniquement).

## 2. Lancer un test k6 en écrivant dans InfluxDB

Ajoutez `--out influxdb=http://127.0.0.1:8086/k6` à n'importe quel test :

```bash
k6 run --out influxdb=http://127.0.0.1:8086/k6 k6/load-test.js
k6 run --out influxdb=http://127.0.0.1:8086/k6 k6/stress-test.js
k6 run --out influxdb=http://127.0.0.1:8086/k6 k6/spike-test.js
```

Chaque exécution ajoute des points horodatés : consultez le dashboard pendant
ou juste après le test (plage de temps « Last 15 minutes » / « Last 1 hour »).

## 3. Démarrer Grafana avec le dashboard

Lancez Grafana via le script fourni (il branche le provisioning du dépôt) :

```bash
./monitoring/start-grafana.sh
```

> Important : n'utilisez pas `grafana` seul pour ce premier lancement, sinon la
> source de données et le dashboard ne sont pas provisionnés. Une fois créés,
> ils sont persistés dans la base Grafana et restent disponibles aux lancements
> suivants.

Ouvrez <http://localhost:3000>, connectez-vous, puis :
**Dossier `k6` → dashboard « k6 - Médiathèque »**.

## 4. Contenu du dashboard

| Panneau                     | Requête InfluxQL (résumé)                                         |
| --------------------------- | ----------------------------------------------------------------- |
| Utilisateurs virtuels       | `mean(value)` sur `vus`                                           |
| Requêtes HTTP / intervalle  | `sum(value)` sur `http_reqs`                                      |
| Latence p50 / p95 / p99     | `PERCENTILE(value, ...)` sur `http_req_duration`                  |
| Requêtes en échec           | `sum(value)` sur `http_req_failed`                                |
| Checks réussis (%)          | `mean(value) * 100` sur `checks`                                  |
| Itérations / intervalle     | `sum(value)` sur `iterations`                                     |
| Latence p95 par endpoint    | `PERCENTILE(...)` groupé par tag `name`                           |
| Réponses par code de statut | `sum(value)` sur `http_reqs` groupé par tag `status`              |

Les métriques k6 portent un tag `scenario` (`anonymous`, `clients`,
`librarians`, `stress`, `spike`…) : explorez-le dans Grafana (Explore) pour
comparer les scénarios, ou lancez un test à la fois.

## Fichiers

```
monitoring/
├── docker-compose.yml                       # InfluxDB 1.8
├── start-grafana.sh                         # lance Grafana + provisioning
└── grafana/
    ├── provisioning/datasources/influxdb.yml  # source de données
    └── dashboards/k6-mediatheque.json         # dashboard
```

Le script `start-grafana.sh` construit un répertoire de provisioning temporaire
avec des chemins absolus, car Grafana résout les chemins de dashboards
relativement à son répertoire de travail.

## Dépannage

- **Dashboard ou source absents** : Grafana a été lancé sans le script.
  Relancez avec `./monitoring/start-grafana.sh`.
- **Panneaux vides** : élargissez la plage de temps, et vérifiez qu'un test a
  bien été lancé avec `--out influxdb=...`.
- **Mot de passe admin oublié** :
  `~/.local/grafana/bin/grafana cli --homepath ~/.local/grafana admin reset-admin-password <nouveau>`
- **Chiffres peu représentatifs** : l'application tourne en `dev`
  (`APP_DEBUG=1`), donc plus lente. Mesurez de préférence en `prod`.
