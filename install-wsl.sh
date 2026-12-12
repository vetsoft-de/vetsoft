#!/bin/bash
# Installation unter Docker/WSL2 (Windows) - siehe INSTALL.md. Prueft
# WSL-spezifische Stolperfallen vorab und fuehrt danach dieselben
# Schritte wie install-linux.sh aus.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "${SCRIPT_DIR}"

if ! grep -qi microsoft /proc/version 2>/dev/null; then
    echo "Warnung: Das hier sieht nicht nach WSL aus (kein 'microsoft' in /proc/version)." >&2
    echo "Falls das kein WSL ist: install-linux.sh direkt verwenden." >&2
fi

case "${SCRIPT_DIR}" in
    /mnt/*)
        echo "Fehler: Repo liegt unter ${SCRIPT_DIR} - also im Windows-Dateisystem (/mnt/...)." >&2
        echo "Das bremst Docker/Postgres unter WSL2 massiv aus. Bitte das Repo stattdessen" >&2
        echo "innerhalb des Linux-Dateisystems klonen (z. B. ~/vetsoft) und von dort" >&2
        echo "erneut starten." >&2
        exit 1
        ;;
esac

if ! docker info >/dev/null 2>&1; then
    echo "Fehler: Docker ist nicht erreichbar." >&2
    echo "Docker Desktop: Settings -> Resources -> WSL Integration fuer diese Distro aktivieren." >&2
    echo "Oder Docker Engine direkt in der Distro installieren und starten." >&2
    exit 1
fi

echo "==> WSL-Checks ok, weiter mit der eigentlichen Installation"
exec "${SCRIPT_DIR}/install-linux.sh"
