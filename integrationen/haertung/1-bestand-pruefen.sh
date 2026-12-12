#!/bin/bash
#
# 1-bestand-pruefen.sh - Bestandsaufnahme VOR der Härtung: Was ist auf diesem Server schon gehärtet, was fehlt?
# Ändert nichts, braucht kein sudo. Zeigt am Ende, welche Schritte nötig sind.
#
#   bash integrationen/haertung/1-bestand-pruefen.sh
#   bash integrationen/haertung/1-bestand-pruefen.sh --lokal       Postgres ohne Docker (psql)
#   bash integrationen/haertung/1-bestand-pruefen.sh --url http://server:8080
set -u -o pipefail
# shellcheck source=lib.sh
. "$(cd "$(dirname "$(readlink -f "$0")")" && pwd)/lib.sh"

while [ $# -gt 0 ]; do
    case $1 in
        --url) shift; WEB_URL=${1%/} ;;
        --lokal) PG_MODUS=lokal ;;
        -h|--help) sed -n '2,8p' "$0"; exit 0 ;;
        *) abbruch "unbekannte Option: $1" ;;
    esac
    shift
done
FEHLER=0; WARNUNGEN=0
TODO=()
todo() { TODO+=("$1"); }

echo "== Code (Repo $REPO)"
if git -C "$REPO" rev-parse --git-dir >/dev/null 2>&1; then
    ok "Branch $(git -C "$REPO" branch --show-current), Commit $(git -C "$REPO" rev-parse --short HEAD)"
    geaendert=$(git -C "$REPO" status --porcelain --untracked-files=no | wc -l)
    [ "$geaendert" = 0 ] && ok "keine lokal geänderten Dateien" || warn "$geaendert lokal geänderte Datei(en) - git status ansehen, vor dem Umstellen klären (git stash/commit)"
else bad "kein Git-Repository"; fi
for f in lib.sh db-umbau.sh db-zurueck.sh backup.sh restore.sh 4-abnahme.sh; do
    [ -r "$HAERTUNG/$f" ] || bad "integrationen/haertung/$f fehlt - git pull auf den Härtungs-Stand?"
done
[ -r "$SCHEMA_DIR/schema-umbau.psql" ] && [ -r "$SCHEMA_DIR/schema-rolle.psql" ] || bad "docker-compose/postgres/DUMP/schema-*.psql fehlen"
grep -q "location ^~ /vsdata/" "$REPO/default.conf" 2>/dev/null && ok "default.conf enthält die Webroot-Sperren" || { warn "default.conf ohne Webroot-Sperren (alter Stand)"; todo "Code aktualisieren (git pull auf den Härtungs-Stand)"; }
[ -r "$REPO/vs/vs_lib/session_init.php" ] && ok "gehärtetes Session-Modul vorhanden" || { warn "vs_lib/session_init.php fehlt (alter Stand)"; todo "Code aktualisieren (git pull auf den Härtungs-Stand)"; }

echo
echo "== Betriebsart"
if command -v docker >/dev/null 2>&1 && [ -f "$REPO/docker-compose.yml" ] && docker ps --format '{{.Names}}' 2>/dev/null | grep -q 'praxis'; then
    ok "Docker-Betrieb: $(docker ps --format '{{.Names}}' | grep praxis | tr '\n' ' ')"
    DOCKER=1
else
    info "kein laufender Docker-Betrieb erkannt (Installation ohne Docker oder Container aus)"
    DOCKER=0
fi

echo
echo "== Web: $WEB_URL"
c=$(http_code "$WEB_URL/home/login_form.php")
if [ "$c" = 200 ] || [ "$c" = 302 ]; then ok "Login-Seite antwortet ($c)"; else warn "Login-Seite antwortet nicht ($c) - läuft der Server? Adresse mit --url angeben"; fi
KOPF=$(mktemp); trap 'rm -f -- "${KOPF:?}"' EXIT
curl -s -m 10 -D "$KOPF" -o /dev/null "$WEB_URL/home/login_form.php" 2>/dev/null || true
if [ -s "$KOPF" ]; then
    grep -qi '^content-security-policy:' "$KOPF" && ok "Sicherheits-Header aktiv" || { warn "keine Sicherheits-Header (nginx-Konfiguration alt oder Container nicht neu erzeugt)"; todo "Webserver-Konfiguration aktivieren (nginx-Container neu erzeugen)"; }
    grep -qi '^x-powered-by:' "$KOPF" && { warn "X-Powered-By verrät die PHP-Version"; todo "Webserver-Konfiguration aktivieren (nginx-Container neu erzeugen)"; }
    grep -i '^set-cookie:' "$KOPF" | grep -qi httponly && ok "Session-Cookie mit HttpOnly" || { warn "Session-Cookie ohne HttpOnly (alter Code)"; todo "Code aktualisieren und PHP-Container neu erzeugen"; }
fi
for p in /vsdata/ /int_data/ /vendor/autoload.php /composer.json; do
    c=$(http_code "$WEB_URL$p")
    if [ "$c" = 200 ] || [ "$c" = 301 ] || [ "$c" = 302 ] || [ "$c" = 500 ]; then bad "$p ist öffentlich erreichbar ($c)!"; todo "Webserver-Konfiguration aktivieren (nginx-Container neu erzeugen)"
    else ok "$p gesperrt ($c)"; fi
done

echo
echo "== Datenbank"
if pg_erkennen && [ "$(pg_wert postgres "select 1")" = 1 ]; then
    [ "$PG_MODUS" = docker ] && ok "Postgres im Container $PG_CONTAINER ($(pg_wert postgres "show server_version"))" || ok "Postgres lokal ($(pg_wert postgres "show server_version"))"
    [ "$(pg_wert postgres "select 1 from pg_roles where rolname='$APP_ROLLE'")" = 1 ] && ok "Rolle $APP_ROLLE vorhanden" || { info "Rolle $APP_ROLLE noch nicht angelegt"; todo "Datenbank umbauen (Schema vetsoft, Rolle $APP_ROLLE)"; }
    for db in $DB_NAMEN; do
        pg_db_gibt_es "$db" || { info "$db: gibt es hier nicht"; continue; }
        n_pub=$(pg_wert "$db" "select count(*) from pg_tables where schemaname='public'")
        n_vs=$(pg_wert "$db" "select count(*) from pg_tables where schemaname='vetsoft' and tablename='vs_user'")
        mb=$(( $(pg_wert "$db" "select pg_database_size('$db')") / 1048576 ))
        if [ "${n_pub:-1}" = 0 ] && [ "${n_vs:-0}" = 1 ]; then ok "$db: schon im Schema vetsoft ($mb MB)"
        else info "$db: $n_pub Tabellen in public, $mb MB - Umbau nötig"; todo "Datenbank $db umbauen (db-umbau.sh)"; fi
        gross=$(pg_wert "$db" "select count(*) from vs_user" ); [ -n "$gross" ] && info "$db: $gross Benutzer"
    done
    super=$(pg_wert postgres "select string_agg(distinct usename,',') from pg_stat_activity where client_addr is not null and usename='postgres'")
    [ -n "$super" ] && info "die App verbindet derzeit als postgres (Superuser) - nach dem Umbau als $APP_ROLLE"
else
    warn "Postgres nicht erreichbar (weder Container noch psql) - Datenbank-Prüfungen übersprungen"
fi

echo
echo "== Zugangsdaten und Konfiguration"
if [ "$(env_get VS_DB_USER)" = "$APP_ROLLE" ] && [ -n "$(env_get VS_DB_PASSWORD)" ]; then ok "App-Zugang ($APP_ROLLE) steht in .env bzw. Umgebung"
else info "App-Zugang noch nicht eingetragen (db-umbau.sh trägt ihn ein)"; fi
if [ "$DOCKER" = 1 ]; then
    php_c=$(docker ps --format '{{.Names}}' | grep 'php-fpm-praxis' | head -n 1)
    if [ -n "$php_c" ]; then
        docker exec "$php_c" php -r 'exit(ini_get("expose_php")==="" || ini_get("expose_php")==="0" ? 0 : 1);' 2>/dev/null \
            && ok "PHP: expose_php aus (Image enthält die neue php.ini)" || { info "PHP-Image hat noch die alte php.ini (expose_php an) - unkritisch, nginx versteckt den Header; Image neu bauen"; todo "PHP-Image neu bauen (docker compose build php-fpm-praxis)"; }
        docker exec "$php_c" test -d /var/www/html/vs/vendor 2>/dev/null && ok "Composer-Abhängigkeiten vorhanden (vendor)" || warn "vs/vendor fehlt"
        sed -n 's/.*"smalot\/pdfparser": "\([^"]*\)".*/\1/p' "$REPO/vs/composer.json" | grep -q '^\*$' && { info "composer.json hat unpinned Pakete (alter Stand)"; todo "Abhängigkeiten aktualisieren (composer install)"; }
    fi
    pub=$(docker port "$PG_CONTAINER" 2>/dev/null | grep -vE '(127\.0\.0\.1|\[::1\]|::1)' || true)
    [ -z "$pub" ] && ok "Postgres-Port nicht von außen erreichbar" || bad "Postgres-Port nach außen veröffentlicht: $pub"
fi

echo
echo "== Daten, Platz, Sicherung"
if [ -d "$REPO/vs/vsdata" ]; then info "vs/vsdata (Dokumente, Fotos, LDT): $(du -sh "$REPO/vs/vsdata" 2>/dev/null | cut -f1)"; fi
for d in "$REPO"/vs/Roentgen-Export*; do
    [ -d "$d" ] && info "Röntgen-Export im Webroot: $(basename "$d") ($(du -sh "$d" 2>/dev/null | cut -f1)) - per nginx gesperrt; der Umzug nach außerhalb ist eine eigene Aufgabe (siehe README)"
done
mkdir -p "$BACKUP_DIR" 2>/dev/null
frei_gb=$(( $(df -Pk "$BACKUP_DIR" 2>/dev/null | awk 'NR==2{print $4}') / 1048576 ))
info "Sicherungsordner $BACKUP_DIR: ${frei_gb:-?} GB frei"
crontab -l 2>/dev/null | grep -v '^\s*#' | grep -q 'haertung/backup.sh' && ok "nächtliche Sicherung per Cron eingerichtet" || { info "keine nächtliche Sicherung eingerichtet"; todo "Nächtliche Sicherung einrichten (backup-cron.sh --einrichten)"; }

echo
echo "== Ergebnis"
if [ ${#TODO[@]} -eq 0 ]; then echo "Alles bereits gehärtet. Zur Kontrolle: bash integrationen/haertung/4-abnahme.sh"
else
    echo "Noch nötig:"; printf '%s\n' "${TODO[@]}" | sort -u | sed 's/^/   - /'
    echo "Weiter mit: bash integrationen/haertung/2-sichern.sh   danach   bash integrationen/haertung/3-umstellen.sh --trocken"
fi
[ "$FEHLER" = 0 ]
