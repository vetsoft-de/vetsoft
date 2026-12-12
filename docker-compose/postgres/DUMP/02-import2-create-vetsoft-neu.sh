#!/bin/bash
# Wird von Postgres beim allerersten Hochfahren eines leeren Daten-
# Verzeichnisses automatisch ausgefuehrt (docker-entrypoint-initdb.d,
# alphabetisch NACH 01-import.sh, das die Datenbank "vetsoft" anlegt).
# Numerisches Praefix bewusst statt alphabetischer Reihenfolge durch
# den Dateinamen selbst: bei LC_COLLATE=de_DE.utf8 (siehe Dockerfile)
# sortiert "import2-..." VOR "import.sh", weil Satzzeichen in dieser
# Locale schwaecher gewichtet werden als Ziffern - ohne Praefix wuerde
# dieses Skript vor der Datenbankanlage laufen und fehlschlagen, was
# wiederum den kompletten init-Lauf abbricht (01-import.sh liefe dann
# gar nicht mehr).
#
# Legt "vetsoft_neu" an: leeres Schema (Kopie von vetsoft), aber mit
# den Stammdaten (Leistungen, Medikamente, Impfstoffe, Standard-
# behandlungen, Tierrassen, Lieferanten, ...) aus vetsoft befuellt -
# nur die praxisspezifischen/transaktionalen Tabellen (Besitzer,
# Patienten, Behandlungen, Rechnungen, Benutzer, Kasse, Bestellungen,
# TSE-Transaktionen, ...) bleiben leer. vs_config bekommt die
# hinterlegten Default- statt der aktuellen Praxis-Werte.
#
# Kann bei Bedarf auch manuell erneut ausgefuehrt werden, um
# vetsoft_neu auf einen sauberen Zustand zurueckzusetzen (legt die DB
# dabei komplett neu an).

set -e

echo "Datenbank vetsoft_neu wird (neu) angelegt..."
psql -U postgres -c "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname='vetsoft_neu' AND pid <> pg_backend_pid();" -q >/dev/null 2>&1 || true
dropdb -U postgres --if-exists vetsoft_neu
createdb -U postgres vetsoft_neu
# Suchpfad wie im umgebauten Layout (siehe integrationen/haertung/): findet die
# Tabellen sowohl im Altlayout (public) als auch im Schema "vetsoft".
psql -U postgres -q -c "ALTER DATABASE vetsoft_neu SET search_path = vetsoft, public"

echo "Schema von vetsoft nach vetsoft_neu kopieren..."
pg_dump -U postgres -d vetsoft --schema-only | psql -U postgres -d vetsoft_neu -q

# Tabellen mit Stammdaten (Referenzdaten, praxisunabhaengig) -
# werden MIT Inhalt kopiert. Alle uebrigen Tabellen bleiben leer
# (praxisspezifisch/transaktional: Besitzer, Patienten, Behandlungen,
# Rechnungen, Benutzer, Kasse, Bestellungen, Lagerbewegungen,
# TSE-Transaktionen, Wartezimmer, ...).
COPY_TABLES="vs_anrede vs_bes_event_typ vs_briefanrede vs_db_version vs_etikette vs_fremdleistung vs_futter vs_futter_gruppe vs_gruppe1 vs_gruppe2 vs_gruppe3 vs_gruppe4 vs_gruppe5 vs_impfung vs_labor vs_labor_einheit vs_laborwert vs_leistung vs_lieferant vs_med_gruppe vs_med_typ vs_medikament vs_mustertext vs_rasse vs_serienbrief vs_standard vs_stapos vs_status vs_textbaustein vs_tierart vs_titel vs_verbrauchsmaterial vs_verbrauchsmaterial_gruppe vs_waren vs_waren_gruppe vs_wissen vs_wwwlink vs_zahlweise"

TABLE_ARGS=""
for t in $COPY_TABLES; do
    TABLE_ARGS="$TABLE_ARGS --table=$t"
done

echo "Stammdaten von vetsoft nach vetsoft_neu kopieren..."
pg_dump -U postgres -d vetsoft --data-only $TABLE_ARGS | psql -U postgres -d vetsoft_neu -q

# vs_config ist ein Sonderfall: die Zeilen (var_name/description/...)
# werden mitkopiert, aber var_value wird direkt danach auf
# var_default_value zurueckgesetzt - so entstehen keine Undefined-
# Constant-Fehler (jede Konstante bekommt einen Wert), aber es
# gelangen keine echten Praxisdaten aus vetsoft nach vetsoft_neu.
# ist_lernversion wird explizit auf 0 gesetzt (unabhaengig davon, ob
# vetsoft selbst gerade die Demo-Daten oder echte Kundendaten eines
# beispiele.dmp-Imports enthaelt - vetsoft_neu ist nie die Lernversion).
echo "vs_config kopieren und auf Default-Werte zuruecksetzen..."
pg_dump -U postgres -d vetsoft --data-only --table=vs_config | psql -U postgres -d vetsoft_neu -q
# vs_config_config_id_seq wird von pg_dump --table=vs_config NICHT
# mitgesynct (siehe Kommentar unten zur fehlenden OWNED BY-Verknuepfung)
# - ohne diesen Schritt greift der folgende INSERT per DEFAULT
# nextval() auf einen laengst vergebenen id-Wert zurueck und schlaegt
# mit "doppelter Schluesselwert verletzt vs_config_pkey" fehl, sobald
# vs_config mehr Zeilen enthaelt als die Sequenz beim Schema-Kopieren
# an Stand mitbekommen hat (bei echten Praxis-DBs mit vielen
# Config-Zeilen praktisch immer der Fall, bei der kleinen lokalen
# Demo-DB dagegen nie aufgefallen).
psql -U postgres -d vetsoft_neu -q -c "SELECT setval('vs_config_config_id_seq', COALESCE((SELECT MAX(id) FROM vs_config), 1), true);"
psql -U postgres -d vetsoft_neu -c "UPDATE vs_config SET var_value = var_default_value;" -q
psql -U postgres -d vetsoft_neu -c "UPDATE vs_config SET var_value = '0' WHERE var_name = 'ist_lernversion';" -q
psql -U postgres -d vetsoft_neu -c "
INSERT INTO vs_config (var_name, var_value, var_default_value, description, var_type, protected, menu_class, var_title)
SELECT 'ist_lernversion', '0', '0', 'Interner Marker: 1 = diese Datenbank enthaelt Beispieldaten (Lernversion-Banner wird angezeigt), 0 = echte Praxisdaten.', 2, false, 'System:Sonstiges', 'Ist Lernversion:'
WHERE NOT EXISTS (SELECT 1 FROM vs_config WHERE var_name = 'ist_lernversion');
" -q

# Sequenzen ALLER Tabellen explizit auf den tatsaechlichen Datenstand
# synchronisieren, statt sich auf die (nicht immer zuverlaessige)
# setval-Ausgabe von pg_dump zu verlassen. pg_get_serial_sequence()
# funktioniert hier NICHT zuverlaessig, da einige Sequenzen (z.B.
# vs_config_config_id_seq) formal keine "OWNED BY"-Verknuepfung haben
# (u.a. weil sie sich zwei Tabellen teilen: vs_config und
# vs_config_backup_api_v1) - stattdessen wird die Sequenz direkt aus
# dem DEFAULT-Ausdruck der Spalte ausgelesen (nextval('...'::regclass)),
# das funktioniert unabhaengig von der formalen Ownership.
echo "Sequenzen aller Tabellen mit dem tatsaechlichen Datenstand synchronisieren..."
psql -U postgres -d vetsoft_neu -q -c "
DO \$\$
DECLARE
    r RECORD;
    seqname TEXT;
    maxid BIGINT;
    curval BIGINT;
BEGIN
    FOR r IN
        SELECT c.relname AS table_name, a.attname AS col_name,
               split_part(split_part(pg_get_expr(d.adbin, d.adrelid), '''', 2), '''', 1) AS seqname
        FROM pg_attrdef d
        JOIN pg_class c ON c.oid = d.adrelid
        JOIN pg_attribute a ON a.attrelid = d.adrelid AND a.attnum = d.adnum
        WHERE c.relkind = 'r' AND c.relnamespace IN (SELECT oid FROM pg_namespace WHERE nspname IN ('public','vetsoft'))
          AND pg_get_expr(d.adbin, d.adrelid) LIKE 'nextval(%'
    LOOP
        EXECUTE format('SELECT max(%I) FROM %I', r.col_name, r.table_name) INTO maxid;
        -- einige Sequenzen werden von mehreren Tabellen geteilt
        -- (z.B. vs_config_config_id_seq von vs_config UND
        -- vs_config_backup_api_v1) - deshalb nur ERHOEHEN, nie
        -- verringern, damit eine leere Zweit-Tabelle den korrekten
        -- Stand einer befuellten Tabelle nicht wieder zuruecksetzt.
        EXECUTE format('SELECT last_value FROM %s', r.seqname::regclass) INTO curval;
        IF maxid IS NOT NULL AND maxid > curval THEN
            PERFORM setval(r.seqname::regclass, maxid, true);
        END IF;
    END LOOP;
END \$\$;
"

# Ist vetsoft bereits auf das Schema "vetsoft" umgebaut (integrationen/haertung/),
# gilt das auch fuer die frisch angelegte vetsoft_neu: Rechte/Zugang/Suchpfad
# erneut setzen (idempotent). Besitzerrolle = Besitzer des Schemas in vetsoft.
APP_ROLE=$(psql -U postgres -d vetsoft -Atc "SELECT nspowner::regrole::text FROM pg_namespace n WHERE nspname='vetsoft' AND EXISTS (SELECT 1 FROM pg_tables WHERE schemaname='vetsoft' AND tablename='vs_user')")
if [ -n "$APP_ROLE" ] && [ "$APP_ROLE" != postgres ]; then
    echo "Schema-Layout von vetsoft uebernehmen (Rolle $APP_ROLE)..."
    { echo "\\set app_role '$APP_ROLE'"; cat /docker-entrypoint-initdb.d/schema-umbau.psql; } | psql -U postgres -d vetsoft_neu -q -v ON_ERROR_STOP=1
fi

echo "vetsoft_neu ist bereit (0 Besitzer/Patienten/Benutzer, Stammdaten vorhanden, Sequenzen synchron)."
