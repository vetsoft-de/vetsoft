#!/bin/bash
#
# 3-umstellen.sh - härtet einen laufenden Server (Docker-Betrieb) in einem Durchgang. Alle Schritte sind
# wiederholbar; nach jedem Schritt läuft das System weiter. Voraussetzung: der Code ist schon auf dem
# Härtungs-Stand (git pull / Branch), 2-sichern.sh ist erfolgreich gelaufen (nicht älter als 24 h).
#
#   bash integrationen/haertung/3-umstellen.sh --trocken     zeigt den Plan, ändert nichts
#   bash integrationen/haertung/3-umstellen.sh               umstellen (kurze Betriebspause beim Datenbank-Umbau)
#
# Schritte:
#   A  Stand merken (Commit nach <Sicherungsordner>/vor-haertung.commit)
#   B  Composer-Abhängigkeiten installieren (gepatchte Versionen laut composer.lock)
#   C  PHP-Image neu bauen (neue php.ini; Fehlschlag ist nur eine Warnung), Web- und PHP-Container neu erzeugen
#      (nginx liest default.conf nur beim Erzeugen des Containers: Sperren, Header)
#   D  Datenbanken umbauen (db-umbau.sh: Schema vetsoft, Rolle vs_app, alte DBs als *_backup_<Datum>)
#   E  Nächtliche Sicherung per Cron einrichten (backup-cron.sh)
#   F  Abnahme (4-abnahme.sh)
#
# Optionen:
#   --ohne-composer  Schritt B überspringen      --ohne-build   PHP-Image nicht neu bauen
#   --ohne-cron      Schritt E überspringen      --ohne-db      Schritt D überspringen
#   --cron-ziel DIR  Ziel der nächtlichen Sicherung (Standard ~/vetsoft-backups)
#   --uhrzeit HH:MM  Uhrzeit der nächtlichen Sicherung (Standard 02:30)
#   --ohne-sicherung-pruefung   24-h-Prüfung der Sicherung überspringen (nur für Tests)
#   --lokal          Installation ohne Docker: nur D, E, F (Webserver/PHP von Hand neu starten, siehe README)
# Rückweg: bash integrationen/haertung/zurueck.sh
set -u -o pipefail
# shellcheck source=lib.sh
. "$(cd "$(dirname "$(readlink -f "$0")")" && pwd)/lib.sh"

TROCKEN=0; O_COMPOSER=0; O_BUILD=0; O_CRON=0; O_DB=0; O_PRUEF=0; LOKAL=0; CRON_ZIEL=$BACKUP_DIR; UHRZEIT=02:30
while [ $# -gt 0 ]; do
    case $1 in
        --trocken) TROCKEN=1 ;;
        --ohne-composer) O_COMPOSER=1 ;;
        --ohne-build) O_BUILD=1 ;;
        --ohne-cron) O_CRON=1 ;;
        --ohne-db) O_DB=1 ;;
        --ohne-sicherung-pruefung) O_PRUEF=1 ;;
        --lokal) LOKAL=1; PG_MODUS=lokal ;;
        --cron-ziel) shift; CRON_ZIEL=$1 ;;
        --uhrzeit) shift; UHRZEIT=$1 ;;
        --backup-dir) shift; BACKUP_DIR=$1 ;;
        -h|--help) sed -n '2,29p' "$0"; exit 0 ;;
        *) abbruch "unbekannte Option: $1" ;;
    esac
    shift
done
FEHLER=0; WARNUNGEN=0; Z=$(date +%Y%m%d-%H%M%S)

echo "== Voraussetzungen"
git -C "$REPO" rev-parse --git-dir >/dev/null 2>&1 || abbruch "$REPO ist kein Git-Repository"
for f in db-umbau.sh backup-cron.sh 4-abnahme.sh; do [ -r "$HAERTUNG/$f" ] || abbruch "integrationen/haertung/$f fehlt - Code noch nicht auf dem Härtungs-Stand?"; done
grep -q "location ^~ /vsdata/" "$REPO/default.conf" 2>/dev/null || abbruch "default.conf ohne Webroot-Sperren - Code noch nicht auf dem Härtungs-Stand (git pull)?"
if [ "$LOKAL" = 0 ]; then
    command -v docker >/dev/null 2>&1 || abbruch "docker nicht gefunden (Installation ohne Docker: --lokal)"
    docker compose version >/dev/null 2>&1 || abbruch "'docker compose' nicht verfügbar"
    docker ps --format '{{.Names}}' | grep -q 'web-praxis' || abbruch "kein laufender Web-Container (web-praxis) - Server gestartet? (docker compose up -d)"
fi
geaendert=$(git -C "$REPO" status --porcelain --untracked-files=no | wc -l)
[ "$geaendert" = 0 ] && ok "keine lokal geänderten Dateien" || warn "$geaendert lokal geänderte Datei(en) im Repo - sie bleiben unverändert, aber vorher ansehen (git status)"
# Sicherung nicht älter als 24 h und wirklich geprüft?
PRUEF=$BACKUP_DIR/.letzte-pruefung
if [ "$O_PRUEF" = 1 ]; then warn "Sicherungsprüfung übersprungen (--ohne-sicherung-pruefung)"
elif [ -r "$PRUEF" ] && [ -d "$(cat "$PRUEF")" ] && [ $(( $(date +%s) - $(stat -c %Y "$PRUEF") )) -lt 86400 ]; then
    SICHERUNG=$(cat "$PRUEF"); ok "geprüfte Sicherung vorhanden: $SICHERUNG"
else abbruch "keine geprüfte Sicherung der letzten 24 h in $BACKUP_DIR - zuerst: bash integrationen/haertung/2-sichern.sh"; fi
SICHERUNG=${SICHERUNG:-$BACKUP_DIR}

echo
echo "== Plan"
echo "   A  Stand merken ($(git -C "$REPO" rev-parse --short HEAD))"
[ "$O_COMPOSER" = 0 ] && [ "$LOKAL" = 0 ] && echo "   B  composer install im PHP-Container"
if [ "$LOKAL" = 0 ]; then
    [ "$O_BUILD" = 0 ] && echo "   C  PHP-Image neu bauen, Web- und PHP-Container neu erzeugen" || echo "   C  Web- und PHP-Container neu erzeugen (ohne Image-Bau)"
fi
[ "$O_DB" = 0 ] && echo "   D  Datenbanken umbauen: $DB_NAMEN (Betriebspause, je nach Größe Sekunden bis Minuten)"
[ "$O_CRON" = 0 ] && echo "   E  nächtliche Sicherung $UHRZEIT nach $CRON_ZIEL"
echo "   F  Abnahme"
if [ "$TROCKEN" = 1 ]; then
    echo; echo "== Vorschau der Datenbank-Schritte"
    [ "$O_DB" = 0 ] && { bash "$HAERTUNG/db-umbau.sh" --trocken $([ "$LOKAL" = 1 ] && echo --lokal) 2>&1 | sed 's/^/   /'; }
    echo; echo "(--trocken: nichts geändert)"; exit 0
fi

echo
echo "== A  Stand merken"
printf '%s\n' "$(git -C "$REPO" rev-parse HEAD)" > "$SICHERUNG/vor-haertung.commit" 2>/dev/null \
    && ok "Commit $(git -C "$REPO" rev-parse --short HEAD) notiert: $SICHERUNG/vor-haertung.commit" \
    || warn "konnte $SICHERUNG/vor-haertung.commit nicht schreiben"

if [ "$LOKAL" = 0 ]; then
    echo
    echo "== B  Composer-Abhängigkeiten"
    if [ "$O_COMPOSER" = 1 ]; then info "übersprungen"
    elif dc exec -T -w /var/www/html/vs php-fpm-praxis composer install --no-interaction --no-progress >/tmp/vs-composer-$Z.log 2>&1; then
        ok "composer install ok (Log: /tmp/vs-composer-$Z.log)"
    else warn "composer install im Container fehlgeschlagen (Log: /tmp/vs-composer-$Z.log) - vs/vendor von Hand aktualisieren: cd vs && composer install"; fi

    echo
    echo "== C  Container"
    if [ "$O_BUILD" = 0 ]; then
        if dc build php-fpm-praxis >/tmp/vs-build-$Z.log 2>&1; then ok "PHP-Image neu gebaut"
        else warn "PHP-Image-Bau fehlgeschlagen (Log: /tmp/vs-build-$Z.log) - das alte Image bleibt in Betrieb (die Härtung im Code wirkt trotzdem)"; fi
    fi
    if dc up -d --force-recreate --no-deps web-praxis php-fpm-praxis >/dev/null 2>&1; then ok "Web- und PHP-Container neu erzeugt"
    else bad "Container konnten nicht neu erzeugt werden (docker compose logs web-praxis php-fpm-praxis)"; fi
    sleep 3
    c=$(http_code "$WEB_URL/home/login_form.php")
    if [ "$c" = 200 ] || [ "$c" = 302 ]; then ok "Login-Seite antwortet ($c)"; else bad "Login-Seite antwortet nicht ($c) - Rückweg: bash integrationen/haertung/zurueck.sh"; fi
    [ "$FEHLER" = 0 ] || { echo; echo "$FEHLT Abbruch vor dem Datenbank-Umbau."; exit 1; }
fi

echo
echo "== D  Datenbanken"
if [ "$O_DB" = 1 ]; then info "übersprungen"
else
    bash "$HAERTUNG/db-umbau.sh" $([ "$LOKAL" = 1 ] && echo --lokal) --backup-dir "$SICHERUNG" || bad "db-umbau.sh fehlgeschlagen (die Datenbanken wurden, falls nötig, automatisch zurückgetauscht)"
    [ "$FEHLER" = 0 ] || { echo; echo "$FEHLT Abbruch nach dem Datenbank-Umbau - Details oben."; exit 1; }
fi

echo
echo "== E  Nächtliche Sicherung"
if [ "$O_CRON" = 1 ]; then info "übersprungen"
else bash "$HAERTUNG/backup-cron.sh" --einrichten --ziel "$CRON_ZIEL" --uhrzeit "$UHRZEIT" $([ "$LOKAL" = 1 ] && echo --lokal) || warn "Cron-Eintrag konnte nicht gesetzt werden"; fi

echo
echo "== F  Abnahme"
bash "$HAERTUNG/4-abnahme.sh" $([ "$LOKAL" = 1 ] && echo --lokal) || bad "Abnahme meldet Fehler"
echo
echo "Hinweise:"
echo " - Alle Benutzer müssen sich einmal neu anmelden (die Sitzungen sind nach dem Umstellen ungültig)."
echo " - Die alten Datenbanken (*_backup_*) bleiben als Rückfallebene; erst nach einigen Wochen von Hand entfernen."
echo " - Sicherungsziel auf ein anderes Medium legen: bash integrationen/haertung/backup-cron.sh --einrichten --ziel /mnt/..."
echo " - HTTPS (optional): siehe README.md, Abschnitt \"HTTPS\"."
[ "$FEHLER" = 0 ]
