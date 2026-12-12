#!/bin/bash
#
# 2-sichern.sh - Sicherung VOR der Umstellung: backup.sh + Probe-Restore jedes Datenbank-Dumps.
# Erst wenn beides gelingt, gilt die Sicherung als Rückfallebene; 3-umstellen.sh verlangt sie (nicht älter als 24 h).
#
#   bash integrationen/haertung/2-sichern.sh                  Sicherung nach ~/vetsoft-backups
#   bash integrationen/haertung/2-sichern.sh --ziel /mnt/nas  anderes Ziel (besser: anderes Medium als der Server)
#   bash integrationen/haertung/2-sichern.sh --ohne-dateien   nur Datenbanken (schneller; vsdata nicht gesichert)
#   bash integrationen/haertung/2-sichern.sh --lokal          Postgres ohne Docker
#
# Nach Erfolg steht in <ziel>/.letzte-pruefung der Ordner der geprüften Sicherung.
set -u -o pipefail
# shellcheck source=lib.sh
. "$(cd "$(dirname "$(readlink -f "$0")")" && pwd)/lib.sh"

ZIEL=$BACKUP_DIR; ARGS=()
while [ $# -gt 0 ]; do
    case $1 in
        --ziel) shift; ZIEL=$1; ARGS+=(--ziel "$1") ;;
        --ohne-dateien) ARGS+=(--ohne-dateien) ;;
        --lokal) PG_MODUS=lokal; ARGS+=(--lokal) ;;
        -h|--help) sed -n '2,11p' "$0"; exit 0 ;;
        *) abbruch "unbekannte Option: $1" ;;
    esac
    shift
done
FEHLER=0
echo "== 1/2 Sicherung"
AUSGABE=$(bash "$HAERTUNG/backup.sh" "${ARGS[@]}" 2>&1); rc=$?
echo "$AUSGABE"
[ "$rc" = 0 ] || abbruch "Sicherung fehlgeschlagen - nicht umstellen"
ORDNER=$(sed -n 's/^Sicherung fertig: //p' <<< "$AUSGABE" | tail -n 1)
[ -d "$ORDNER" ] || abbruch "Sicherungsordner nicht erkannt"

echo
echo "== 2/2 Probe-Restore (Betrieb bleibt unberührt)"
RESTORE_ARGS=(); [ "$PG_MODUS" = lokal ] && RESTORE_ARGS+=(--lokal)
n=0
for dump in "$ORDNER"/*.dump; do
    [ -e "$dump" ] || continue
    n=$((n + 1))
    R=$(bash "$HAERTUNG/restore.sh" --pruefen "${RESTORE_ARGS[@]}" "$dump" 2>&1); rc=$?
    sed 's/^/   /' <<< "$R"
    [ "$rc" = 0 ] || bad "$(basename "$dump") lässt sich nicht zurückspielen"
done
[ "$n" -gt 0 ] || abbruch "keine Dumps in $ORDNER"
[ "$FEHLER" = 0 ] || abbruch "Probe-Restore fehlgeschlagen - nicht umstellen"
printf '%s\n' "$ORDNER" > "$ZIEL/.letzte-pruefung"
echo
echo "Sicherung geprüft: $ORDNER"
echo "Weiter mit: bash integrationen/haertung/3-umstellen.sh --trocken"
