#!/bin/bash
#
# remount.sh (scil vIP)
#
# Wird von der systemd Path-Unit scilvip-remount.path ausgefuehrt, sobald die
# Karteikarte (Button "Verbindung zur scil-vIP-Freigabe wiederherstellen",
# vs/kartei/karteikarte.php::requestScilvipRemount()) die Trigger-Datei
# .remount-request in vsdata/scilvip/ anlegt (siehe scilvip_request_remount()
# in vs/kartei/scilvip.php). Der php-fpm-praxis-Container hat keinen Zugriff
# auf den Host-systemd - deshalb dieser Umweg ueber eine Datei statt eines
# direkten Aufrufs aus PHP heraus.
#
# Muss als root laufen (systemctl restart, mount --make-shared), siehe
# scilvip-remount.service in docs/scilvip-cifs-mount.md.
#
# Setup und Hintergrund: docs/scilvip-cifs-mount.md, Abschnitt "Automatischer
# Remount ueber die Karteikarte".
set -u

BASE=$(cd "$(dirname "$(readlink -f "$0")")/../.." && pwd)/vs/vsdata/scilvip   # Aufruf auch ueber den Symlink in /usr/local/sbin
TRIGGER="$BASE/.remount-request"
RESULT="$BASE/.remount-result"
MOUNTPOINT=/mnt/scilvip

[ -f "$TRIGGER" ] || exit 0

ts=$(date -Iseconds)

if ! restart_err=$(systemctl restart mnt-scilvip.mount 2>&1); then
    short_err=$(printf '%s' "$restart_err" | tr '\n' ' ' | sed 's/"/\\"/g' | cut -c1-400)
    printf '{"status":"error","time":"%s","message":"systemctl restart mnt-scilvip.mount fehlgeschlagen: %s"}\n' \
        "$ts" "$short_err" > "$RESULT"
    rm -f "$TRIGGER"
    chmod 664 "$RESULT" 2>/dev/null
    exit 0
fi

# rslave-Propagation in den Docker-Container (siehe docker-compose.yml)
# erfordert, dass der Mountpoint als "shared" markiert ist - das geht bei
# jedem Neu-Mount verloren (neue Mount-Instanz), daher hier bei jedem
# Remount erneut setzen.
mount --make-shared "$MOUNTPOINT" 2>/dev/null

if mountpoint -q "$MOUNTPOINT"; then
    printf '{"status":"ok","time":"%s","message":"Verbindung zur scil-vIP-Freigabe wiederhergestellt."}\n' "$ts" > "$RESULT"
else
    printf '{"status":"error","time":"%s","message":"Mount-Unit gestartet, aber %s ist nicht eingehaengt - scil-vIP-Rechner erreichbar (Netzwerk/SMB-Dienst)?"}\n' \
        "$ts" "$MOUNTPOINT" > "$RESULT"
fi

rm -f "$TRIGGER"
chmod 664 "$RESULT" 2>/dev/null
