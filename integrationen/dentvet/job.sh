#!/bin/bash
#
# job.sh (Zahnröntgen/QuantorDentVet) - übernimmt neue Zahnröntgen aus QuantorDentVet (FireCR Dental) in VetSoft.
#   0. DentVet-Freigabe /mnt/dentvet prüfen; fehlt sie, Remount anstoßen (remount.sh als root
#      über die Path-Unit dentvet-remount.path) und bis zu 60 s auf das Ergebnis warten
#   1. import.py: für jede neue Aufnahme JPG + DICOM + vs_roentgen-Eintrag (idempotent),
#      fehlende DICOMs schon übernommener Aufnahmen werden nachgetragen
#
# Gestartet von der Host-crontab (Muster wie roentgen/job.sh / scilvip-cron-import.php):
#   */15 7-20 * * * /usr/bin/flock -n /tmp/dentvet-job.lock /bin/bash <REPO>/integrationen/dentvet/job.sh >> <REPO>/vs/vsdata/roentgen/dentvet-job.log 2>&1
# (einrichten.sh gibt die fertige Zeile aus.) Einstellungen: dentvet.conf, siehe dentvet.conf.example.
# Status des letzten Laufs: vs/vsdata/roentgen/.dentvet-status (JSON).
# Einrichtung: einrichten.sh - Doku: docs/dentvet-import.md
# Zum Testen ohne Freigabe: DENTVET_QUELLE=<Ordner mit studyDentVet.db> und
# DENTVET_IMPORT_ARGS="--patient BELLO_12345 --db vetsoft_neu" setzen.
set -u

# shellcheck source=../gemeinsam.sh
. "$(cd "$(dirname "$(readlink -f "$0")")/.." && pwd)/gemeinsam.sh"
lade_konfig dentvet WERKZEUG PG_CONTAINER DB || true
MNT=/mnt/dentvet
QUELLE=${DENTVET_QUELLE:-$MNT}
LIB=${WERKZEUG:-${ROENTGEN_WERKZEUG:-$HOME/roentgen}}/km2dicom-lib   # numpy, pillow, pydicom, falls nicht systemweit
BASE=$REPO/vs/vsdata/roentgen
START=$(date -Iseconds)

status() {  # status, message
    printf '{"status":"%s","start":"%s","ende":"%s","message":"%s"}\n' "$1" "$START" "$(date -Iseconds)" \
        "$(printf '%s' "$2" | tr '\n"' "  " | cut -c1-500)" > "$BASE/.dentvet-status.tmp" \
        && mv "$BASE/.dentvet-status.tmp" "$BASE/.dentvet-status"
    chmod 664 "$BASE/.dentvet-status" 2>/dev/null
}

quelle_ordner() {  # Freigabe kann den Ordner "Database" selbst oder die Installation darüber zeigen
    for d in "$QUELLE" "$QUELLE/Database"; do
        timeout 30 test -r "$d/studyDentVet.db" && { echo "$d"; return 0; }
    done
    return 1
}

mount_ok() {
    if [ -z "${DENTVET_QUELLE:-}" ]; then
        local typ
        typ=$(timeout 30 stat -f -c %T "$MNT" 2>/dev/null)
        [ "$typ" = smb2 ] || [ "$typ" = cifs ] || return 1
    fi
    quelle_ordner >/dev/null
}

mkdir -p "$BASE" 2>/dev/null
echo "== $(date '+%F %T')"

if ! mount_ok; then
    echo "DentVet-Freigabe $QUELLE nicht verbunden - Remount angestoßen."
    : > "$BASE/.dentvet-remount-request"
    for _ in $(seq 60); do [ -f "$BASE/.dentvet-remount-request" ] || break; sleep 1; done
    [ -f "$BASE/.dentvet-remount-result" ] && echo "Remount: $(cat "$BASE/.dentvet-remount-result")"
    if ! mount_ok; then
        echo "Freigabe weiterhin nicht erreichbar - nächster Versuch beim nächsten Lauf."
        status keine_freigabe "DentVet-Freigabe nicht erreichbar (Windows-Rechner aus?), Remount erfolglos."
        exit 0
    fi
    echo "Freigabe nach Remount wieder verbunden."
fi
status laeuft "Lauf gestartet."

# shellcheck disable=SC2086
IMP=$(python3 -I "$INTEGRATIONEN/dentvet/import.py" --quelle "$(quelle_ordner)" --werkzeug "$(dirname "$LIB")" \
        ${PG_CONTAINER:+--container "$PG_CONTAINER"} ${DB:+--db "$DB"} \
        --offen-json "$BASE/.dentvet-ohne-zuordnung.json" ${DENTVET_IMPORT_ARGS:-} 2>&1)
rc=$?
IMP=$(printf '%s\n' "$IMP" | grep -v '…$')
echo "$IMP"

if [ "$rc" = 2 ]; then
    status keine_freigabe "$(printf '%s' "$IMP" | tail -n 1)"
elif [ "$rc" != 0 ]; then
    status fehler "Import: $(printf '%s' "$IMP" | head -n 3)"
else
    status ok "Import: $(printf '%s' "$IMP" | head -n 3)"
fi
