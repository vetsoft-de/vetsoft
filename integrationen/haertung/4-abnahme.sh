#!/bin/bash
#
# 4-abnahme.sh - prüft, ob die Härtung auf diesem Server vollständig und wirksam ist. Ändert nichts,
# braucht kein sudo. Rückgabewert 1, wenn eine Prüfung fehlschlägt (Warnungen zählen nicht).
#
#   bash integrationen/haertung/4-abnahme.sh                 gegen http://localhost:8080 (VS_WEB_URL überschreibt)
#   bash integrationen/haertung/4-abnahme.sh --url https://praxis.example   andere Adresse (z. B. mit TLS)
#   bash integrationen/haertung/4-abnahme.sh --lokal         Postgres ohne Docker (psql)
#
# Geprüft werden: gesperrte Pfade (vsdata, Röntgen-Export, vendor, Dotfiles ...), Sicherheits-Header,
# Cookie-Flags, Datenbank (Schema, Rolle, Besitzer, keine Superuser-Verbindung der App), Zugangsdaten-Datei,
# Backup (vorhanden, frisch, Cron), Postgres-Port nur lokal.
set -u -o pipefail
# shellcheck source=lib.sh
. "$(cd "$(dirname "$(readlink -f "$0")")" && pwd)/lib.sh"

while [ $# -gt 0 ]; do
    case $1 in
        --url) shift; WEB_URL=${1%/} ;;
        --lokal) PG_MODUS=lokal ;;
        --rolle) shift; APP_ROLLE=$1 ;;
        -h|--help) sed -n '2,12p' "$0"; exit 0 ;;
        *) abbruch "unbekannte Option: $1" ;;
    esac
    shift
done
FEHLER=0; WARNUNGEN=0
KOPF=$(mktemp); trap 'rm -f -- "${KOPF:?}"' EXIT

echo "== Web: $WEB_URL"
c=$(http_code "$WEB_URL/home/login_form.php")
if [ "$c" = 200 ] || [ "$c" = 302 ]; then ok "Login-Seite antwortet ($c)"; else bad "Login-Seite antwortet nicht ($c)"; fi
curl -s -m 10 -D "$KOPF" -o /dev/null "$WEB_URL/home/login_form.php" 2>/dev/null || true

echo
echo "== Gesperrte Pfade (erwartet 403 oder 404)"
gesperrt() {  # Pfad
    local code; code=$(http_code "$WEB_URL$1")
    if [ "$code" = 403 ] || [ "$code" = 404 ]; then ok "$1 -> $code"; else bad "$1 -> $code (darf nicht ausgeliefert werden)"; fi
}
for p in /vsdata/ /vsdata/gdt/ /int_data/ /Roentgen-Export_2026-11-14/ /vendor/autoload.php /composer.json /composer.lock \
         /package.json /.env /.git/config /vs_office_inc/config.inc.php.bak /beispiele.dmp /node_modules/vue/package.json.php \
         /fisk_cli_v2/ /admin/scripts/ /templates/ /install-docs/; do gesperrt "$p"; done
# Freigegebene Frontend-Pakete müssen weiter gehen, sonst ist die Oberfläche kaputt
for p in /node_modules/vue/dist/vue.global.prod.js /node_modules/bootstrap/dist/css/bootstrap.min.css; do
    code=$(http_code "$WEB_URL$p")
    if [ "$code" = 200 ]; then ok "$p -> 200 (Frontend-Paket erreichbar)"; else warn "$p -> $code (Frontend-Paket nicht erreichbar? Oberfläche prüfen)"; fi
done

echo
echo "== Sicherheits-Header"
kopf_hat() { grep -qi "^$1:" "$KOPF"; }
for h in X-Content-Type-Options X-Frame-Options Referrer-Policy Permissions-Policy Content-Security-Policy; do
    if kopf_hat "$h"; then ok "$h gesetzt"; else bad "$h fehlt (nginx-Konfiguration nicht aktiv? Container neu erzeugen)"; fi
done
if kopf_hat X-Powered-By; then bad "X-Powered-By verrät die PHP-Version"; else ok "kein X-Powered-By"; fi
if grep -qiE '^server:.*[0-9]\.[0-9]' "$KOPF"; then bad "Server-Header nennt eine Versionsnummer"; else ok "Server-Header ohne Version"; fi
if [[ $WEB_URL == https://* ]]; then
    if kopf_hat Strict-Transport-Security; then ok "HSTS gesetzt"; else info "HSTS nicht gesetzt (Standard; im Caddyfile einschalten, wenn HTTPS dauerhaft läuft)"; fi
fi

echo
echo "== Session-Cookie"
cookie=$(grep -i '^set-cookie:' "$KOPF" | head -n 1)
if [ -z "$cookie" ]; then
    warn "Login-Seite setzt kein Cookie (Session beginnt erst beim Login?) - Cookie-Flags nicht prüfbar"
else
    grep -qi 'httponly' <<< "$cookie" && ok "Cookie HttpOnly" || bad "Cookie ohne HttpOnly"
    grep -qi 'samesite=\(lax\|strict\)' <<< "$cookie" && ok "Cookie SameSite gesetzt" || bad "Cookie ohne SameSite"
    if [[ $WEB_URL == https://* ]]; then grep -qi 'secure' <<< "$cookie" && ok "Cookie Secure (HTTPS)" || bad "HTTPS, aber Cookie ohne Secure"; fi
fi

echo
echo "== Datenbank"
if pg_erkennen && [ "$(pg_wert postgres "select 1")" = 1 ]; then
    [ "$PG_MODUS" = docker ] && ok "Postgres im Container $PG_CONTAINER" || ok "Postgres lokal"
    if [ "$(pg_wert postgres "select 1 from pg_roles where rolname='$APP_ROLLE'")" = 1 ]; then
        ok "Rolle $APP_ROLLE vorhanden"
        [ "$(pg_wert postgres "select rolsuper or rolcreatedb or rolcreaterole from pg_roles where rolname='$APP_ROLLE'")" = f ] \
            && ok "$APP_ROLLE ist kein Superuser und darf keine DBs/Rollen anlegen" || bad "$APP_ROLLE hat zu viele Rechte"
    else bad "Rolle $APP_ROLLE fehlt (db-umbau.sh nicht gelaufen?)"; fi
    for db in $DB_NAMEN; do
        pg_db_gibt_es "$db" || { info "$db: nicht vorhanden"; continue; }
        n_vs=$(pg_wert "$db" "select count(*) from pg_tables where schemaname='vetsoft'")
        n_pub=$(pg_wert "$db" "select count(*) from pg_tables where schemaname='public'")
        if [ "${n_vs:-0}" -gt 30 ] && [ "${n_pub:-1}" = 0 ]; then ok "$db: $n_vs Tabellen im Schema vetsoft, public leer"
        else bad "$db: Schema nicht umgebaut (vetsoft: ${n_vs:-?}, public: ${n_pub:-?} Tabellen)"; fi
        besitzer=$(pg_wert "$db" "select count(*) from pg_tables where schemaname='vetsoft' and tableowner<>'$APP_ROLLE'")
        [ "$besitzer" = 0 ] && ok "$db: alle Tabellen gehören $APP_ROLLE" || bad "$db: $besitzer Tabellen mit anderem Besitzer"
        sp=$(pg_wert postgres "select coalesce((select array_to_string(setconfig,',') from pg_db_role_setting s where s.setdatabase=d.oid and s.setrole=0 limit 1),'') from pg_database d where datname='$db'")
        [[ $sp == *search_path*vetsoft* ]] && ok "$db: search_path enthält vetsoft" || bad "$db: search_path der Datenbank fehlt ($sp)"
        if [ "$(pg_wert postgres "select has_database_privilege('public','$db','CONNECT')")" = f ]; then ok "$db: PUBLIC darf nicht verbinden"
        else warn "$db: jeder Postgres-Benutzer darf verbinden (CONNECT für PUBLIC)"; fi
        sicherungen=$(pg_wert postgres "select count(*) from pg_database where datname like '${db}\_backup\_%'")
        if [ "${sicherungen:-0}" -ge 1 ]; then info "$db: $sicherungen Sicherungs-Datenbank(en) ${db}_backup_* (nach einigen Wochen Betrieb von Hand entfernen)"; fi
    done
    # Mit welchem Benutzer verbindet die App wirklich? (nur sichtbar, solange PHP Verbindungen offen hat)
    fremd=$(pg_wert postgres "select string_agg(distinct usename, ',') from pg_stat_activity where datname in ($(printf "'%s'," $DB_NAMEN | sed 's/,$//')) and usename not in ('$APP_ROLLE','postgres')")
    [ -z "$fremd" ] && ok "keine Verbindungen anderer Benutzer als $APP_ROLLE/postgres" || warn "Verbindungen von: $fremd"
    app_super=$(pg_wert postgres "select count(*) from pg_stat_activity a join pg_roles r on r.rolname=a.usename where a.datname in ($(printf "'%s'," $DB_NAMEN | sed 's/,$//')) and a.application_name='' and r.rolsuper and a.client_addr is not null")
    [ "${app_super:-0}" = 0 ] && ok "keine Superuser-Verbindung über das Netz (App arbeitet als $APP_ROLLE)" || bad "$app_super Superuser-Verbindung(en) über TCP - PHP verbindet noch als postgres (.env/PHP-Container prüfen)"
else
    warn "Postgres nicht erreichbar (weder Container noch psql) - Datenbank-Prüfungen übersprungen"
fi

echo
echo "== Zugangsdaten"
if [ -e "$ENV_DATEI" ]; then
    mode=$(stat -c %a "$ENV_DATEI")
    [ "${mode: -1}" = 0 ] && [ "${mode:1:1}" -le 4 ] && ok ".env Rechte $mode" || warn ".env hat Rechte $mode (empfohlen 600)"
    [ "$(env_get VS_DB_USER)" = "$APP_ROLLE" ] && ok "VS_DB_USER=$APP_ROLLE in der .env" || info "VS_DB_USER nicht in der .env (bei Installation ohne Docker: $ZUGANG_DATEI)"
    [ -n "$(env_get VS_DB_PASSWORD)" ] && ok "VS_DB_PASSWORD gesetzt (Wert wird nicht angezeigt)" || info "kein VS_DB_PASSWORD in der .env"
else
    info "keine .env ($ENV_DATEI) - bei Installation ohne Docker gilt $ZUGANG_DATEI"
fi
if [ -e "$ZUGANG_DATEI" ]; then
    mode=$(stat -c %a "$ZUGANG_DATEI"); [ "${mode: -2}" = 00 ] && ok "$(basename "$ZUGANG_DATEI") Rechte $mode" || warn "$(basename "$ZUGANG_DATEI") hat Rechte $mode (empfohlen 600)"
fi
if git -C "$REPO" check-ignore -q "vs/vs_office_inc/db_zugang.local.php" 2>/dev/null; then ok "db_zugang.local.php steht in .gitignore"; else warn "db_zugang.local.php nicht in .gitignore"; fi

echo
echo "== Backup"
neueste=$(find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -regextype posix-extended -regex '.*/[0-9]{8}-[0-9]{6}' -exec test -f '{}/SHA256SUMS' \; -print 2>/dev/null | sort | tail -n 1)
if [ -n "$neueste" ]; then
    alter_h=$(( ( $(date +%s) - $(stat -c %Y "$neueste") ) / 3600 ))
    if ( cd "$neueste" && sha256sum -c --quiet SHA256SUMS ) >/dev/null 2>&1; then ok "letzte Sicherung $(basename "$neueste") (vor ${alter_h} h), Prüfsummen stimmen"
    else bad "letzte Sicherung $(basename "$neueste"): Prüfsummen stimmen nicht"; fi
    [ "$alter_h" -le 48 ] || warn "letzte Sicherung ist älter als 48 Stunden - läuft der Cronjob? (bash integrationen/haertung/backup-cron.sh --status)"
else
    warn "keine Sicherung in $BACKUP_DIR - bash integrationen/haertung/backup.sh"
fi
if crontab -l 2>/dev/null | grep -v '^\s*#' | grep -q 'haertung/backup.sh'; then ok "crontab ($(id -un)) ruft backup.sh auf"
else warn "keine Cron-Zeile für backup.sh bei $(id -un) (bash integrationen/haertung/backup-cron.sh --einrichten)"; fi

echo
echo "== Netz"
if [ "$PG_MODUS" = docker ] && [ -n "${PG_CONTAINER:-}" ]; then
    pub=$(docker port "$PG_CONTAINER" 2>/dev/null | grep -vE '(127\.0\.0\.1|\[::1\]|::1)' || true)
    if [ -z "$pub" ]; then ok "Postgres-Port ist nicht von außen erreichbar"; else bad "Postgres-Port nach außen veröffentlicht: $pub"; fi
fi
if [ -d "$REPO/vs/Roentgen-Export_2026-11-14" ] || ls -d "$REPO"/vs/Roentgen-Export* >/dev/null 2>&1; then
    warn "Röntgen-Export liegt noch im Webroot (vs/Roentgen-Export*) - per nginx gesperrt, gehört aber langfristig außerhalb"
fi

echo
if [ "$FEHLER" = 0 ]; then echo "Abnahme bestanden ($WARNUNGEN Warnung(en))."; exit 0; fi
echo "$FEHLT $FEHLER Prüfung(en) fehlgeschlagen ($WARNUNGEN Warnung(en))."; exit 1
