# lib.sh - gemeinsame Hilfen der Umstellungsskripte (wird per "source" geladen).
# Die Pfade sind per Umgebungsvariable überschreibbar, damit die Skripte gefahrlos gegen
# Attrappen-Verzeichnisse getestet werden können (siehe README.md, Abschnitt "Selbsttest").
UMSTELLUNG=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
# shellcheck source=../gemeinsam.sh
. "$UMSTELLUNG/../gemeinsam.sh"          # setzt REPO und INTEGRATIONEN

UNIT_DIR=${UNIT_DIR:-/etc/systemd/system}
SBIN_DIR=${SBIN_DIR:-/usr/local/sbin}
SAMBA_DIR=${SAMBA_DIR:-/etc/samba}

OK="[ OK ]"; ALT="[ALT ]"; FEHLT="[FEHL]"; INFO="[ .. ]"

# Welche Anbindungen sind auf diesem Server überhaupt in Betrieb? (aus dem Bestand, nicht aus dem Repo;
# -L zählt auch einen hängenden Symlink, wie er nach dem git pull entsteht)
in_betrieb() {  # Name -> 0/1
    case $1 in
        roentgen) [ -f "$UNIT_DIR/mnt-roentgen.mount" ] ;;
        dentvet)  [ -f "$UNIT_DIR/mnt-dentvet.mount" ] ;;
        scilvip)  [ -e "$SBIN_DIR/scilvip-remount.sh" ] || [ -L "$SBIN_DIR/scilvip-remount.sh" ] || [ -f "$UNIT_DIR/scilvip-remount.path" ] ;;
        *) return 1 ;;
    esac
}

# "What=//HOST/FREIGABE" aus einer Mount-Unit -> "HOST FREIGABE"
# Ältere Einrichtungen (roentgen-mount-einrichten.sh vom 16.11.2026) haben mnt-roentgen.mount mit Rechten 600
# (nur root) angelegt. Dann fragen wir systemd: "systemctl show -p What" geht ohne sudo. Nur mit dem echten
# UNIT_DIR (bei Attrappen nicht). Rückgabe 2, wenn nichts zu bekommen ist. 3-umstellen.sh setzt die Unit auf 644.
mount_ziel() {  # Unit-Datei
    local f=$1 what
    if [ -r "$f" ]; then
        what=$(sed -n 's#^What=##p' "$f" | head -n 1)
    elif [ -e "$f" ] && [ "$(dirname "$f")" = /etc/systemd/system ]; then
        what=$(systemctl show -p What --value "$(basename "$f")" 2>/dev/null)
    fi
    [ -n "${what:-}" ] || return 2
    sed -n 's#^//\([^/]*\)/\(.*\)$#\1 \2#p' <<< "$what"
}

# Benutzer, dem das Repo gehört = Benutzer, unter dem VetSoft/der Job läuft
repo_benutzer() { stat -c %U "$REPO"; }
