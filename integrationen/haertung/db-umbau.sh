#!/bin/bash
#
# db-umbau.sh - baut die VetSoft-Datenbanken auf das gehärtete Layout um:
#
#   * alle Objekte (Tabellen, Sequenzen, ...) liegen im eigenen Schema "vetsoft" statt in "public"
#   * die App verbindet als eingeschränkte Rolle (Standard "vs_app", KEIN Superuser) statt als postgres
#   * "public" ist leer/nur lesbar, die DB ist nur für die App-Rolle (und Superuser) zugänglich
#   * die bisherige Datenbank bleibt als Sicherung erhalten (<name>_backup_<Datum>), es wird NICHTS gelöscht
#
# Ablauf je Datenbank (vetsoft, vetsoft_neu):
#   1. Dump nach $BACKUP_DIR (außerhalb des Repos) und Prüfung, dass er lesbar ist
#   2. Zeilenzahlen aller Tabellen und Stände aller Sequenzen merken
#   3. Neue Verbindungen sperren, Sitzungen beenden, DB in <name>_backup_<Datum> umbenennen
#   4. Neue DB unter dem alten Namen als Kopie der Sicherung anlegen
#   5. Schema-Umbau + Rechte (docker-compose/postgres/DUMP/schema-umbau.psql)
#   6. Prüfen: gleiche Zeilenzahlen/Sequenzen, App-Rolle kann arbeiten, aber nichts Verbotenes
#   Schlägt etwas fehl, wird automatisch zurückgetauscht (Sicherung zurück auf den Originalnamen; die
#   halbfertige Neuanlage wird nur umbenannt, nie gelöscht).
# Danach (außer mit --nur-db): Zugang in .env bzw. vs_office_inc/db_zugang.local.php eintragen,
# PHP-Container neu starten, Web-Prüfung.
#
#   bash integrationen/haertung/db-umbau.sh --trocken     nur prüfen, nichts ändern
#   bash integrationen/haertung/db-umbau.sh               umbauen (kurze Betriebspause, Minuten je nach DB-Größe)
#
# Optionen:
#   --trocken        nichts ändern, nur Voraussetzungen prüfen und Plan anzeigen
#   --nur-db         nur die Datenbanken umbauen, .env/PHP-Container nicht anfassen (für Tests/Scratch-DBs)
#   --ohne-stop      PHP-Container nicht anhalten (die DB-Sperre per ALLOW_CONNECTIONS genügt meist)
#   --lokal          kein Docker: psql als Benutzer postgres (Installation ohne Docker)
#   --db NAME        nur diese DB (mehrfach möglich); Standard: vetsoft vetsoft_neu (soweit vorhanden)
#   --rolle NAME     Name der App-Rolle (Standard vs_app)
#   --backup-dir DIR Ablage der Dumps (Standard ~/vetsoft-backups)
set -u -o pipefail
# shellcheck source=lib.sh
. "$(cd "$(dirname "$(readlink -f "$0")")" && pwd)/lib.sh"

TROCKEN=0; NUR_DB=0; OHNE_STOP=0; DBS=()
while [ $# -gt 0 ]; do
    case $1 in
        --trocken) TROCKEN=1 ;;
        --nur-db) NUR_DB=1 ;;
        --ohne-stop) OHNE_STOP=1 ;;
        --lokal) PG_MODUS=lokal ;;
        --db) shift; DBS+=("$1") ;;
        --rolle) shift; APP_ROLLE=$1 ;;
        --backup-dir) shift; BACKUP_DIR=$1 ;;
        -h|--help) sed -n '2,32p' "$0"; exit 0 ;;
        *) abbruch "unbekannte Option: $1" ;;
    esac
    shift
done
[ ${#DBS[@]} -gt 0 ] || read -r -a DBS <<< "$DB_NAMEN"
FEHLER=0; STAMP=$(date +%Y%m%d); STAMP_FEIN=$(date +%Y%m%d-%H%M%S)

echo "== Voraussetzungen"
pg_erkennen || abbruch "weder ein Postgres-Container (*-postgres-praxis-N) noch psql gefunden"
[ "$PG_MODUS" = docker ] && ok "Postgres im Container $PG_CONTAINER" || ok "Postgres lokal (psql)"
[ "$(pg_wert postgres "select 1")" = 1 ] || abbruch "keine Verbindung als Superuser zu Postgres"
for f in schema-rolle.psql schema-umbau.psql; do
    [ -r "$SCHEMA_DIR/$f" ] || abbruch "$SCHEMA_DIR/$f fehlt (git pull?)"
done
[[ $APP_ROLLE =~ ^[a-z][a-z0-9_]{1,30}$ ]] || abbruch "Rollenname '$APP_ROLLE' ungültig (nur a-z, 0-9, _)"
mkdir -p "$BACKUP_DIR" && [ -w "$BACKUP_DIR" ] || abbruch "Backup-Verzeichnis $BACKUP_DIR nicht beschreibbar"
chmod 700 "$BACKUP_DIR" 2>/dev/null || true
ok "Backup-Verzeichnis: $BACKUP_DIR"

ZU_BAUEN=()
for db in "${DBS[@]}"; do
    [[ $db =~ ^[a-z][a-z0-9_]{0,40}$ ]] || abbruch "Datenbankname '$db' ungültig"
    if ! pg_db_gibt_es "$db"; then info "$db: gibt es nicht - übersprungen"; continue; fi
    n_public=$(pg_wert "$db" "select count(*) from pg_tables where schemaname='public'")
    n_vs=$(pg_wert "$db" "select count(*) from pg_tables where schemaname='vetsoft' and tablename='vs_user'")
    if [ "$n_public" = 0 ] && [ "$n_vs" = 1 ]; then ok "$db: schon umgebaut (Tabellen liegen im Schema vetsoft)"; continue; fi
    groesse=$(pg_wert "$db" "select pg_database_size('$db')")
    frei=$(df -Pk "$BACKUP_DIR" | awk 'NR==2{print $4*1024}')
    if [ "$frei" -lt $(( groesse * 3 )) ]; then abbruch "$db: zu wenig Platz in $BACKUP_DIR (frei $((frei/1048576)) MB, nötig ca. $((groesse*3/1048576)) MB)"; fi
    ok "$db: $n_public Tabellen in public, $((groesse/1048576)) MB - wird umgebaut"
    ZU_BAUEN+=("$db")
done
[ ${#ZU_BAUEN[@]} -gt 0 ] || { echo; echo "Nichts zu tun."; exit 0; }

# ---------------------------------------------------------------- Passwort der App-Rolle
# Bekanntes Passwort (Umgebung/.env) wird weiterverwendet. Gibt es die Rolle schon, ohne dass das Passwort
# bekannt ist, würde ein neues Zufallspasswort den laufenden Betrieb aussperren (die App kennt nur das alte):
# dann abbrechen. Bei --nur-db (Tests/Scratch-DBs) deshalb einen anderen Rollennamen wählen: --rolle NAME.
if [ "$PG_MODUS" = docker ]; then ZUGANG_ORT=$ENV_DATEI; else ZUGANG_ORT=$ZUGANG_DATEI; fi
APP_PW=""
if [ "$(env_get VS_DB_USER)" = "$APP_ROLLE" ]; then APP_PW=$(env_get VS_DB_PASSWORD); fi
if [ -n "$APP_PW" ]; then ok "App-Zugang steht schon in der Umgebung/.env - Passwort bleibt"
elif [ "$(pg_wert postgres "select 1 from pg_roles where rolname='$APP_ROLLE'")" = 1 ]; then
    abbruch "Rolle $APP_ROLLE gibt es schon, ihr Passwort ist aber nicht bekannt (.env/Umgebung). Ein neues würde die laufende App aussperren. Für Tests: --rolle <anderer_name>. Nutzt die App die Rolle noch nicht (z. B. nach einem abgebrochenen Lauf: VS_DB_USER fehlt in $ZUGANG_ORT), VS_DB_USER=$APP_ROLLE und ein neues VS_DB_PASSWORD in die .env eintragen und das Skript erneut starten: Es setzt das Passwort der Rolle neu."
else APP_PW=$(zufalls_passwort); fi

echo
echo "== Plan"
for db in "${ZU_BAUEN[@]}"; do
    echo "   $db -> Sicherung ${db}_backup_$STAMP (alte DB), neue $db mit Schema vetsoft, Besitzer/Zugang: $APP_ROLLE"
done
if [ "$NUR_DB" = 0 ]; then
    echo "   danach: Zugang ($APP_ROLLE) nach ${ZUGANG_ORT:-?} schreiben, PHP-Container neu starten, Web-Prüfung"
fi
if [ "$TROCKEN" = 1 ]; then echo; echo "(--trocken: nichts geändert)"; exit 0; fi

# ---------------------------------------------------------------- Ausführung
PHP_GESTOPPT=0
php_starten() {
    if [ "$PHP_GESTOPPT" = 1 ] && [ "$PG_MODUS" = docker ]; then
        dc start php-fpm-praxis >/dev/null 2>&1 && info "PHP-Container wieder gestartet"
        PHP_GESTOPPT=0
    fi
}
trap php_starten EXIT
if [ "$PG_MODUS" = docker ] && [ "$OHNE_STOP" = 0 ] && [ "$NUR_DB" = 0 ]; then
    info "PHP-Container wird für die Dauer des Umbaus angehalten (Betriebspause)"
    dc stop php-fpm-praxis >/dev/null 2>&1 && PHP_GESTOPPT=1
fi

echo
echo "== Rolle $APP_ROLLE"
if { echo "\\set app_role '$APP_ROLLE'"; echo "\\set app_pw '$APP_PW'"; cat "$SCHEMA_DIR/schema-rolle.psql"; } \
        | pg_psql -d postgres -q -v ON_ERROR_STOP=1 >/dev/null; then
    ok "Rolle $APP_ROLLE angelegt/aktualisiert (kein Superuser)"
else abbruch "Rolle konnte nicht angelegt werden"; fi

zaehlstand() {  # DB -> "tabelle|zeilen" sortiert; Altlast im Schema vetsoft wird als *_altkopie geführt
    pg_wert "$1" "select case when table_schema='vetsoft' and exists (select 1 from information_schema.tables t2 where t2.table_schema='public' and t2.table_name=t.table_name)
                              then table_name||'_altkopie' else table_name end
                         || '|' || (xpath('/row/c/text()', query_to_xml(format('select count(*) as c from %I.%I', table_schema, table_name), false, true, '')))[1]::text
                    from information_schema.tables t where table_schema in ('public','vetsoft') and table_type='BASE TABLE' order by 1"
}
sequenzstand() {  # DB -> "sequenz|stand"; Altlast im Schema vetsoft wie bei den Tabellen als *_altkopie
    pg_wert "$1" "select case when s.schemaname='vetsoft' and exists (select 1 from pg_sequences s2 where s2.schemaname='public' and s2.sequencename=s.sequencename)
                              then s.sequencename||'_altkopie' else s.sequencename end
                         || '|' || coalesce(s.last_value::text,'-')
                    from pg_sequences s where s.schemaname in ('public','vetsoft') order by 1"
}

umbauen() {  # DB
    local db=$1 backup="${1}_backup_$STAMP" dump="$BACKUP_DIR/${1}-vor-umbau-$STAMP_FEIN.dump" z_vor z_nach s_vor s_nach
    pg_db_gibt_es "$backup" && backup="${1}_backup_$STAMP_FEIN"
    echo
    echo "== $db"
    info "Dump nach $dump"
    pg_dump_sup -Fc -d "$db" > "$dump" || { bad "$db: Dump fehlgeschlagen"; return 1; }
    chmod 600 "$dump"
    local eintraege; eintraege=$(pg_restore_sup -l < "$dump" 2>/dev/null | wc -l)
    [ "$eintraege" -gt 50 ] || { bad "$db: Dump unplausibel ($eintraege Einträge)"; return 1; }
    ok "Dump geschrieben ($(du -h "$dump" | cut -f1), $eintraege Einträge)"

    z_vor=$(zaehlstand "$db"); s_vor=$(sequenzstand "$db")
    [ -n "$z_vor" ] || { bad "$db: Zeilenzahlen nicht ermittelbar"; return 1; }

    info "Neue Verbindungen sperren, Sitzungen beenden, umbenennen in $backup"
    pg_psql -d postgres -q -v ON_ERROR_STOP=1 -c "ALTER DATABASE \"$db\" ALLOW_CONNECTIONS false" >/dev/null || { bad "$db: Sperren fehlgeschlagen"; return 1; }
    pg_psql -d postgres -q -c "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname='$db' AND pid <> pg_backend_pid()" >/dev/null
    sleep 1
    if ! pg_psql -d postgres -q -v ON_ERROR_STOP=1 -c "ALTER DATABASE \"$db\" RENAME TO \"$backup\"" 2>/dev/null; then
        pg_psql -d postgres -q -c "ALTER DATABASE \"$db\" ALLOW_CONNECTIONS true" >/dev/null
        bad "$db: Umbenennen nicht möglich (noch Verbindungen? - PHP-Container/Cron stoppen und neu starten)"; return 1
    fi
    zurueck() {  # Notausstieg: Sicherung zurück auf den Originalnamen
        warn "$db: Rückabwicklung"
        if pg_db_gibt_es "$db"; then pg_psql -d postgres -q -c "ALTER DATABASE \"$db\" RENAME TO \"${db}_fehlgeschlagen_$STAMP_FEIN\"" >/dev/null; fi
        pg_psql -d postgres -q -c "ALTER DATABASE \"$backup\" RENAME TO \"$db\"" >/dev/null
        pg_psql -d postgres -q -c "ALTER DATABASE \"$db\" ALLOW_CONNECTIONS true" >/dev/null
        info "$db: alter Zustand wiederhergestellt (halbfertige Neuanlage heißt ${db}_fehlgeschlagen_$STAMP_FEIN)"
    }
    info "Neue Datenbank $db als Kopie von $backup"
    if ! pg_psql -d postgres -q -v ON_ERROR_STOP=1 -c "CREATE DATABASE \"$db\" TEMPLATE \"$backup\"" >/dev/null; then
        bad "$db: Anlegen der Kopie fehlgeschlagen"; zurueck; return 1
    fi
    info "Schema-Umbau und Rechte"
    if ! { echo "\\set app_role '$APP_ROLLE'"; cat "$SCHEMA_DIR/schema-umbau.psql"; } | pg_psql -d "$db" -q -v ON_ERROR_STOP=1 >/dev/null; then
        bad "$db: Schema-Umbau fehlgeschlagen"; zurueck; return 1
    fi
    z_nach=$(zaehlstand "$db"); s_nach=$(sequenzstand "$db")
    if [ "$z_vor" != "$z_nach" ]; then bad "$db: Zeilenzahlen weichen ab"; diff <(echo "$z_vor") <(echo "$z_nach") | head -10; zurueck; return 1; fi
    if [ "$s_vor" != "$s_nach" ]; then bad "$db: Sequenzstände weichen ab"; diff <(echo "$s_vor") <(echo "$s_nach") | head -10; zurueck; return 1; fi
    ok "$db: $(echo "$z_nach" | wc -l) Tabellen, $(echo "$s_nach" | wc -l) Sequenzen - Zahlen und Stände identisch"
    local rest; rest=$(pg_wert "$db" "select count(*) from pg_class where relnamespace='public'::regnamespace")
    [ "$rest" = 0 ] || { bad "$db: in public sind noch $rest Objekte"; zurueck; return 1; }
    # Rechte-Test als App-Rolle (über TCP, mit Passwort)
    if ! app_rolle_pruefen "$db"; then zurueck; return 1; fi
    pg_psql -d postgres -q -c "ALTER DATABASE \"$backup\" ALLOW_CONNECTIONS true" >/dev/null
    ok "$db: umgebaut. Sicherung: Datenbank $backup und Dump $dump"
    UMGEBAUT+=("$db")
}

# Prüft als App-Rolle: Lesen/Schreiben geht, Anlegen in public und Superuser-Dinge gehen nicht.
app_rolle_pruefen() {
    local db=$1 out ok1 ok2 ok3
    pg_psql_app() {
        if [ "$PG_MODUS" = docker ]; then docker exec -i -e PGPASSWORD="$APP_PW" "$PG_CONTAINER" psql -h 127.0.0.1 -U "$APP_ROLLE" -d "$db" -X -q -At "$@"
        else PGPASSWORD="$APP_PW" psql -h 127.0.0.1 -U "$APP_ROLLE" -d "$db" -X -q -At "$@"; fi
    }
    out=$(pg_psql_app -v ON_ERROR_STOP=1 -c "select current_user, (select rolsuper from pg_roles where rolname=current_user), (select count(*) from vs_user)" 2>&1) \
        || { bad "$db: App-Rolle kann nicht lesen/anmelden: $(echo "$out" | head -1)"; return 1; }
    [[ $out == "$APP_ROLLE|f|"* ]] || { bad "$db: App-Rolle ist unerwartet Superuser oder falsch: $out"; return 1; }
    pg_psql_app -v ON_ERROR_STOP=1 -c "begin; create table vs__rechtetest(i int); insert into vs__rechtetest values (1); drop table vs__rechtetest; rollback" >/dev/null 2>&1 \
        || { bad "$db: App-Rolle darf im Schema vetsoft nicht arbeiten (DDL/DML)"; return 1; }
    if pg_psql_app -c "create table public.vs__verboten(i int)" >/dev/null 2>&1; then
        pg_psql -d "$db" -q -c "drop table if exists public.vs__verboten" >/dev/null
        bad "$db: App-Rolle darf in public anlegen"; return 1
    fi
    if pg_psql_app -c "select count(*) from pg_authid" >/dev/null 2>&1; then bad "$db: App-Rolle liest pg_authid"; return 1; fi
    ok "$db: App-Rolle $APP_ROLLE arbeitet im Schema vetsoft, ist kein Superuser, public/pg_authid gesperrt"
}

UMGEBAUT=()
for db in "${ZU_BAUEN[@]}"; do umbauen "$db"; done

[ "${FEHLER:-0}" = 0 ] || { echo; echo "$FEHLT Umbau nicht vollständig - siehe oben. Betroffene DBs wurden zurückgetauscht."; exit 1; }

# ---------------------------------------------------------------- App umstellen
if [ "$NUR_DB" = 1 ]; then
    echo; echo "(--nur-db: .env/PHP-Container nicht angefasst. Zugang der App-Rolle: Benutzer $APP_ROLLE, Passwort wie übergeben/generiert)"
    exit 0
fi
echo
echo "== App auf die neue Rolle umstellen"
if [ "$PG_MODUS" = docker ]; then
    env_set VS_DB_USER "$APP_ROLLE"; env_set VS_DB_PASSWORD "$APP_PW"
    chmod 600 "$ENV_DATEI" 2>/dev/null || true
    ok "Zugang in $ENV_DATEI eingetragen (VS_DB_USER, VS_DB_PASSWORD)"
    dc up -d --force-recreate --no-deps php-fpm-praxis >/dev/null 2>&1 && ok "PHP-Container mit neuem Zugang gestartet" || bad "PHP-Container konnte nicht gestartet werden"
    PHP_GESTOPPT=0
    sleep 3
else
    umask 077
    printf '<?php\n// Zugang der VetSoft-App zur Datenbank (von integrationen/haertung/db-umbau.sh erzeugt, nicht einchecken)\nreturn [%s => %s, %s => %s];\n' \
        "'user'" "'$APP_ROLLE'" "'password'" "'$APP_PW'" > "$ZUGANG_DATEI"
    ok "Zugang in $ZUGANG_DATEI geschrieben (Rechte 600; PHP-FPM muss die Datei lesen können - Besitzer prüfen)"
    warn "PHP-FPM bzw. den Webserver bitte neu starten (OPcache)"
fi
c=$(http_code "$WEB_URL/home/login_form.php")
if [ "$c" = 200 ] || [ "$c" = 302 ]; then ok "Login-Seite antwortet ($c)"; else bad "Login-Seite antwortet nicht ($c) - siehe db-zurueck.sh"; fi
echo
echo "Fertig. Nächste Schritte: bash integrationen/haertung/4-abnahme.sh"
echo "Rückweg (falls nötig): bash integrationen/haertung/db-zurueck.sh"
echo "Die Sicherungs-Datenbanken (*_backup_*) bleiben bestehen; erst nach einigen Wochen Betrieb von Hand löschen."
[ "${FEHLER:-0}" = 0 ]
