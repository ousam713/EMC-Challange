#!/usr/bin/env bash
# Lance Grafana (installation locale ~/.local/grafana) en chargeant la
# configuration de provisioning du dépôt (datasource InfluxDB + dashboard k6).
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
GF_HOME="${GF_HOME:-$HOME/.local/grafana}"

if [ ! -x "$GF_HOME/bin/grafana" ]; then
  echo "Grafana introuvable dans $GF_HOME/bin/grafana" >&2
  echo "Définissez GF_HOME ou installez Grafana." >&2
  exit 1
fi

# Grafana résout les chemins de provisioning relativement à son répertoire de
# travail ; on construit donc un répertoire de provisioning temporaire avec des
# chemins absolus, pour que les dashboards du dépôt soient toujours trouvés.
PROV_DIR="${TMPDIR:-/tmp}/mediatheque-grafana-provisioning"
rm -rf "$PROV_DIR"
mkdir -p "$PROV_DIR/datasources" "$PROV_DIR/dashboards"
cp "$ROOT"/monitoring/grafana/provisioning/datasources/*.yml "$PROV_DIR/datasources/"

cat > "$PROV_DIR/dashboards/k6.yml" <<EOF
apiVersion: 1

providers:
  - name: k6
    orgId: 1
    folder: k6
    type: file
    disableDeletion: false
    allowUiUpdates: true
    updateIntervalSeconds: 30
    options:
      path: $ROOT/monitoring/grafana/dashboards
EOF

export GF_PATHS_PROVISIONING="$PROV_DIR"

exec "$GF_HOME/bin/grafana" server --homepath "$GF_HOME" "$@"
