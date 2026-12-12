#!/bin/bash
#
# 5-abnahme.sh - prüft nach der Umstellung, ob alles auf die neuen Pfade zeigt und funktioniert.
# Ändert nichts (außer mit den Optionen), braucht kein sudo. Rückgabewert 1, wenn etwas fehlt.
#   bash integrationen/umstellung/5-abnahme.sh            Pfade, Units, Mounts, crontab prüfen
#   bash integrationen/umstellung/5-abnahme.sh --lauf     zusätzlich je Anbindung einen echten Job-Lauf auslösen
#   bash integrationen/umstellung/5-abnahme.sh --remount  zusätzlich Remount über die Trigger-Dateien testen
#                                                         (hängt die Freigaben kurz neu ein)
set -u
# shellcheck source=lib.sh
. "$(cd "$(dirname "$(readlink -f "$0")")" && pwd)/lib.sh"
LAUF=0; REMOUNT=0
for a in "$@"; do [ "$a" = --lauf ] && LAUF=1; [ "$a" = --remount ] && REMOUNT=1; done
fehler=0
ok()   { echo "$OK $*"; }
bad()  { echo "$FEHLT $*"; fehler=$((fehler+1)); }
info() { echo "$INFO $*"; }

echo "== Repo-Wurzel aufgeräumt?"
alt=0
for f in roentgen-job.sh roentgen-remount.sh roentgen-mount-einrichten.sh roentgen-import.py dentvet-job.sh dentvet-remount.sh \
         dentvet-mount-einrichten.sh dentvet-import.py km2dicom.py scilvip-remount.sh; do
    [ -e "$REPO/$f" ] && { bad "alte Datei $f liegt noch in der Repo-Wurzel"; alt=1; }
done
[ "$alt" = 0 ] && ok "keine alten Skripte in der Repo-Wurzel"

pruefe_symlink() {  # Dateiname in SBIN_DIR
    local l=$SBIN_DIR/$1 z
    z=$(readlink -f "$l" 2>/dev/null)
    if [ -e "$l" ] && [[ $z == "$REPO"/integrationen/* ]]; then ok "$l -> $z"
    else bad "$l zeigt nicht auf $REPO/integrationen/... (ist: ${z:-fehlt})"; fi
}
pruefe_path_unit() {
    if systemctl is-active --quiet "$1" 2>/dev/null; then ok "$1 aktiv"; else bad "$1 nicht aktiv (systemctl status $1)"; fi
}
pruefe_cron() {  # Name
    local c; c=$(crontab -l 2>/dev/null | grep -vE '^\s*#' | grep "$1-job" || true)
    if [ -z "$c" ]; then info "crontab ($(id -un)): keine Zeile für $1-job (bewusst nicht eingerichtet, oder anderer Benutzer?)"
    elif grep -qv "$REPO/integrationen/$1/job.sh" <<< "$c"; then bad "crontab: Zeile zeigt nicht auf $REPO/integrationen/$1/job.sh -> $c"
    else ok "crontab ruft $REPO/integrationen/$1/job.sh auf"; fi
}
pruefe_mount() {  # Name, Mountpunkt
    local typ
    timeout 30 ls "$2" >/dev/null 2>&1      # löst den Automount aus
    typ=$(timeout 10 stat -f -c %T "$2" 2>/dev/null)
    if [ "$typ" = smb2 ] || [ "$typ" = cifs ]; then ok "$2 eingehängt ($typ)"
    else bad "$2 ist keine eingehängte Freigabe (Typ: ${typ:-?}) - Gerät aus? journalctl -u mnt-$1.mount -n 20"; fi
}
warte_auf() {  # Datei, Referenzdatei (muss neuer sein), Sekunden
    local i; for i in $(seq "$3"); do [ "$1" -nt "$2" ] && return 0; sleep 1; done; return 1
}
conf_da() { [ -f "$INTEGRATIONEN/$1/$1.conf" ] || [ -f "/etc/vetsoft/$1.conf" ]; }
json_status() { sed -n 's/.*"status":"\([^"]*\)".*/\1/p' "$1" 2>/dev/null; }

for n in roentgen dentvet scilvip; do
    echo; in_betrieb "$n" || { echo "== $n: nicht eingerichtet"; continue; }
    echo "== $n"
    BASE=$REPO/vs/vsdata/$([ "$n" = scilvip ] && echo scilvip || echo roentgen)
    case $n in
        roentgen)
            if conf_da roentgen; then ok "roentgen.conf vorhanden"; else bad "roentgen.conf fehlt"; fi
            pruefe_symlink roentgen-remount.sh
            z=$(grep -h '^ExecStart=' "$UNIT_DIR/roentgen-lauf.service" 2>/dev/null)
            if [[ $z == *"$REPO/integrationen/roentgen/job.sh"* ]]; then ok "roentgen-lauf.service startet integrationen/roentgen/job.sh"
            else bad "roentgen-lauf.service: ExecStart zeigt nicht auf den neuen Pfad ($z)"; fi
            pruefe_path_unit roentgen-remount.path; pruefe_path_unit roentgen-lauf.path
            pruefe_mount roentgen /mnt/roentgen; pruefe_cron roentgen
            if [ "$LAUF" = 1 ]; then
                ref=$(mktemp); sleep 1
                : > "$BASE/.lauf-request" 2>/dev/null || bad "$BASE/.lauf-request nicht anlegbar (Rechte? Gruppe www-data, 2775)"
                info "Lauf über die Trigger-Datei angestoßen, warte bis zu 180 s ..."
                if warte_auf "$BASE/.lauf-status" "$ref" 180; then
                    st=$(json_status "$BASE/.lauf-status")
                    if [ "$st" = ok ]; then ok "Lauf beendet: status=ok"; else bad "Lauf beendet mit status=$st: $(cat "$BASE/.lauf-status")"; fi
                else bad "kein neuer .lauf-status nach 180 s - roentgen-lauf.service prüfen (journalctl -u roentgen-lauf -n 30)"; fi
                rm -f "$ref"
            fi ;;
        dentvet)
            if conf_da dentvet; then ok "dentvet.conf vorhanden"; else bad "dentvet.conf fehlt"; fi
            pruefe_symlink dentvet-remount.sh
            pruefe_path_unit dentvet-remount.path
            pruefe_mount dentvet /mnt/dentvet; pruefe_cron dentvet
            if [ "$LAUF" = 1 ]; then
                info "Job direkt gestartet (DentVet hat keinen Button), Ausgabe:"
                flock -n /tmp/dentvet-job.lock bash "$INTEGRATIONEN/dentvet/job.sh" 2>&1 | sed 's/^/        /'
                st=$(json_status "$BASE/.dentvet-status")
                if [ "$st" = ok ]; then ok "DentVet-Lauf: status=ok"; else bad "DentVet-Lauf: status=${st:-unbekannt}"; fi
            fi ;;
        scilvip)
            pruefe_symlink scilvip-remount.sh
            pruefe_path_unit scilvip-remount.path
            pruefe_mount scilvip /mnt/scilvip ;;
    esac
    if [ "$REMOUNT" = 1 ]; then
        ref=$(mktemp); sleep 1
        if [ "$n" = dentvet ]; then res=$BASE/.dentvet-remount-result; req=$BASE/.dentvet-remount-request
        else res=$BASE/.remount-result; req=$BASE/.remount-request; fi
        angelegt=0
        if : > "$req" 2>/dev/null; then angelegt=1
        else
            # vs/vsdata/scilvip gehört root:www-data (775) - VetSoft legt die Datei als www-data im
            # PHP-Container an. Genauso machen wir es, wenn der aufrufende Benutzer nicht schreiben darf.
            php=${PHP_CONTAINER:-$(docker ps --format '{{.Names}}' 2>/dev/null | grep -m1 -- '-php-fpm-praxis-1$')}
            if [ -n "$php" ] && docker exec -u www-data "$php" touch "/var/www/html/${req#"$REPO"/}" 2>/dev/null; then
                angelegt=1; info "Trigger-Datei als www-data über $php angelegt (wie der Button in VetSoft)"
            else bad "$req nicht anlegbar (auch nicht als www-data über den PHP-Container)"; fi
        fi
        if [ "$angelegt" = 1 ]; then
            info "Remount angestoßen, warte bis zu 90 s ..."
            if warte_auf "$res" "$ref" 90; then
                if [ "$(json_status "$res")" = ok ]; then ok "Remount: $(cat "$res")"; else bad "Remount meldet Fehler: $(cat "$res")"; fi
            else bad "kein neues Remount-Ergebnis nach 90 s - $n-remount.path prüfen"; fi
        fi
        rm -f "$ref"
    fi
done

echo
if [ "$fehler" = 0 ]; then echo "ERGEBNIS: alles in Ordnung $OK"; exit 0; fi
echo "ERGEBNIS: $fehler Punkt(e) zu klären $FEHLT"; exit 1
