#!/bin/bash
#
# restore.sh - spielt einen Datenbank-Dump aus backup.sh zurück - oder prüft nur, ob er sich zurückspielen lässt.
#
#   bash integrationen/haertung/restore.sh --pruefen <dump>                  Probe-Restore in eine Wegwerf-DB (Betrieb unberührt)
#   bash integrationen/haertung/restore.sh --db vetsoft <dump> [--trocken]   echter Restore
#
# Echter Restore (ersetzt die Datenbank, ohne etwas zu löschen):
#   1. Dump in eine neue DB "<db>_restore_<Zeit>" einspielen und prüfen (Tabellen, vs_user vorhanden)
#   2. Verbindungen sperren, die aktuelle DB in "<db>_vor_restore_<Zeit>" umbenennen
#   3. die wiederhergestellte DB unter dem Namen <db> einsetzen, Schema-/Rechte-Umbau (idempotent) anwenden
# Die bisherige Datenbank bleibt als <db>_vor_restore_<Zeit> erhalten. Mit --stop hält das Skript den
# PHP-Container für die Dauer an (Docker), sonst vorher selbst anhalten: docker compose stop php-fpm-praxis
# Der Probe-Restore entfernt nur die von ihm selbst angelegte Wegwerf-Datenbank.
set -u -o pipefail
# shellcheck source=lib.sh
. "$(cd "$(dirname "$(readlink -f "$0")")" && pwd)/lib.sh"

MODUS=echt; DB=""; DUMP=""; TROCKEN=0; STOP=0
while [ $# -gt 0 ]; do
    case $1 in
        --pruefen) MODUS=pruefen ;;
        --db) shift; DB=$1 ;;
        --trocken) TROCKEN=1 ;;
        --stop) STOP=1 ;;
        --lokal) PG_MODUS=lokal ;;
        --rolle) shift; APP_ROLLE=$1 ;;
        -h|--help) sed -n '2,16p' "$0"; exit 0 ;;
        -*) abbruch "unbekannte Option: $1" ;;
        *) DUMP=$1 ;;
    esac
    shift
done
[ -n "$DUMP" ] && [ -r "$DUMP" ] || abbruch "Dump-Datei angeben (lesbar): $DUMP"
if [ "$MODUS" != pruefen ]; then [[ $DB =~ ^[a-z][a-z0-9_]{0,40}$ ]] || abbruch "--db NAME angeben (z. B. vetsoft)"; fi
FEHLER=0; Z=$(date +%Y%m%d-%H%M%S)
pg_erkennen || abbruch "weder Postgres-Container noch psql gefunden"
[ "$(pg_wert postgres "select 1")" = 1 ] || abbruch "keine Verbindung zu Postgres"
HAT_ROLLE=0
[ "$(pg_psql -d postgres -Atc "select 1 from pg_roles where rolname='$APP_ROLLE'")" = 1 ] && HAT_ROLLE=1
[ "$HAT_ROLLE" = 1 ] || warn "Rolle $APP_ROLLE gibt es nicht - Besitzer/Rechte werden nicht gesetzt (Altlayout?)"

einspielen() {  # ZIELDB
    local ziel=$1 n
    pg_psql -d postgres -q -v ON_ERROR_STOP=1 -c "CREATE DATABASE \"$ziel\"" >/dev/null || return 1
    # Bei einem frischen pg_restore liegen gehärtete Dumps in vetsoft,
    # alte Dumps in public. Der Datenbank-Suchpfad muss fuer beide Layouts
    # sofort gesetzt werden; CREATE DATABASE übernimmt keine Einstellung
    # einer vorherigen/gelöschten Datenbank.
    pg_psql -d postgres -q -v ON_ERROR_STOP=1 \
        -c "ALTER DATABASE \"$ziel\" SET search_path = vetsoft, public" >/dev/null || return 1
    # --no-owner: der Besitzer im Dump (vs_app oder postgres) ist hier egal, schema-umbau.psql setzt ihn neu.
    # Hinweise zu schon vorhandenen Standard-Objekten (public) sind harmlos.
    pg_restore_sup --no-owner --no-privileges -d "$ziel" < "$DUMP" 2>"/tmp/vs-restore-$Z.log"
    n=$(pg_wert "$ziel" "select count(*) from pg_tables where schemaname in ('public','vetsoft')")
    if [ "${n:-0}" -le 30 ]; then bad "Wiederhergestellte DB hat nur ${n:-0} Tabellen (Log: /tmp/vs-restore-$Z.log)"; return 1; fi
    if [ "$(pg_wert "$ziel" "select count(*) from pg_tables where tablename='vs_user' and schemaname in ('public','vetsoft')")" -lt 1 ]; then bad "vs_user fehlt"; return 1; fi
    local sch; sch=$(pg_wert "$ziel" "select schemaname from pg_tables where tablename='vs_user' and schemaname in ('vetsoft','public') order by schemaname='vetsoft' desc limit 1")
    ok "Dump eingespielt: $n Tabellen, $(pg_wert "$ziel" "select count(*) from $sch.vs_user") Benutzer (Schema $sch)"
}
rechte_setzen() {  # DB
    [ "$HAT_ROLLE" = 1 ] || return 0
    if { echo "\\set app_role '$APP_ROLLE'"; cat "$SCHEMA_DIR/schema-umbau.psql"; } | pg_psql -d "$1" -q -v ON_ERROR_STOP=1 >/dev/null; then
        ok "Schema vetsoft + Rechte für $APP_ROLLE gesetzt"
    else bad "Schema-/Rechte-Umbau fehlgeschlagen"; fi
}

if [ "$MODUS" = pruefen ]; then
    T="vs_restoretest_$(date +%s)"
    echo "== Probe-Restore von $(basename "$DUMP") nach $T"
    if einspielen "$T"; then rechte_setzen "$T"; fi
    pg_psql -d postgres -q -c "DROP DATABASE IF EXISTS \"$T\"" >/dev/null && info "Wegwerf-Datenbank $T entfernt"
    if [ "$FEHLER" = 0 ]; then echo "Dump ist zurückspielbar."; exit 0; fi
    echo "$FEHLT Probe-Restore fehlgeschlagen"; exit 1
fi

echo "== Restore von $(basename "$DUMP") nach $DB"
if pg_db_gibt_es "$DB"; then ok "aktuelle Datenbank $DB vorhanden -> wird zu ${DB}_vor_restore_$Z"; else warn "$DB gibt es nicht - es wird einfach angelegt"; fi
if [ "$TROCKEN" = 1 ]; then echo "(--trocken: nichts geändert)"; exit 0; fi
PHP_GESTOPPT=0
if [ "$STOP" = 1 ] && [ "$PG_MODUS" = docker ]; then dc stop php-fpm-praxis >/dev/null 2>&1 && PHP_GESTOPPT=1; fi
neu="${DB}_restore_$Z"
if einspielen "$neu"; then
    rechte_setzen "$neu"
    if [ "$FEHLER" = 0 ] && pg_db_gibt_es "$DB"; then
        pg_psql -d postgres -q -c "ALTER DATABASE \"$DB\" ALLOW_CONNECTIONS false" >/dev/null
        pg_psql -d postgres -q -c "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname='$DB'" >/dev/null; sleep 1
        if ! pg_psql -d postgres -q -v ON_ERROR_STOP=1 -c "ALTER DATABASE \"$DB\" RENAME TO \"${DB}_vor_restore_$Z\"" >/dev/null 2>&1; then
            bad "$DB lässt sich nicht umbenennen (noch Verbindungen? PHP-Container anhalten, --stop nutzen)"
            pg_psql -d postgres -q -c "ALTER DATABASE \"$DB\" ALLOW_CONNECTIONS true" >/dev/null
        fi
    fi
    if [ "$FEHLER" = 0 ]; then
        if pg_psql -d postgres -q -v ON_ERROR_STOP=1 -c "ALTER DATABASE \"$neu\" RENAME TO \"$DB\"" >/dev/null; then
            ok "$DB ist jetzt die wiederhergestellte Datenbank"
            pg_db_gibt_es "${DB}_vor_restore_$Z" && { pg_psql -d postgres -q -c "ALTER DATABASE \"${DB}_vor_restore_$Z\" ALLOW_CONNECTIONS true" >/dev/null; info "bisherige Datenbank: ${DB}_vor_restore_$Z"; }
        else bad "Umbenennen der wiederhergestellten DB fehlgeschlagen"; fi
    fi
fi
if [ "$PHP_GESTOPPT" = 1 ] && dc start php-fpm-praxis >/dev/null 2>&1; then info "PHP-Container wieder gestartet"; fi
if [ "$FEHLER" != 0 ]; then echo "$FEHLT Restore nicht abgeschlossen. Wiederhergestellte Kopie (falls angelegt): $neu - die bisherige Datenbank blieb unverändert."; exit 1; fi
echo "Fertig."
