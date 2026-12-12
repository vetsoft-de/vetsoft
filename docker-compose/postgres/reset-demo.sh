#!/bin/bash
# Setzt die vetsoft-Testdatenbank auf einen sauberen Demo-Datensatz zurück
# (5 Besitzer, 7 Tiere, 2 Behandlungen, 3 Rechnungen). Rührt keine
# Stammdaten/Benutzer/Konfiguration an.
#
# Aufruf: ./reset-demo.sh

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="${SCRIPT_DIR}/../.."
SQL_FILE="${SCRIPT_DIR}/../../vs/vs_office_inc/reset-demo-data.sql"
SERVICE="postgres-praxis"
DB="vetsoft"

if [ -z "$(docker compose --project-directory "${PROJECT_DIR}" ps -q "${SERVICE}")" ]; then
    echo "Fehler: Service ${SERVICE} läuft nicht." >&2
    exit 1
fi

echo "Setze Demo-Daten in Datenbank '${DB}' zurück..."
docker compose --project-directory "${PROJECT_DIR}" exec -T "${SERVICE}" psql -U postgres -d "${DB}" < "${SQL_FILE}"
echo "Fertig."
