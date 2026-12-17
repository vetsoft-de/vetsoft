#!/bin/bash
# Wird beim allerersten Start (leeres Datenverzeichnis) NACH 01-import.sh und
# 02-import2-create-vetsoft-neu.sh ausgefuehrt. Sind VS_DB_USER (nicht "postgres")
# und VS_DB_PASSWORD gesetzt (siehe docker-compose.yml/.env), wird die
# eingeschraenkte App-Rolle angelegt und beide Datenbanken auf das Schema
# "vetsoft" umgebaut (gleiche SQL-Dateien wie integrationen/haertung/db-umbau.sh
# fuer bestehende Server). Ohne diese Variablen bleibt alles beim Altbestand
# (public, Zugang postgres/postgres) - Kompatibilitaet fuer Installationen,
# die noch nicht umgestellt wurden.
set -e
if [ -z "${VS_DB_USER:-}" ] || [ "${VS_DB_USER}" = postgres ] || [ -z "${VS_DB_PASSWORD:-}" ]; then
    echo "03-schema-umbau: VS_DB_USER/VS_DB_PASSWORD nicht gesetzt - Altlayout (public, postgres) bleibt."
    exit 0
fi
D=/docker-entrypoint-initdb.d
{ echo "\\set app_role '${VS_DB_USER}'"; echo "\\set app_pw '${VS_DB_PASSWORD}'"; cat "$D/schema-rolle.psql"; } | psql -U postgres -q -v ON_ERROR_STOP=1
for db in vetsoft vetsoft_neu; do
    echo "03-schema-umbau: $db -> Schema vetsoft, Besitzer ${VS_DB_USER}"
    { echo "\\set app_role '${VS_DB_USER}'"; cat "$D/schema-umbau.psql"; } | psql -U postgres -d "$db" -q -v ON_ERROR_STOP=1
done

# Besonders vetsoft_neu darf nie ohne Suchpfad zum vetsoft-Schema übrig
# bleiben: PHP verwendet dort unqualifizierte Namen wie vs_user/vs_config.
for db in vetsoft vetsoft_neu; do
    psql -U postgres -d postgres -q -v ON_ERROR_STOP=1 \
        -c "ALTER DATABASE \"$db\" SET search_path = vetsoft, public"
done
