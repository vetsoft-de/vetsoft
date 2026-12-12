#!/bin/bash
#
# remount.sh (Röntgen/ImagePilot) - hängt die Röntgen-Freigabe (/mnt/roentgen, ImagePilot-Rechner) neu ein.
#
# Wird von der systemd-Path-Unit roentgen-remount.path als root gestartet, sobald jemand die
# Trigger-Datei .remount-request in vs/vsdata/roentgen/ anlegt: job.sh vor dem Lauf, wenn
# die Freigabe fehlt, oder der Button in Extras -> Röntgenbilder-Import. Gleiches Muster wie
# integrationen/scilvip/remount.sh (der Container bzw. der Job als normaler Benutzer haben keinen Zugriff auf systemctl).
# Ergebnis als JSON in .remount-result. Einrichtung: einrichten.sh
set -u

BASE=$(cd "$(dirname "$(readlink -f "$0")")/../.." && pwd)/vs/vsdata/roentgen   # Aufruf auch über den Symlink in /usr/local/sbin
TRIGGER="$BASE/.remount-request"
RESULT="$BASE/.remount-result"
MP=/mnt/roentgen

[ -f "$TRIGGER" ] || exit 0
rm -f "$TRIGGER"
ts=$(date -Iseconds)

ergebnis() {  # status, message
    printf '{"status":"%s","time":"%s","message":"%s"}\n' "$1" "$ts" "$(printf '%s' "$2" | tr '\n"' "  " | cut -c1-400)" > "$RESULT"
    chgrp www-data "$RESULT" 2>/dev/null; chmod 664 "$RESULT" 2>/dev/null
    exit 0
}

# Automount aus dem "failed"-Zustand holen (z. B. nach zu vielen Fehlversuchen) und neu scharf schalten
systemctl reset-failed mnt-roentgen.mount mnt-roentgen.automount 2>/dev/null
umount -l "$MP" 2>/dev/null
if ! err=$(systemctl restart mnt-roentgen.automount 2>&1); then
    ergebnis error "systemctl restart mnt-roentgen.automount fehlgeschlagen: $err"
fi

typ=$(timeout 30 stat -f -c %T "$MP" 2>/dev/null)
if [ "$typ" = smb2 ] || [ "$typ" = cifs ]; then
    if timeout 30 test -r "$MP/DB/KIMDB-Zuordnung.txt"; then
        ergebnis ok "Freigabe verbunden ($typ)."
    fi
    ergebnis error "Freigabe verbunden, aber DB/KIMDB-Zuordnung.txt fehlt (wird auf dem ImagePilot-Rechner erzeugt)."
fi
grund=$(journalctl -k --since "-2min" --no-pager 2>/dev/null | grep -o 'STATUS_[A-Z_]*' | tail -1)
ergebnis error "Freigabe nicht erreichbar${grund:+ ($grund)} - läuft der ImagePilot-Rechner?"
