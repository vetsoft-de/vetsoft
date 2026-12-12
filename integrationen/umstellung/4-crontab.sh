#!/bin/bash
#
# 4-crontab.sh - ersetzt in der crontab des aktuellen Benutzers die alten Pfade
#   .../roentgen-job.sh  ->  <REPO>/integrationen/roentgen/job.sh
#   .../dentvet-job.sh   ->  <REPO>/integrationen/dentvet/job.sh
# Läuft als der Benutzer, dem die crontab gehört (NICHT mit sudo). Ohne Parameter wird nur der Unterschied
# angezeigt; --anwenden schreibt die neue crontab (Sicherung vorher nach ~/crontab-vor-umstellung.txt).
# Idempotent: bereits umgestellte Zeilen bleiben unverändert.
#   bash integrationen/umstellung/4-crontab.sh
#   bash integrationen/umstellung/4-crontab.sh --anwenden
set -u
# shellcheck source=lib.sh
. "$(cd "$(dirname "$(readlink -f "$0")")" && pwd)/lib.sh"
[ "$(id -u)" != 0 ] || { echo "Bitte als normaler Benutzer ausführen (der die crontab besitzt), nicht mit sudo."; exit 1; }

ALT=$(mktemp); NEU=$(mktemp); trap 'rm -f "$ALT" "$NEU"' EXIT
if [ -n "${CRONTAB_DATEI:-}" ]; then cp "$CRONTAB_DATEI" "$ALT"; else crontab -l > "$ALT" 2>/dev/null || : ; fi
[ -s "$ALT" ] || { echo "Die crontab von $(id -un) ist leer - nichts zu tun."; exit 0; }

# Pfad (ohne Leerzeichen) bis einschließlich /roentgen-job.sh bzw. /dentvet-job.sh ersetzen; Kommentare bleiben
sed -E \
    -e "/^[[:space:]]*#/! s#[^[:space:]]*/roentgen-job\.sh#$REPO/integrationen/roentgen/job.sh#" \
    -e "/^[[:space:]]*#/! s#[^[:space:]]*/dentvet-job\.sh#$REPO/integrationen/dentvet/job.sh#" \
    "$ALT" > "$NEU"

if cmp -s "$ALT" "$NEU"; then echo "$OK crontab braucht keine Änderung."; exit 0; fi
echo "== Änderung an der crontab von $(id -un):"
diff -u "$ALT" "$NEU" | tail -n +3 | sed 's/^/   /'
if [ "${1:-}" != "--anwenden" ]; then echo; echo "Nur Vorschau. Übernehmen mit: bash $0 --anwenden"; exit 0; fi

cp "$ALT" "$HOME/crontab-vor-umstellung.txt"
if [ -n "${CRONTAB_DATEI:-}" ]; then cp "$NEU" "$CRONTAB_DATEI"; else crontab "$NEU"; fi
echo "$OK crontab aktualisiert (Sicherung: $HOME/crontab-vor-umstellung.txt)"
echo "Weiter: bash integrationen/umstellung/5-abnahme.sh"
