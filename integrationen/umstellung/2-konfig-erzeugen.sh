#!/bin/bash
#
# 2-konfig-erzeugen.sh - legt roentgen.conf / dentvet.conf aus den bereits installierten Mount-Units an
# (IP und Freigabename stehen dort in der Zeile "What=//<IP>/<Freigabe>"). Braucht kein sudo (ist die Unit nur für root
# lesbar, kommen die Werte aus "systemctl show"). Überschreibt nichts Vorhandenes. Die erzeugten Dateien stehen in .gitignore.
#   bash integrationen/umstellung/2-konfig-erzeugen.sh            (anlegen)
#   bash integrationen/umstellung/2-konfig-erzeugen.sh --trocken  (nur anzeigen)
set -u
# shellcheck source=lib.sh
. "$(cd "$(dirname "$(readlink -f "$0")")" && pwd)/lib.sh"
TROCKEN=0; [ "${1:-}" = "--trocken" ] && TROCKEN=1
rc=0

schreibe() {  # Ziel, Inhalt
    if [ -e "$1" ]; then echo "$INFO $1 existiert schon - bleibt unverändert"; return; fi
    if [ "$TROCKEN" = 1 ]; then echo "$INFO würde anlegen: $1"; printf '%s\n' "$2" | sed 's/^/        /'; return; fi
    printf '%s\n' "$2" > "$1" && chmod 640 "$1" && echo "$OK angelegt: $1"
}

kopf() { echo "# erzeugt am $(date +%F) aus $1 (Umstellung auf integrationen/, siehe integrationen/umstellung/README.md)"; }

if in_betrieb roentgen && [ -e "$INTEGRATIONEN/roentgen/roentgen.conf" ]; then
    echo "$INFO $INTEGRATIONEN/roentgen/roentgen.conf existiert schon - bleibt unverändert"
elif in_betrieb roentgen; then
    read -r host share <<< "$(mount_ziel "$UNIT_DIR/mnt-roentgen.mount")"
    if [ -z "${host:-}" ]; then echo "$FEHLT Zeile What=//... in mnt-roentgen.mount nicht gefunden"; rc=1
    else schreibe "$INTEGRATIONEN/roentgen/roentgen.conf" "$(kopf mnt-roentgen.mount)
NUC=$host
FREIGABE=$share
SMB_BENUTZER=bilder"; fi
fi

if in_betrieb dentvet && [ -e "$INTEGRATIONEN/dentvet/dentvet.conf" ]; then
    echo "$INFO $INTEGRATIONEN/dentvet/dentvet.conf existiert schon - bleibt unverändert"
elif in_betrieb dentvet; then
    host=""
    read -r host share <<< "$(mount_ziel "$UNIT_DIR/mnt-dentvet.mount")"
    if [ -z "${host:-}" ]; then echo "$FEHLT Zeile What=//... in mnt-dentvet.mount nicht gefunden"; rc=1
    else schreibe "$INTEGRATIONEN/dentvet/dentvet.conf" "$(kopf mnt-dentvet.mount)
WIN=$host
FREIGABE=$share"; fi
fi

in_betrieb scilvip && echo "$INFO scilvip braucht keine Konfigurationsdatei"
echo
[ "$rc" = 0 ] && echo "Weiter: sudo bash integrationen/umstellung/3-umstellen.sh --trocken" || echo "Fehler oben beheben, ggf. die conf von Hand nach der .conf.example anlegen."
exit $rc
