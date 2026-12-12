#!/bin/bash
#
# backup-cron.sh - richtet die nächtliche Sicherung (backup.sh) per crontab ein, zeigt den Stand oder entfernt sie.
#
#   bash integrationen/haertung/backup-cron.sh --zeigen               nur die Cron-Zeile ausgeben (nichts ändern)
#   bash integrationen/haertung/backup-cron.sh --einrichten           Zeile in die crontab des aktuellen Benutzers eintragen
#   bash integrationen/haertung/backup-cron.sh --einrichten --ziel /mnt/nas --uhrzeit 03:15 --behalte 30
#   bash integrationen/haertung/backup-cron.sh --status               letzte Sicherung und Cron-Eintrag anzeigen
#   bash integrationen/haertung/backup-cron.sh --entfernen            Zeile wieder aus der crontab nehmen
#
# Der Eintrag trägt die Markierung "# vetsoft-backup" und wird bei erneutem --einrichten ersetzt (nicht verdoppelt).
# Das Skript läuft als der Benutzer, der VetSoft besitzt (braucht Docker-Zugriff bzw. psql-Zugriff und Schreibrechte
# im Ziel). Ausgaben landen in <ziel>/backup.log. Ein Ziel auf derselben Platte schützt nicht vor Plattenausfall.
set -u -o pipefail
# shellcheck source=lib.sh
. "$(cd "$(dirname "$(readlink -f "$0")")" && pwd)/lib.sh"

AKTION=""; ZIEL=$BACKUP_DIR; UHRZEIT="02:30"; BEHALTE=14; LOKAL=""
while [ $# -gt 0 ]; do
    case $1 in
        --zeigen|--einrichten|--status|--entfernen) AKTION=${1#--} ;;
        --ziel) shift; ZIEL=$1 ;;
        --uhrzeit) shift; UHRZEIT=$1 ;;
        --behalte) shift; BEHALTE=$1 ;;
        --lokal) LOKAL=" --lokal" ;;
        -h|--help) sed -n '2,13p' "$0"; exit 0 ;;
        *) abbruch "unbekannte Option: $1" ;;
    esac
    shift
done
[ -n "$AKTION" ] || { sed -n '2,13p' "$0"; exit 1; }
[[ $UHRZEIT =~ ^([01][0-9]|2[0-3]):([0-5][0-9])$ ]] || abbruch "--uhrzeit als HH:MM angeben (z. B. 02:30)"
H=$((10#${UHRZEIT%:*})); M=$((10#${UHRZEIT#*:}))
[[ $BEHALTE =~ ^[0-9]+$ ]] && [ "$BEHALTE" -ge 1 ] || abbruch "--behalte braucht eine Zahl >= 1"
[[ $ZIEL == /* ]] || abbruch "--ziel muss ein absoluter Pfad sein"
[[ $ZIEL =~ ^[A-Za-z0-9_./@:+-]+$ ]] || abbruch "--ziel enthält Zeichen, die in der crontab Probleme machen (Leerzeichen, %, Anführungszeichen)"

MARKE="# vetsoft-backup"
ZEILE="$M $H * * * bash $HAERTUNG/backup.sh --ziel $ZIEL --behalte $BEHALTE$LOKAL >> $ZIEL/backup.log 2>&1 $MARKE"
aktuelle() { crontab -l 2>/dev/null || true; }

case $AKTION in
    zeigen) echo "$ZEILE" ;;
    einrichten)
        mkdir -p "$ZIEL" && chmod 700 "$ZIEL" 2>/dev/null || abbruch "Ziel $ZIEL nicht anlegbar"
        neu=$( { aktuelle | grep -vF "$MARKE"; echo "$ZEILE"; } )
        printf '%s\n' "$neu" | crontab - || abbruch "crontab konnte nicht geschrieben werden"
        ok "Cron-Eintrag für $(id -un) gesetzt: täglich $UHRZEIT, Ziel $ZIEL, $BEHALTE Sicherungen"
        info "Prüfen: crontab -l   |   Probelauf jetzt: bash $HAERTUNG/backup.sh --ziel $ZIEL" ;;
    entfernen)
        if aktuelle | grep -qF "$MARKE"; then
            aktuelle | grep -vF "$MARKE" | crontab - && ok "Cron-Eintrag entfernt"
        else info "kein Eintrag mit der Markierung '$MARKE' vorhanden"; fi ;;
    status)
        z=$(aktuelle | grep -F "$MARKE" || true)
        if [ -n "$z" ]; then ok "Cron-Eintrag: $z"; else warn "kein Cron-Eintrag (bash integrationen/haertung/backup-cron.sh --einrichten)"; fi
        n=$(find "$ZIEL" -mindepth 1 -maxdepth 1 -type d -regextype posix-extended -regex '.*/[0-9]{8}-[0-9]{6}' -exec test -f '{}/SHA256SUMS' \; -print 2>/dev/null | sort)
        if [ -n "$n" ]; then
            letzte=$(tail -n 1 <<< "$n")
            ok "$(wc -l <<< "$n") Sicherung(en) in $ZIEL, letzte: $(basename "$letzte") ($(du -sh "$letzte" | cut -f1))"
            [ -f "$ZIEL/backup.log" ] && info "Log: $ZIEL/backup.log (letzte Zeile: $(tail -n 1 "$ZIEL/backup.log"))"
        else warn "keine Sicherung in $ZIEL"; fi ;;
esac
