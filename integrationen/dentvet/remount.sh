#!/bin/bash
#
# remount.sh (Zahnröntgen/QuantorDentVet) - hängt die DentVet-Freigabe (/mnt/dentvet, Windows-Rechner mit QuantorDentVet) neu ein.
#
# Wird von der systemd-Path-Unit dentvet-remount.path als root gestartet, sobald job.sh die
# Trigger-Datei .dentvet-remount-request in vs/vsdata/roentgen/ anlegt (der Job läuft nicht als root und
# hat keinen Zugriff auf systemctl). Gleiches Muster wie roentgen/remount.sh. Ergebnis als JSON in
# .dentvet-remount-result. Einrichtung: einrichten.sh
set -u

BASE=$(cd "$(dirname "$(readlink -f "$0")")/../.." && pwd)/vs/vsdata/roentgen   # Aufruf auch über den Symlink in /usr/local/sbin
TRIGGER="$BASE/.dentvet-remount-request"
RESULT="$BASE/.dentvet-remount-result"
MP=/mnt/dentvet

[ -f "$TRIGGER" ] || exit 0
rm -f "$TRIGGER"
ts=$(date -Iseconds)

ergebnis() {  # status, message
    printf '{"status":"%s","time":"%s","message":"%s"}\n' "$1" "$ts" "$(printf '%s' "$2" | tr '\n"' "  " | cut -c1-400)" > "$RESULT"
    chgrp www-data "$RESULT" 2>/dev/null; chmod 664 "$RESULT" 2>/dev/null
    exit 0
}

systemctl reset-failed mnt-dentvet.mount mnt-dentvet.automount 2>/dev/null
umount -l "$MP" 2>/dev/null
if ! err=$(systemctl restart mnt-dentvet.automount 2>&1); then
    ergebnis error "systemctl restart mnt-dentvet.automount fehlgeschlagen: $err"
fi

typ=$(timeout 30 stat -f -c %T "$MP" 2>/dev/null)
if [ "$typ" = smb2 ] || [ "$typ" = cifs ]; then
    if timeout 30 test -r "$MP/studyDentVet.db" || timeout 30 test -r "$MP/Database/studyDentVet.db"; then
        ergebnis ok "Freigabe verbunden ($typ)."
    fi
    ergebnis error "Freigabe verbunden, aber studyDentVet.db nicht gefunden (falscher Ordner freigegeben?)."
fi
grund=$(journalctl -k --since "-2min" --no-pager 2>/dev/null | grep -o 'STATUS_[A-Z_]*' | tail -1)
ergebnis error "Freigabe nicht erreichbar${grund:+ ($grund)} - läuft der Windows-Rechner mit QuantorDentVet?"
