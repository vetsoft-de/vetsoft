#!/bin/bash
#
# job.sh (Röntgen/ImagePilot) - holt neue Röntgenbilder vom ImagePilot-Rechner und übernimmt sie in VetSoft.
#   0. Freigabe /mnt/roentgen prüfen; fehlt sie, Remount anstoßen (remount.sh als root
#      über die Path-Unit roentgen-remount.path) und bis zu 60 s auf das Ergebnis warten
#   1. km2dicom.py: neue .Img/.OrgImg -> DICOM in ~/Dokumente/DICOM (vorhandene werden übersprungen)
#   2. import.py: für jede neue bearbeitete Aufnahme JPG + vs_roentgen-Eintrag
#
# Gestartet von der Host-crontab (wie scilvip-cron-import.php) oder über den Button in
# Extras -> Röntgenbilder-Import (Trigger-Datei .lauf-request -> roentgen-lauf.path/.service).
#   */15 7-20 * * * /usr/bin/flock -n /tmp/roentgen-job.lock /bin/bash <REPO>/integrationen/roentgen/job.sh >> <REPO>/vs/vsdata/roentgen/job.log 2>&1
# (einrichten.sh gibt die fertige Zeile aus.) Pfade und Einstellungen: roentgen.conf, siehe roentgen.conf.example.
# Status des letzten Laufs: vs/vsdata/roentgen/.lauf-status (JSON, für die VetSoft-Seite).
# Einrichtung: einrichten.sh - Doku: docs/roentgen-import.md
set -u

# shellcheck source=../gemeinsam.sh
. "$(cd "$(dirname "$(readlink -f "$0")")/.." && pwd)/gemeinsam.sh"
lade_konfig roentgen DICOM_DIR WERKZEUG PG_CONTAINER DB || true
QUELLE=/mnt/roentgen
DICOM=${DICOM_DIR:-$HOME/Dokumente/DICOM}
LIB=${WERKZEUG:-${ROENTGEN_WERKZEUG:-$HOME/roentgen}}/km2dicom-lib   # numpy, pydicom, pillow (Python 3.14)
BASE=$REPO/vs/vsdata/roentgen
START=$(date -Iseconds)

status() {  # status, message
    printf '{"status":"%s","start":"%s","ende":"%s","message":"%s"}\n' "$1" "$START" "$(date -Iseconds)" \
        "$(printf '%s' "$2" | tr '\n"' "  " | cut -c1-500)" > "$BASE/.lauf-status.tmp" \
        && mv "$BASE/.lauf-status.tmp" "$BASE/.lauf-status"
    chmod 664 "$BASE/.lauf-status" 2>/dev/null
}

mount_ok() {
    local typ
    typ=$(timeout 30 stat -f -c %T "$QUELLE" 2>/dev/null)
    [ "$typ" = smb2 ] || [ "$typ" = cifs ] || return 1
    timeout 30 test -r "$QUELLE/DB/KIMDB-Zuordnung.txt"
}

echo "== $(date '+%F %T')"
rm -f "$BASE/.lauf-request"
status laeuft "Lauf gestartet."

if ! mount_ok; then
    echo "Freigabe $QUELLE nicht verbunden - Remount angestoßen."
    : > "$BASE/.remount-request"
    for _ in $(seq 60); do [ -f "$BASE/.remount-request" ] || break; sleep 1; done
    [ -f "$BASE/.remount-result" ] && echo "Remount: $(cat "$BASE/.remount-result")"
    if ! mount_ok; then
        echo "Freigabe weiterhin nicht erreichbar - nächster Versuch beim nächsten Lauf."
        status keine_freigabe "Freigabe nicht erreichbar (ImagePilot-Rechner aus?), Remount erfolglos."
        exit 0
    fi
    echo "Freigabe nach Remount wieder verbunden."
fi

KM=$(PYTHONPATH=$LIB python3 "$INTEGRATIONEN/roentgen/km2dicom.py" "$DICOM" \
        --bilder "$QUELLE/Image" --header "$QUELLE/Header" \
        --patienten "$QUELLE/DB/KIMDB-Zuordnung.txt" --format dicom 2>&1)
km_rc=$?
KM=$(printf '%s\n' "$KM" | tail -n 1)
echo "km2dicom: $KM"

IMP=$(python3 -I "$INTEGRATIONEN/roentgen/import.py" --dicom "$DICOM" --werkzeug "$(dirname "$LIB")" \
        ${PG_CONTAINER:+--container "$PG_CONTAINER"} ${DB:+--db "$DB"} \
        --offen-json "$BASE/.ohne-zuordnung.json" 2>&1)
imp_rc=$?
IMP=$(printf '%s\n' "$IMP" | grep -v '…$')
echo "$IMP"

if [ "$km_rc" != 0 ] || [ "$imp_rc" != 0 ]; then
    status fehler "km2dicom: $KM | Import: $(printf '%s' "$IMP" | head -n 3)"
else
    status ok "km2dicom: $KM | Import: $(printf '%s' "$IMP" | head -n 3)"
fi
