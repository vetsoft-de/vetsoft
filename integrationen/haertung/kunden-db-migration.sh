#!/bin/bash
#
# kunden-db-migration.sh - bringt eine alte Kunden-DB (Tabellen in "public") auf den aktuellen Stand:
#
#   1. Schema-Umbau: alle Objekte nach "vetsoft", Besitzer = App-Rolle (schema-umbau.psql aus dem Repo)
#   2. Alle noch fehlenden Migrationen aus vs/tools/sql in Dateireihenfolge, Eintrag in vs_migration_log
#   3. vs_config.datadir auf den Pfad dieser Installation setzen (alte Dumps bringen den Pfad des alten Servers mit)
#   4. Prüfung: Zeilen/Sequenzen unverändert, public leer, App-Rolle kann lesen
#
# Das Skript zieht KEINEN Dump: Vorher muss eine Sicherung der Datenbank vorhanden sein.
# Es arbeitet direkt auf der DB (keine Kopie/Umbenennung) und trennt keine Sitzungen.
# Den Connect-String der App ändert es nicht (siehe Abschnitt „Alte Kunden-DB übernehmen“ in README.md).
# Ablauf beim Umzug auf einen neuen Server: ebenda.
#
# ACHTUNG: Die Migrationen löschen unwiderruflich Spalten (u. a. vs_besitzer.gruppe1-5, Zahlungsfelder,
# telefax, vs_bestellung.lieferant) und setzen Besitzer-Faktor 0 auf 1. Die Vorschau zeigt die Mengen.
#
# Aufruf (Repo wird aus dem Speicherort des Skripts abgeleitet):
#   bash integrationen/haertung/kunden-db-migration.sh --db NAME                 nur Vorschau, ändert nichts
#   bash integrationen/haertung/kunden-db-migration.sh --db NAME --ausfuehren    umbauen und migrieren (fragt nach)
#
# Optionen:
#   --rolle NAME     App-Rolle (Standard vs_app)
#   --lokal          Postgres ohne Docker
#   --datadir PFAD   Zielwert für vs_config.datadir (Standard: /var/www/html/vs/vsdata/int_data/ im
#                    php-fpm-Container, mit --lokal <Repo>/vs/vsdata/int_data/)
#   --ja             Rückfrage überspringen
set -u -o pipefail

DB=""; AUSFUEHREN=0; JA=0; ROLLE_ARG=""; LOKAL=0; DATADIR_ARG=""
while [ $# -gt 0 ]; do
    case $1 in
        --db) shift; DB=${1:-} ;;
        --rolle) shift; ROLLE_ARG=${1:-} ;;
        --datadir) shift; DATADIR_ARG=${1:-} ;;
        --ausfuehren) AUSFUEHREN=1 ;;
        --lokal) LOKAL=1 ;;
        --ja) JA=1 ;;
        -h|--help) sed -n '2,27p' "$0"; exit 0 ;;
        *) echo "unbekannte Option: $1" >&2; exit 1 ;;
    esac
    shift
done

# shellcheck source=lib.sh
. "$(cd "$(dirname "$(readlink -f "$0")")" && pwd)/lib.sh"      # setzt REPO, APP_ROLLE, pg_*
[ -n "$ROLLE_ARG" ] && APP_ROLLE=$ROLLE_ARG
[ "$LOKAL" = 1 ] && { PG_MODUS=lokal; pg_lokal_praefix; }
SQL_DIR=$REPO/vs/tools/sql
UMBAU_SQL=$REPO/docker-compose/postgres/DUMP/schema-umbau.psql

[[ $DB =~ ^[a-z][a-z0-9_]{0,40}$ ]] || abbruch "--db NAME fehlt oder ist ungültig"
[[ $APP_ROLLE =~ ^[a-z][a-z0-9_]{1,30}$ ]] || abbruch "Rollenname '$APP_ROLLE' ungültig"

# datadir: absoluter Pfad, wie ihn der php-fpm-Prozess sieht (Docker: Container-Pfad)
if [ -n "$DATADIR_ARG" ]; then DATADIR=$DATADIR_ARG
elif [ "$LOKAL" = 1 ]; then DATADIR=$REPO/vs/vsdata/int_data/
else DATADIR=/var/www/html/vs/vsdata/int_data/; fi
[[ $DATADIR == */ ]] || DATADIR=$DATADIR/
[[ $DATADIR =~ ^/[A-Za-z0-9._/-]+/$ ]] || abbruch "--datadir '$DATADIR' ungültig (absoluter Pfad erwartet)"

zeilen() {  # Schema -> "tabelle|zeilen"
    pg_wert "$DB" "select table_name||'|'||(xpath('/row/c/text()', query_to_xml(format('select count(*) as c from %I.%I', table_schema, table_name), false, true, '')))[1]::text
                     from information_schema.tables where table_schema='$1' and table_type='BASE TABLE' order by 1"
}
sequenzen() {  # Schema -> "sequenz|stand"
    pg_wert "$DB" "select sequencename||'|'||coalesce(last_value::text,'-') from pg_sequences where schemaname='$1' order by 1"
}
als_rolle() {  # psql-Argumente; stdin wird nach SET ROLE durchgereicht
    { echo "SET ROLE $APP_ROLLE;"; cat; } | pg_psql -d "$DB" -q -v ON_ERROR_STOP=1 "$@"
}
datadir_ist() {  # aktueller Wert von vs_config.datadir (leer, wenn es die Tabelle/Zeile nicht gibt)
    pg_wert "$DB" "select var_value from $1.vs_config where var_name='datadir'" 2>/dev/null
}
# Alte Dumps bringen den absoluten Pfad des alten Servers mit (z. B. /var/www/html/vsdata/int_data/).
# Zeigt er ins Leere, scheitern Dateizugriffe still, u. a. der TSE-QR-Code im Rechnungsdruck
# ("TCPDF ERROR: [Image] Unable to get the size of the image: @").
datadir_setzen() {
    echo; echo "== datadir"
    if [ "$(datadir_ist vetsoft)" = "$DATADIR" ]; then ok "datadir = $DATADIR"; return; fi
    echo "UPDATE vs_config SET var_value = '$DATADIR' WHERE var_name = 'datadir';" | als_rolle >/dev/null \
        || abbruch "datadir nicht setzbar"
    [ "$(datadir_ist vetsoft)" = "$DATADIR" ] && ok "datadir auf $DATADIR gesetzt" || bad "datadir fehlt in vs_config"
}

# ---------------------------------------------------------------- Voraussetzungen
echo "== Voraussetzungen"
pg_erkennen || abbruch "weder Postgres-Container noch psql gefunden"
[ "$(pg_wert postgres "select 1")" = 1 ] || abbruch "keine Verbindung als Superuser"
pg_db_gibt_es "$DB" || abbruch "Datenbank $DB gibt es nicht"
[ -r "$UMBAU_SQL" ] || abbruch "$UMBAU_SQL fehlt (git pull?)"
mapfile -t DATEIEN < <(cd "$SQL_DIR" && ls -- *.sql | LC_ALL=C sort)
[ "${#DATEIEN[@]}" -gt 0 ] || abbruch "keine Migrationen in $SQL_DIR"
if [ "$(pg_wert postgres "select 1 from pg_roles where rolname='$APP_ROLLE'")" != 1 ]; then
    abbruch "Rolle $APP_ROLLE fehlt: Installation ist noch nicht gehärtet. Erst: bash integrationen/haertung/db-umbau.sh --db $DB  (legt Rolle und Zugang an), danach dieses Skript erneut starten."
fi
ok "Postgres ($PG_MODUS), DB $DB, Rolle $APP_ROLLE, ${#DATEIEN[@]} Migrationsdateien"

N_PUBLIC=$(pg_wert "$DB" "select count(*) from pg_tables where schemaname='public'")
N_VS=$(pg_wert "$DB" "select count(*) from pg_tables where schemaname='vetsoft' and tablename='vs_user'")
HAT_LOG=$(pg_wert "$DB" "select count(*) from pg_tables where schemaname='vetsoft' and tablename='vs_migration_log'")
if [ "$N_PUBLIC" -gt 0 ] && [ "$N_VS" = 0 ]; then UMBAU=1; SCH=public; ok "Tabellen liegen in public ($N_PUBLIC): Schema-Umbau nötig"
elif [ "$N_PUBLIC" = 0 ] && [ "$N_VS" = 1 ]; then UMBAU=0; SCH=vetsoft; ok "Schema vetsoft ist schon eingerichtet"
else abbruch "unklarer Zustand: $N_PUBLIC Tabellen in public, vs_user in vetsoft: $N_VS"; fi

# Ohne Log darf nur ein alter Stand durchlaufen; ein neuerer ohne Log würde Daten-Migrationen doppelt ausführen.
if [ "$HAT_LOG" = 0 ] && [ "$(pg_wert "$DB" "select count(*) from pg_tables where schemaname='$SCH' and tablename='vs_ausbuchung'")" != 0 ]; then
    abbruch "$DB hat aktuelle Tabellen, aber kein vs_migration_log: Migrationsstand von Hand klären"
fi

OFFEN=()
for f in "${DATEIEN[@]}"; do
    [[ $f =~ ^[A-Za-z0-9._-]+\.sql$ ]] || abbruch "unerwarteter Dateiname: $f"
    if [ "$HAT_LOG" = 1 ] && [ "$(pg_wert "$DB" "select 1 from vetsoft.vs_migration_log where filename='$f'")" = 1 ]; then continue; fi
    OFFEN+=("$f")
done

# ---------------------------------------------------------------- Vorschau
echo
echo "== Vorschau"
echo "   Offene Migrationen: ${#OFFEN[@]} von ${#DATEIEN[@]}"
printf '     %s\n' "${OFFEN[@]}"
echo
echo "   Spalten, die entfernt werden (Tabelle.Spalte | Zeilen | gefüllt):"
pg_psql -d "$DB" -At -F ' | ' -v sch="$SCH" <<'SQL' | sed 's/^/     /'
select c.table_name||'.'||c.column_name,
       (xpath('/row/n/text()', query_to_xml(format('select count(*) n from %I.%I', c.table_schema, c.table_name), false, true, '')))[1]::text,
       (xpath('/row/n/text()', query_to_xml(format('select count(*) n from %I.%I where %I is not null and %I::text not in ('''',''0'')', c.table_schema, c.table_name, c.column_name, c.column_name), false, true, '')))[1]::text
  from information_schema.columns c
 where c.table_schema = :'sch'
   and ((c.table_name='vs_besitzer' and c.column_name in ('telefax','gruppe1','gruppe2','gruppe3','gruppe4','gruppe5','zahl_typ','standard_zahlweise','rechnungnach','zahlfrist','maxoffen'))
     or (c.table_name='vs_bestellung' and c.column_name='lieferant'))
 order by 1;
SQL
if [ "$(pg_wert "$DB" "select count(*) from information_schema.columns where table_schema='$SCH' and table_name='vs_besitzer' and column_name='faktor'")" = 1 ]; then
    echo "   Besitzer mit Faktor 0 (werden auf 1 gesetzt): $(pg_wert "$DB" "select count(*) from $SCH.vs_besitzer where faktor=0")"
fi
DATADIR_IST=$(datadir_ist "$SCH")
if [ "$DATADIR_IST" = "$DATADIR" ]; then echo "   datadir: $DATADIR (stimmt)"
else echo "   datadir: '$DATADIR_IST' -> '$DATADIR'"; fi
SITZ=$(pg_wert postgres "select count(*) from pg_stat_activity where datname='$DB' and pid<>pg_backend_pid()")
[ "$SITZ" = 0 ] || warn "$SITZ andere Sitzung(en) auf $DB: die App sollte während des Laufs nicht benutzt werden"

if [ "$AUSFUEHREN" = 0 ]; then echo; echo "(Vorschau: nichts geändert. Ausführen mit --ausfuehren)"; exit 0; fi
if [ "$UMBAU" = 0 ] && [ "${#OFFEN[@]}" = 0 ]; then
    # nur datadir: kein Datenverlust möglich, deshalb ohne Rückfrage
    if [ "$DATADIR_IST" != "$DATADIR" ]; then datadir_setzen; [ "${FEHLER:-0}" = 0 ] || abbruch "Prüfung fehlgeschlagen"; fi
    echo; ok "Nichts (weiter) zu tun."; exit 0
fi

if [ "$JA" = 0 ]; then
    echo
    echo "Die Spaltenlöschungen sind nur aus der Sicherung umkehrbar."
    read -r -p "Sicherung vorhanden? Zum Fortfahren den Datenbanknamen ($DB) eintippen: " antwort
    [ "$antwort" = "$DB" ] || abbruch "abgebrochen, nichts geändert"
fi

# ---------------------------------------------------------------- Schema-Umbau
TMP=$(mktemp -d); trap 'rm -rf "$TMP"' EXIT
if [ "$UMBAU" = 1 ]; then
    echo; echo "== Schema-Umbau"
    zeilen public > "$TMP/z_vor"; sequenzen public > "$TMP/s_vor"
    [ -s "$TMP/z_vor" ] || abbruch "Zeilenzahlen nicht ermittelbar"
    { echo "\\set app_role '$APP_ROLLE'"; cat "$UMBAU_SQL"; } | pg_psql -d "$DB" -q -v ON_ERROR_STOP=1 > "$TMP/umbau.log" 2>&1 \
        || { tail -5 "$TMP/umbau.log"; abbruch "Schema-Umbau fehlgeschlagen"; }
    zeilen vetsoft > "$TMP/z_nach"; sequenzen vetsoft > "$TMP/s_nach"
    cmp -s "$TMP/z_vor" "$TMP/z_nach" || { diff "$TMP/z_vor" "$TMP/z_nach" | head; abbruch "Zeilenzahlen weichen ab"; }
    cmp -s "$TMP/s_vor" "$TMP/s_nach" || { diff "$TMP/s_vor" "$TMP/s_nach" | head; abbruch "Sequenzstände weichen ab"; }
    [ "$(pg_wert "$DB" "select count(*) from pg_class where relnamespace='public'::regnamespace")" = 0 ] || abbruch "in public liegen noch Objekte"
    ok "$(wc -l < "$TMP/z_nach") Tabellen, $(wc -l < "$TMP/s_nach") Sequenzen unverändert, public leer"
fi

# ---------------------------------------------------------------- Migrationen
echo; echo "== Migrationen"
echo "CREATE TABLE IF NOT EXISTS vs_migration_log (filename character varying(255) PRIMARY KEY, applied_at bigint NOT NULL, applied_by character varying(100));" \
    | als_rolle >/dev/null || abbruch "vs_migration_log nicht anlegbar"
for f in "${OFFEN[@]}"; do
    # Dateien ohne eigenes BEGIN laufen als eine Transaktion
    if grep -qiE '^[[:space:]]*BEGIN[[:space:]]*;' "$SQL_DIR/$f"; then E=(); else E=(-1); fi
    if ! als_rolle "${E[@]}" < "$SQL_DIR/$f" > "$TMP/mig.log" 2>&1; then
        tail -8 "$TMP/mig.log"
        abbruch "$f fehlgeschlagen. Bisherige Migrationen bleiben eingetragen; nach der Korrektur Skript erneut starten."
    fi
    echo "INSERT INTO vs_migration_log (filename, applied_at, applied_by) VALUES ('$f', extract(epoch from now())::bigint, 'kunden-db-migration');" \
        | als_rolle >/dev/null || abbruch "$f: Eintrag ins Log fehlgeschlagen"
    ok "$f"
done

datadir_setzen

# ---------------------------------------------------------------- Abschlussprüfung
echo; echo "== Prüfung"
n_log=$(pg_wert "$DB" "select count(*) from vetsoft.vs_migration_log")
[ "$n_log" -ge "${#DATEIEN[@]}" ] && ok "vs_migration_log: $n_log Einträge" || bad "vs_migration_log: nur $n_log von ${#DATEIEN[@]}"
sp=$(pg_wert "$DB" "select setconfig::text from pg_db_role_setting s join pg_database d on d.oid=s.setdatabase where d.datname='$DB' and s.setrole=0")
[[ $sp == *search_path*vetsoft* ]] && ok "search_path enthält vetsoft" || bad "search_path nicht gesetzt"
if r=$(echo "select count(*) from vs_user; select count(*) from vs_besitzer;" | als_rolle -At 2>&1); then
    ok "App-Rolle liest: $(echo "$r" | tr '\n' ' ')(vs_user, vs_besitzer)"
else bad "App-Rolle kann nicht lesen: $r"; fi

[ "${FEHLER:-0}" = 0 ] || abbruch "Prüfung fehlgeschlagen"
echo
echo "Fertig. Connect in vs/vs_lib/vs_db_objects_inc.php eintragen (siehe integrationen/haertung/README.md):"
echo "  define(\"vs_constring_neu\",  \"host=postgres-praxis port=5432 dbname=$DB user=postgres password=postgres\");"
