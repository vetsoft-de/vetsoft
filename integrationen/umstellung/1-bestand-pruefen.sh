#!/bin/bash
#
# 1-bestand-pruefen.sh - zeigt, was auf diesem Server von den Geräte-Anbindungen eingerichtet ist und
# welche Teile noch auf die alten Pfade (Repo-Wurzel) zeigen. Ändert nichts, braucht kein sudo.
#   bash integrationen/umstellung/1-bestand-pruefen.sh
set -u
# shellcheck source=lib.sh
. "$(cd "$(dirname "$(readlink -f "$0")")" && pwd)/lib.sh"

echo "== Repo: $REPO (Besitzer: $(repo_benutzer))"
echo "$INFO Stand: $(git -C "$REPO" log --oneline -1 2>/dev/null)"
if [ -d "$INTEGRATIONEN/roentgen" ]; then echo "$OK neuer Ordner integrationen/ ist vorhanden (git pull war schon)"
else echo "$FEHLT integrationen/ fehlt - zuerst git pull ausführen"; fi
for f in roentgen-job.sh roentgen-remount.sh roentgen-mount-einrichten.sh dentvet-job.sh dentvet-remount.sh \
         dentvet-mount-einrichten.sh roentgen-import.py dentvet-import.py km2dicom.py scilvip-remount.sh; do
    [ -e "$REPO/$f" ] && echo "$ALT alte Datei noch in der Repo-Wurzel: $f (git pull noch nicht gemacht?)"
done
[ -s "$HOME/vor-umstellung.commit" ] && echo "$INFO gemerkter Stand vor dem Pull: $(cat "$HOME/vor-umstellung.commit")"

symlink_pruefen() {  # Name der Datei in SBIN_DIR
    local l=$SBIN_DIR/$1 ziel
    if [ ! -L "$l" ] && [ ! -e "$l" ]; then echo "$FEHLT $l existiert nicht"; return; fi
    ziel=$(readlink -f "$l" 2>/dev/null); local roh; roh=$(readlink "$l" 2>/dev/null)
    if [ ! -e "$l" ]; then echo "$ALT $l -> $roh  (Ziel existiert nicht mehr)"
    elif [[ $ziel == */integrationen/* ]]; then echo "$OK $l -> $ziel"
    else echo "$ALT $l -> $ziel  (alter Pfad)"; fi
}

unit_pfad_pruefen() {  # Unit-Datei, Suchmuster für die Zeile
    local u=$UNIT_DIR/$1 zeile
    [ -f "$u" ] || { echo "$FEHLT $u existiert nicht"; return; }
    zeile=$(grep -E "$2" "$u" | head -n 1)
    if [[ $zeile == *integrationen/* ]]; then echo "$OK $1: ${zeile#*=}"
    else echo "$ALT $1: ${zeile#*=}  (alter Pfad)"; fi
}

cron_pruefen() {  # Muster für alte Schreibweise, Muster für neue
    local alt neu
    alt=$(crontab -l 2>/dev/null | grep -vE '^\s*#' | grep -E "$1" | grep -v integrationen || true)
    neu=$(crontab -l 2>/dev/null | grep -vE '^\s*#' | grep -E "$2" || true)
    [ -n "$neu" ] && echo "$OK crontab ($(id -un)): neue Zeile vorhanden"
    [ -n "$alt" ] && echo "$ALT crontab ($(id -un)): alte Zeile -> $alt"
    [ -z "$alt$neu" ] && echo "$FEHLT crontab ($(id -un)): keine Zeile für den Job (anderer Benutzer? mit sudo -u <Benutzer> crontab -l prüfen)"
}

for n in roentgen dentvet scilvip; do
    echo
    if ! in_betrieb "$n"; then echo "== $n: nicht eingerichtet (wird übersprungen)"; continue; fi
    echo "== $n: in Betrieb"
    case $n in
        roentgen|dentvet)
            if ziel=$(mount_ziel "$UNIT_DIR/mnt-$n.mount"); then
                read -r h s <<< "$ziel"
                echo "$INFO Freigabe laut Mount-Unit: //$h/$s"
            else
                echo "$FEHLT Freigabe aus mnt-$n.mount nicht lesbar (weder Datei noch systemctl show) - conf von Hand anlegen"
            fi
            if [ -f "$INTEGRATIONEN/$n/$n.conf" ] || [ -f "/etc/vetsoft/$n.conf" ]; then echo "$OK Konfiguration $n.conf vorhanden"
            else echo "$FEHLT Konfiguration $n.conf fehlt (Schritt 2)"; fi
            [ -s "$SAMBA_DIR/$n.credentials" ] && echo "$OK Zugangsdaten $SAMBA_DIR/$n.credentials vorhanden (bleiben unverändert)" \
                || echo "$INFO $SAMBA_DIR/$n.credentials nicht lesbar/leer (ohne sudo normal; einrichten.sh fragt sonst danach)"
            symlink_pruefen "$n-remount.sh"
            if [ "$n" = roentgen ]; then unit_pfad_pruefen roentgen-lauf.service '^ExecStart='; cron_pruefen 'roentgen-job\.sh' 'integrationen/roentgen/job\.sh'
            else cron_pruefen 'dentvet-job\.sh' 'integrationen/dentvet/job\.sh'; fi
            ;;
        scilvip)
            symlink_pruefen scilvip-remount.sh      # die systemd-Units zeigen auf den Symlink und bleiben unverändert
            ;;
    esac
done
echo
echo "Alles [ALT]/[FEHL] wird durch die Schritte 2-4 behoben. Weiter: bash integrationen/umstellung/2-konfig-erzeugen.sh"
exit 0
