#!/bin/bash
#
# einrichten.sh (Röntgen/ImagePilot) - einmalig mit sudo ausführen, danach bei Änderungen erneut (idempotent):
#     sudo bash integrationen/roentgen/einrichten.sh                        (fragt das Passwort verdeckt ab)
#     sudo bash integrationen/roentgen/einrichten.sh --passwort-datei ~/pw  (Passwort steht in ~/pw)
#     sudo bash integrationen/roentgen/einrichten.sh --neues-passwort       (ersetzt ein gespeichertes Passwort)
#
# VORHER: roentgen.conf.example nach roentgen.conf kopieren und NUC/FREIGABE/SMB_BENUTZER eintragen
# (siehe integrationen/gemeinsam.sh für die Suchreihenfolge der Konfiguration).
#
# Hängt die Röntgen-Freigabe des ImagePilot-Rechners (mit den Ordnern Image, Header, DB\KIMDB-Zuordnung.txt)
# schreibgeschützt unter /mnt/roentgen ein. Per systemd-Automount: wird erst beim Zugriff eingehängt und nach
# 10 Minuten ohne Zugriff wieder ausgehängt. Ist der Rechner bzw. ImagePilot aus, schlägt nur der Zugriff
# fehl, nichts hängt. Aufbau wie beim scil-vIP-Mount (docs/scilvip-cifs-mount.md).
#
# Das Passwort des Samba-Benutzers steht auf dem ImagePilot-Rechner (Freigabe-Einrichtung dort). Es wird
# hier abgefragt und nur in /etc/samba/roentgen.credentials (root, 600) gespeichert.
set -euo pipefail
[ "$(id -u)" = 0 ] || { echo "Bitte mit sudo starten."; exit 1; }

# shellcheck source=../gemeinsam.sh
. "$(cd "$(dirname "$(readlink -f "$0")")/.." && pwd)/gemeinsam.sh"
lade_konfig roentgen NUC FREIGABE SMB_BENUTZER BENUTZER DICOM_DIR WERKZEUG PG_CONTAINER DB || true
: "${NUC:?NUC fehlt - integrationen/roentgen/roentgen.conf.example nach roentgen.conf kopieren und anpassen}"
FREIGABE=${FREIGABE:-Roentgenbilder}
SMB_BENUTZER=${SMB_BENUTZER:-bilder}
OWNER=${BENUTZER:-$(stat -c %U "$REPO")}        # Benutzer, unter dem der Job läuft
OWNER_UID=$(id -u "$OWNER"); OWNER_GID=$(id -g "$OWNER"); OWNER_GRP=$(id -gn "$OWNER")
OWNER_HOME=$(getent passwd "$OWNER" | cut -d: -f6)
CRED=/etc/samba/roentgen.credentials
SKRIPTE=$REPO/integrationen/roentgen

PWDATEI=""
if [ "${1:-}" = "--passwort-datei" ]; then
    # Passwort in einer Datei (erste Zeile) - z. B. mit nano sichtbar abgetippt und geprüft.
    # Die Datei wird nach erfolgreichem Test gelöscht.
    PWDATEI=${2:?Pfad zur Passwort-Datei fehlt}
    PW=$(head -n 1 "$PWDATEI" | tr -d '\r\n')
fi
if [ -n "$PWDATEI" ] || [ ! -s "$CRED" ] || [ "${1:-}" = "--neues-passwort" ]; then
    [ -n "$PWDATEI" ] || { read -r -s -p "Passwort für Samba-Benutzer '$SMB_BENUTZER' auf $NUC: " PW; echo; }
    [ -n "$PW" ] || { echo "Kein Passwort eingegeben."; exit 1; }
    install -d -m 755 /etc/samba
    ( umask 077; printf 'username=%s\npassword=%s\n' "$SMB_BENUTZER" "$PW" > "$CRED" )   # umask nur hier, Units bleiben 644
    chown root:root "$CRED"; chmod 600 "$CRED"
    unset PW
fi

[ -d /mnt/roentgen ] || install -d -m 755 /mnt/roentgen   # nicht anfassen, wenn schon eingehängt (ro)

umask 022
cat > /etc/systemd/system/mnt-roentgen.mount <<EOF
# Röntgenbilder vom ImagePilot-Rechner, nur lesen - siehe $SKRIPTE/einrichten.sh
[Unit]
Description=CIFS-Mount Röntgenbilder ($NUC, nur lesen)
After=network-online.target
Wants=network-online.target

[Mount]
What=//$NUC/$FREIGABE
Where=/mnt/roentgen
Type=cifs
Options=credentials=$CRED,ro,uid=$OWNER_UID,gid=$OWNER_GID,file_mode=0444,dir_mode=0555,vers=3.0,soft,_netdev
TimeoutSec=20
EOF

cat > /etc/systemd/system/mnt-roentgen.automount <<'EOF'
[Unit]
Description=Automount Röntgenbilder (ImagePilot)

[Automount]
Where=/mnt/roentgen
TimeoutIdleSec=10min

[Install]
WantedBy=multi-user.target
EOF

# --- Remount und Job-Start über Trigger-Dateien (Muster wie integrationen/scilvip/remount.sh, docs/scilvip-cifs-mount.md 8.3) ---
# vs/vsdata/roentgen: Status/Trigger-Dateien. www-data (Container, gid 33) legt dort die Trigger an,
# der Job (Benutzer $OWNER) schreibt .lauf-status und job.log. Punktdateien und *.log sperrt nginx (default.conf).
# Das Verzeichnis ist zugleich der Schalter, der den Menüpunkt Extras -> Röntgenbilder-Import einblendet.
BASE=$REPO/vs/vsdata/roentgen
install -d -o "$OWNER" -g www-data -m 2775 "$BASE"
ln -sf "$SKRIPTE/remount.sh" /usr/local/sbin/roentgen-remount.sh

cat > /etc/systemd/system/roentgen-remount.service <<'EOF'
[Unit]
Description=Röntgen-Freigabe neu einhängen (Trigger aus job.sh bzw. VetSoft)

[Service]
Type=oneshot
ExecStart=/usr/local/sbin/roentgen-remount.sh
EOF

cat > /etc/systemd/system/roentgen-remount.path <<EOF
[Unit]
Description=Watch für Röntgen-Remount-Trigger

[Path]
PathExists=$BASE/.remount-request
Unit=roentgen-remount.service

[Install]
WantedBy=multi-user.target
EOF

# Der Job liest die Konfiguration selbst (roentgen.conf); VS_INTEGRATION_CONF reicht einen abweichenden Ort durch.
cat > /etc/systemd/system/roentgen-lauf.service <<EOF
[Unit]
Description=Röntgen-Job sofort ausführen (Button in VetSoft)

[Service]
Type=oneshot
User=$OWNER
Group=$OWNER_GRP
Environment=HOME=$OWNER_HOME
${VS_INTEGRATION_CONF:+Environment=VS_INTEGRATION_CONF=$VS_INTEGRATION_CONF}
ExecStartPre=/bin/rm -f $BASE/.lauf-request
ExecStart=/usr/bin/flock -n /tmp/roentgen-job.lock /bin/bash $SKRIPTE/job.sh
StandardOutput=append:$BASE/job.log
StandardError=append:$BASE/job.log
EOF

cat > /etc/systemd/system/roentgen-lauf.path <<EOF
[Unit]
Description=Watch für Röntgen-Job-Trigger aus VetSoft

[Path]
PathExists=$BASE/.lauf-request
Unit=roentgen-lauf.service

[Install]
WantedBy=multi-user.target
EOF

chmod 644 /etc/systemd/system/mnt-roentgen.mount /etc/systemd/system/mnt-roentgen.automount
systemctl daemon-reload
systemctl reset-failed mnt-roentgen.mount mnt-roentgen.automount 2>/dev/null || true
systemctl enable mnt-roentgen.automount
systemctl restart mnt-roentgen.automount
systemctl enable --now roentgen-remount.path roentgen-lauf.path

echo "== Test"
if ls /mnt/roentgen >/dev/null 2>&1; then
    for d in Image Header DB; do
        printf '%-7s %s Dateien\n' "$d" "$(ls /mnt/roentgen/$d 2>/dev/null | wc -l)"
    done
    ls -la /mnt/roentgen/DB/KIMDB-Zuordnung.txt
    echo "OK: Freigabe ist unter /mnt/roentgen erreichbar."
    echo
    echo "Crontab von $OWNER (crontab -e):"
    echo "*/15 7-20 * * * /usr/bin/flock -n /tmp/roentgen-job.lock /bin/bash $SKRIPTE/job.sh >> $BASE/job.log 2>&1"
    if [ -n "$PWDATEI" ]; then shred -u "$PWDATEI" 2>/dev/null || rm -f "$PWDATEI"; echo "Passwort-Datei $PWDATEI gelöscht."; fi
else
    echo "FEHLER: /mnt/roentgen nicht erreichbar (ImagePilot-Rechner aus? Passwort falsch?)."
    journalctl -u mnt-roentgen.mount -n 15 --no-pager || true
    echo "Passwort neu setzen: sudo bash $0 --neues-passwort"
    exit 1
fi
