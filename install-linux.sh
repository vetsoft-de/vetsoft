#!/bin/bash
# Installation unter Docker/Linux - siehe INSTALL.md fuer Details zu
# den einzelnen Schritten. Idempotent: bereits vorhandene .env/Config-
# Dateien werden nicht ueberschrieben, damit eingetragene echte Werte
# (Fiskaly-Keys, DB-Zugang) bei einem erneuten Lauf erhalten bleiben.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "${SCRIPT_DIR}"

for cmd in docker; do
    if ! command -v "${cmd}" >/dev/null 2>&1; then
        echo "Fehler: '${cmd}' wurde nicht gefunden. Bitte zuerst installieren (siehe INSTALL.md)." >&2
        exit 1
    fi
done
if ! docker compose version >/dev/null 2>&1; then
    echo "Fehler: 'docker compose' (Compose-Plugin) wurde nicht gefunden." >&2
    exit 1
fi
# Debian/Ubuntu: der Docker-Socket gehoert root:docker - ohne Mitgliedschaft
# in der Gruppe "docker" scheitert jeder Aufruf mit "permission denied while
# trying to connect to the docker API".
if ! docker info >/dev/null 2>&1; then
    if [ -S /var/run/docker.sock ] && [ ! -w /var/run/docker.sock ]; then
        echo "Fehler: Benutzer '$(id -un)' darf den Docker-Dienst nicht ansprechen." >&2
        echo "Einmalig in die Gruppe 'docker' aufnehmen:" >&2
        echo "  sudo usermod -aG docker $(id -un)" >&2
        echo "Danach ab- und wieder anmelden (oder 'newgrp docker') und dieses Skript erneut starten." >&2
    else
        echo "Fehler: Docker-Dienst nicht erreichbar - laeuft er? ('sudo systemctl enable --now docker')" >&2
    fi
    exit 1
fi

copy_if_missing() {
    local src="$1" dst="$2"
    if [ -f "${dst}" ]; then
        echo "  vorhanden, unveraendert: ${dst}"
    else
        cp "${src}" "${dst}"
        echo "  angelegt: ${dst}"
    fi
}

echo "==> Config-Dateien anlegen (falls noch nicht vorhanden)"
copy_if_missing .env.example .env
copy_if_missing vs/vs_office_inc/config.inc.php.default vs/vs_office_inc/config.inc.php
copy_if_missing vs/vs_lib/vs_db_objects_inc.php.template vs/vs_lib/vs_db_objects_inc.php

echo "==> docker compose up -d --build (npm ci fuer node_modules laeuft dabei im node-assets-Container)"
export HOST_UID="$(id -u)"
export HOST_GID="$(id -g)"
docker compose up -d --build

echo "==> composer install im php-fpm-Container (vendor/ aus composer.lock)"
docker compose exec php-fpm-praxis composer install --working-dir=/var/www/html/vs

cat <<'EOF'

Fertig. VS-Office laeuft unter:

    http://localhost:8080/home/login_form.php

Login: vetsoft / vetsoft (Demo-Daten, siehe vs/beispiele.dmp)
EOF
