#!/bin/bash
#
# einrichten.sh (Zahnröntgen/QuantorDentVet) - einmalig mit sudo ausführen, danach bei Änderungen erneut (idempotent):
#     sudo bash integrationen/dentvet/einrichten.sh                         (nimmt die scil-vIP-Zugangsdaten)
#     sudo bash integrationen/dentvet/einrichten.sh --neues-passwort        (fragt Benutzer und Passwort ab)
#
# VORHER: dentvet.conf.example nach dentvet.conf kopieren und WIN/FREIGABE eintragen
# (siehe integrationen/gemeinsam.sh für die Suchreihenfolge der Konfiguration).
#
# Hängt den Ordner "Database" der QuantorDentVet-Installation (Zahnröntgen, FireCR Dental) schreibgeschützt unter
# /mnt/dentvet ein. QuantorDentVet läuft meist auf demselben Windows-Rechner wie scil vIP, dessen Freigabe
# "scil vIP data" schon unter /mnt/scilvip hängt (docs/scilvip-cifs-mount.md). Diese Freigabe enthält aber
# nur requests/results/reports, der DentVet-Ordner braucht eine eigene.
#
# VORHER AUF DEM WINDOWS-RECHNER (einmalig, als Administrator):
#   Ordner C:\QuantorDentVet 3.0\Database  ->  Rechtsklick > Eigenschaften > Freigabe > Erweiterte Freigabe
#   Freigabename "Database", Berechtigung für den scil-vIP-Benutzer nur "Lesen"
#   (oder in PowerShell:  New-SmbShare -Name Database -Path 'C:\QuantorDentVet 3.0\Database' -ReadAccess <Benutzer>)
# Zeigt die Freigabe auf "C:\QuantorDentVet 3.0" statt auf Database, geht es auch: der Job findet studyDentVet.db
# in /mnt/dentvet und in /mnt/dentvet/Database.
#
# Per systemd-Automount: wird erst beim Zugriff eingehängt und nach 10 Minuten ohne Zugriff wieder ausgehängt.
# Ist der Windows-Rechner aus, schlägt nur der Zugriff fehl, nichts hängt. Aufbau wie integrationen/roentgen/einrichten.sh.
set -euo pipefail
[ "$(id -u)" = 0 ] || { echo "Bitte mit sudo starten."; exit 1; }

# shellcheck source=../gemeinsam.sh
. "$(cd "$(dirname "$(readlink -f "$0")")/.." && pwd)/gemeinsam.sh"
lade_konfig dentvet WIN FREIGABE BENUTZER DENTVET_USER WERKZEUG PG_CONTAINER DB || true
: "${WIN:?WIN fehlt - integrationen/dentvet/dentvet.conf.example nach dentvet.conf kopieren und anpassen}"
FREIGABE=${FREIGABE:-Database}
OWNER=${BENUTZER:-${DENTVET_USER:-$(stat -c %U "$REPO")}}    # Benutzer, unter dem der Job läuft
OWNER_UID=$(id -u "$OWNER"); OWNER_GID=$(id -g "$OWNER")
SKRIPTE=$REPO/integrationen/dentvet
CRED=/etc/samba/dentvet.credentials

if [ "${1:-}" = "--neues-passwort" ] || { [ ! -s "$CRED" ] && [ ! -s /etc/samba/scilvip.credentials ]; }; then
    read -r -p "Windows-Benutzer auf $WIN: " WUSER
    read -r -s -p "Passwort: " PW; echo
    [ -n "$WUSER" ] && [ -n "$PW" ] || { echo "Benutzer/Passwort fehlt."; exit 1; }
    install -d -m 755 /etc/samba
    ( umask 077; printf 'username=%s\npassword=%s\n' "$WUSER" "$PW" > "$CRED" )
    chown root:root "$CRED"; chmod 600 "$CRED"
    unset PW
elif [ ! -s "$CRED" ]; then
    # gleicher Rechner, gleiche Zugangsdaten wie scil vIP
    ( umask 077; cp /etc/samba/scilvip.credentials "$CRED" )
    chown root:root "$CRED"; chmod 600 "$CRED"
    echo "Zugangsdaten von /etc/samba/scilvip.credentials übernommen."
fi

[ -d /mnt/dentvet ] || install -d -m 755 /mnt/dentvet   # nicht anfassen, wenn schon eingehängt (ro)

umask 022
cat > /etc/systemd/system/mnt-dentvet.mount <<EOF
# DentVet-Röntgenbilder vom Windows-Rechner, nur lesen - siehe $SKRIPTE/einrichten.sh
[Unit]
Description=CIFS-Mount QuantorDentVet Database ($WIN, nur lesen)
After=network-online.target
Wants=network-online.target

[Mount]
What=//$WIN/$FREIGABE
Where=/mnt/dentvet
Type=cifs
Options=credentials=$CRED,ro,uid=$OWNER_UID,gid=$OWNER_GID,file_mode=0444,dir_mode=0555,vers=3.0,soft,_netdev
TimeoutSec=20
EOF

cat > /etc/systemd/system/mnt-dentvet.automount <<'EOF'
[Unit]
Description=Automount QuantorDentVet Database

[Automount]
Where=/mnt/dentvet
TimeoutIdleSec=10min

[Install]
WantedBy=multi-user.target
EOF

# --- Remount über Trigger-Datei (Muster wie roentgen/remount.sh, docs/scilvip-cifs-mount.md 8.3) ---
# Der Job (kein root) legt .dentvet-remount-request in vs/vsdata/roentgen/ an, die Path-Unit startet
# remount.sh als root. Das Verzeichnis schaltet zugleich den Menüpunkt Extras -> Röntgenbilder-Import ein.
BASE=$REPO/vs/vsdata/roentgen
install -d -o "$OWNER" -g www-data -m 2775 "$BASE"
ln -sf "$SKRIPTE/remount.sh" /usr/local/sbin/dentvet-remount.sh

cat > /etc/systemd/system/dentvet-remount.service <<'EOF'
[Unit]
Description=DentVet-Freigabe neu einhängen (Trigger aus dentvet/job.sh)

[Service]
Type=oneshot
ExecStart=/usr/local/sbin/dentvet-remount.sh
EOF

cat > /etc/systemd/system/dentvet-remount.path <<EOF
[Unit]
Description=Watch für DentVet-Remount-Trigger

[Path]
PathExists=$BASE/.dentvet-remount-request
Unit=dentvet-remount.service

[Install]
WantedBy=multi-user.target
EOF

chmod 644 /etc/systemd/system/mnt-dentvet.mount /etc/systemd/system/mnt-dentvet.automount
systemctl daemon-reload
systemctl reset-failed mnt-dentvet.mount mnt-dentvet.automount 2>/dev/null || true
systemctl enable mnt-dentvet.automount
systemctl restart mnt-dentvet.automount
systemctl enable --now dentvet-remount.path

echo "== Test"
if ls /mnt/dentvet >/dev/null 2>&1; then
    D=/mnt/dentvet; [ -r "$D/studyDentVet.db" ] || D=/mnt/dentvet/Database
    if [ -r "$D/studyDentVet.db" ]; then
        echo "studyDentVet.db: $(stat -c '%s Bytes, geändert %y' "$D/studyDentVet.db")"
        echo "Untersuchungs-Ordner: $(find "$D" -maxdepth 1 -type d -name '20??-??-??' | wc -l)"
        echo "OK: Freigabe ist unter /mnt/dentvet erreichbar."
        echo
        echo "Crontab von $OWNER (crontab -e):"
        echo "*/15 7-20 * * * /usr/bin/flock -n /tmp/dentvet-job.lock /bin/bash $SKRIPTE/job.sh >> $BASE/dentvet-job.log 2>&1"
    else
        echo "FEHLER: Freigabe verbunden, aber studyDentVet.db nicht gefunden - falscher Ordner freigegeben?"
        ls /mnt/dentvet | head
        exit 1
    fi
else
    echo "FEHLER: /mnt/dentvet nicht erreichbar (Windows-Rechner aus? Freigabe '$FREIGABE' angelegt? Passwort falsch?)."
    journalctl -u mnt-dentvet.mount -n 15 --no-pager || true
    echo "Zugangsdaten neu setzen: sudo bash $0 --neues-passwort"
    exit 1
fi
