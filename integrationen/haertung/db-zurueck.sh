#!/bin/bash
#
# db-zurueck.sh - Rückweg von db-umbau.sh: setzt die Sicherungs-Datenbanken (<name>_backup_<Datum>) wieder
# als aktive Datenbanken ein und stellt die App auf den alten Zugang (postgres) zurück.
#
#   bash integrationen/haertung/db-zurueck.sh --trocken       zeigt, was passieren würde
#   bash integrationen/haertung/db-zurueck.sh                 zurückschalten
#
# Je Datenbank (vetsoft, vetsoft_neu):
#   1. neueste Sicherung <name>_backup_* suchen (fehlt sie, wird diese DB übersprungen)
#   2. die aktuelle (gehärtete) DB in <name>_gehaertet_<Zeit> umbenennen - sie wird NICHT gelöscht
#   3. die Sicherung unter dem Originalnamen einsetzen
# Danach: VS_DB_USER/VS_DB_PASSWORD aus .env entfernen und den PHP-Container neu erzeugen (Docker), bzw.
# die Zugangsdatei db_zugang.local.php entfernen (Installation ohne Docker).
#
# ACHTUNG: Alles, was seit dem Umbau erfasst wurde (Behandlungen, Rechnungen, Kasse ...), steht nur in
# <name>_gehaertet_<Zeit> und ist nach dem Zurückschalten NICHT im Betrieb. Rückweg deshalb nur direkt nach dem
# Umbau (Fehlersuche) nehmen; sonst die Datenbank gehärtet lassen und das eigentliche Problem beheben.
# Optionen: --db NAME (mehrfach), --lokal (psql statt Docker), --ohne-stop, --nur-db (App/.env nicht anfassen), --rolle NAME
set -u -o pipefail
# shellcheck source=lib.sh
. "$(cd "$(dirname "$(readlink -f "$0")")" && pwd)/lib.sh"

TROCKEN=0; OHNE_STOP=0; NUR_DB=0; DBS=()
while [ $# -gt 0 ]; do
    case $1 in
        --trocken) TROCKEN=1 ;;
        --ohne-stop) OHNE_STOP=1 ;;
        --nur-db) NUR_DB=1 ;;
        --lokal) PG_MODUS=lokal ;;
        --db) shift; DBS+=("$1") ;;
        --rolle) shift; APP_ROLLE=$1 ;;
        -h|--help) sed -n '2,20p' "$0"; exit 0 ;;
        *) abbruch "unbekannte Option: $1" ;;
    esac
    shift
done
[ ${#DBS[@]} -gt 0 ] || read -r -a DBS <<< "$DB_NAMEN"
FEHLER=0; Z=$(date +%Y%m%d-%H%M%S)
pg_erkennen || abbruch "weder Postgres-Container noch psql gefunden"
[ "$(pg_wert postgres "select 1")" = 1 ] || abbruch "keine Verbindung zu Postgres"

echo "== Plan"
PLAN=()
for db in "${DBS[@]}"; do
    [[ $db =~ ^[a-z][a-z0-9_]{0,40}$ ]] || abbruch "Datenbankname '$db' ungültig"
    # neueste Sicherung nach Namen (Datum steht im Namen); Unterstriche/Prozent im LIKE maskieren
    sicherung=$(pg_wert postgres "select datname from pg_database where datname like '${db}\_backup\_%' order by datname desc limit 1")
    if [ -z "$sicherung" ]; then info "$db: keine Sicherung (${db}_backup_*) vorhanden - übersprungen"; continue; fi
    if [ "$(pg_wert "$sicherung" "select count(*) from pg_tables where tablename='vs_user'")" -lt 1 ]; then
        bad "$db: Sicherung $sicherung enthält keine vs_user-Tabelle - wird nicht eingesetzt"; continue
    fi
    ok "$db: aktuelle DB -> ${db}_gehaertet_$Z, Sicherung $sicherung -> $db"
    PLAN+=("$db|$sicherung")
done
[ ${#PLAN[@]} -gt 0 ] || { echo; echo "Nichts zu tun."; [ "$FEHLER" = 0 ]; exit $?; }
if [ "$TROCKEN" = 1 ]; then echo; echo "(--trocken: nichts geändert)"; exit 0; fi

PHP_GESTOPPT=0
php_starten() { if [ "$PHP_GESTOPPT" = 1 ] && [ "$PG_MODUS" = docker ]; then dc start php-fpm-praxis >/dev/null 2>&1; PHP_GESTOPPT=0; fi; }
trap php_starten EXIT
if [ "$PG_MODUS" = docker ] && [ "$OHNE_STOP" = 0 ] && [ "$NUR_DB" = 0 ]; then
    dc stop php-fpm-praxis >/dev/null 2>&1 && { PHP_GESTOPPT=1; info "PHP-Container angehalten"; }
fi

echo
echo "== Zurückschalten"
for eintrag in "${PLAN[@]}"; do
    db=${eintrag%%|*}; sicherung=${eintrag#*|}
    pg_psql -d postgres -q -c "ALTER DATABASE \"$db\" ALLOW_CONNECTIONS false" >/dev/null 2>&1
    pg_psql -d postgres -q -c "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname IN ('$db','$sicherung') AND pid <> pg_backend_pid()" >/dev/null 2>&1
    sleep 1
    aktuelle_da=0; pg_db_gibt_es "$db" && aktuelle_da=1
    if [ "$aktuelle_da" = 1 ] && ! pg_psql -d postgres -q -v ON_ERROR_STOP=1 -c "ALTER DATABASE \"$db\" RENAME TO \"${db}_gehaertet_$Z\"" >/dev/null 2>&1; then
        pg_psql -d postgres -q -c "ALTER DATABASE \"$db\" ALLOW_CONNECTIONS true" >/dev/null 2>&1
        bad "$db: aktuelle DB lässt sich nicht umbenennen (noch Verbindungen?) - nichts geändert"; continue
    fi
    if pg_psql -d postgres -q -v ON_ERROR_STOP=1 -c "ALTER DATABASE \"$sicherung\" RENAME TO \"$db\"" >/dev/null 2>&1; then
        pg_psql -d postgres -q -c "ALTER DATABASE \"$db\" ALLOW_CONNECTIONS true" >/dev/null 2>&1
        ok "$db: Sicherung $sicherung ist wieder die aktive Datenbank (die gehärtete heißt ${db}_gehaertet_$Z)"
    else
        bad "$db: Einsetzen der Sicherung fehlgeschlagen"
        if [ "$aktuelle_da" = 1 ]; then
            pg_psql -d postgres -q -c "ALTER DATABASE \"${db}_gehaertet_$Z\" RENAME TO \"$db\"" >/dev/null 2>&1 \
                && pg_psql -d postgres -q -c "ALTER DATABASE \"$db\" ALLOW_CONNECTIONS true" >/dev/null 2>&1 \
                && info "$db: gehärtete DB wieder unter dem Originalnamen"
        fi
    fi
done

[ "$FEHLER" = 0 ] || { echo; echo "$FEHLT Rückweg nicht vollständig - siehe oben."; exit 1; }

[ "$NUR_DB" = 1 ] && { echo; echo "(--nur-db: .env/PHP-Container nicht angefasst)"; exit 0; }
echo
echo "== App auf den alten Zugang zurückstellen"
if [ "$PG_MODUS" = docker ]; then
    env_entfernen VS_DB_USER; env_entfernen VS_DB_PASSWORD
    ok "VS_DB_USER/VS_DB_PASSWORD aus $ENV_DATEI entfernt"
    PHP_GESTOPPT=0
    dc up -d --force-recreate --no-deps php-fpm-praxis >/dev/null 2>&1 && ok "PHP-Container neu erzeugt" || bad "PHP-Container konnte nicht gestartet werden"
    sleep 3
else
    if [ -e "$ZUGANG_DATEI" ]; then mv -- "$ZUGANG_DATEI" "$ZUGANG_DATEI.zurueck-$Z" && ok "Zugangsdatei beiseitegelegt: $ZUGANG_DATEI.zurueck-$Z"; fi
    warn "PHP-FPM bzw. den Webserver bitte neu starten (OPcache)"
fi
c=$(http_code "$WEB_URL/home/login_form.php")
if [ "$c" = 200 ] || [ "$c" = 302 ]; then ok "Login-Seite antwortet ($c)"; else bad "Login-Seite antwortet nicht ($c)"; fi
echo
echo "Hinweis: Die Rolle $APP_ROLLE bleibt in Postgres bestehen (harmlos). Die gehärteten Datenbanken (*_gehaertet_*) bleiben erhalten."
[ "$FEHLER" = 0 ]
