# lib.sh - gemeinsame Hilfen der Härtungs-Umstellung (wird per "source" geladen).
# Alle Pfade/Namen sind per Umgebungsvariable überschreibbar, damit die Skripte gefahrlos
# gegen Attrappen/Scratch-Datenbanken getestet werden können (siehe README.md).
HAERTUNG=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
# shellcheck source=../gemeinsam.sh
. "$HAERTUNG/../gemeinsam.sh"          # setzt REPO und INTEGRATIONEN

OK="[ OK ]"; WARN="[WARN]"; FEHLT="[FEHL]"; INFO="[ .. ]"
ok()   { echo "$OK $*"; }
warn() { echo "$WARN $*"; WARNUNGEN=$(( ${WARNUNGEN:-0} + 1 )); }
bad()  { echo "$FEHLT $*"; FEHLER=$(( ${FEHLER:-0} + 1 )); }
info() { echo "$INFO $*"; }
abbruch() { echo "$FEHLT $*" >&2; exit 1; }

APP_ROLLE=${VS_DB_ROLLE:-vs_app}
DB_NAMEN=${VS_DB_NAMEN:-"vetsoft vetsoft_neu"}
BACKUP_DIR=${VS_BACKUP_DIR:-$HOME/vetsoft-backups}
ENV_DATEI=${VS_ENV_DATEI:-$REPO/.env}
ZUGANG_DATEI=${VS_ZUGANG_DATEI:-$REPO/vs/vs_office_inc/db_zugang.local.php}
SCHEMA_DIR=$REPO/docker-compose/postgres/DUMP
WEB_URL=${VS_WEB_URL:-http://localhost:${WEB_PRAXIS_PORT:-8080}}

# ---------------------------------------------------------------- Postgres-Zugriff
# Betriebsarten: "docker" (Container *-postgres-praxis-1, Standard auf Servern mit docker-compose.yml)
# oder "lokal" (psql als Benutzer postgres, z. B. bei der Installation ohne Docker).
PG_MODUS=${PG_MODUS:-}
PG_CONTAINER=${VS_PG_CONTAINER:-}

pg_erkennen() {
    [ -n "$PG_MODUS" ] && return 0
    if [ -z "$PG_CONTAINER" ] && command -v docker >/dev/null 2>&1; then
        PG_CONTAINER=$(docker ps --format '{{.Names}}' 2>/dev/null | grep -E 'postgres-praxis-[0-9]+$' | head -n 1)
    fi
    if [ -n "$PG_CONTAINER" ]; then PG_MODUS=docker
    elif command -v psql >/dev/null 2>&1; then PG_MODUS=lokal; pg_lokal_praefix
    else return 1; fi
}

# Im lokalen Modus: erst "sudo -u postgres" (Peer-Anmeldung), sonst "psql -U postgres" (PGPASSWORD nötig).
pg_lokal_praefix() {
    if [ "$(id -un)" = postgres ]; then PG_PRAEFIX=()
    elif sudo -n -u postgres true 2>/dev/null; then PG_PRAEFIX=(sudo -n -u postgres)
    else PG_PRAEFIX=(); PG_USER_ARG=(-U postgres); fi
}
PG_PRAEFIX=(); PG_USER_ARG=()
# psql als Superuser. Alle Argumente gehen an psql, stdin wird durchgereicht.
pg_psql() {
    if [ "$PG_MODUS" = docker ]; then docker exec -i "$PG_CONTAINER" psql -U postgres -X "$@"
    else "${PG_PRAEFIX[@]}" psql "${PG_USER_ARG[@]}" -X "$@"; fi
}
pg_dump_sup() {
    if [ "$PG_MODUS" = docker ]; then docker exec -i "$PG_CONTAINER" pg_dump -U postgres "$@"
    else "${PG_PRAEFIX[@]}" pg_dump "${PG_USER_ARG[@]}" "$@"; fi
}
pg_restore_sup() {
    if [ "$PG_MODUS" = docker ]; then docker exec -i "$PG_CONTAINER" pg_restore -U postgres "$@"
    else "${PG_PRAEFIX[@]}" pg_restore "${PG_USER_ARG[@]}" "$@"; fi
}
# Einzelner Wert aus einer Abfrage (ohne Kopf, ohne Ausrichtung)
pg_wert() {  # DB SQL
    pg_psql -d "$1" -v ON_ERROR_STOP=1 -Atc "$2" 2>/dev/null
}
pg_db_gibt_es() { [ "$(pg_wert postgres "select 1 from pg_database where datname='$1'")" = 1 ]; }

# Compose im Repo (nur Docker-Betrieb)
dc() { docker compose --project-directory "$REPO" "$@"; }

# ---------------------------------------------------------------- .env / Zugangsdatei
env_get() {  # SCHLÜSSEL -> Wert aus Umgebung, sonst .env
    local k=$1 v=${!1:-}
    if [ -z "$v" ] && [ -r "$ENV_DATEI" ]; then
        v=$(sed -n "s/^[[:space:]]*$k[[:space:]]*=[[:space:]]*//p" "$ENV_DATEI" | tail -n 1 | sed 's/^"\(.*\)"$/\1/; s/^'"'"'\(.*\)'"'"'$/\1/')
    fi
    printf '%s' "$v"
}
env_set() {  # SCHLÜSSEL WERT - legt .env an (Rechte 600), ersetzt/ergänzt genau diese Zeile
    local k=$1 v=$2 tmp
    [ -e "$ENV_DATEI" ] || { : > "$ENV_DATEI"; chmod 600 "$ENV_DATEI"; }
    tmp=$(mktemp)
    grep -v -E "^[[:space:]]*$k[[:space:]]*=" "$ENV_DATEI" > "$tmp" || true
    printf '%s=%s\n' "$k" "$v" >> "$tmp"
    cat "$tmp" > "$ENV_DATEI"      # Inhalt ersetzen, Inode/Rechte der Datei bleiben
    rm -f "$tmp"
}
env_entfernen() {  # SCHLÜSSEL
    [ -e "$ENV_DATEI" ] || return 0
    local tmp; tmp=$(mktemp)
    grep -v -E "^[[:space:]]*$1[[:space:]]*=" "$ENV_DATEI" > "$tmp" || true
    cat "$tmp" > "$ENV_DATEI"; rm -f "$tmp"
}
zufalls_passwort() { openssl rand -hex 16 2>/dev/null || head -c 16 /dev/urandom | od -An -tx1 | tr -d ' \n'; }

# HTTP-Statuscode einer URL (0 = nicht erreichbar)
http_code() { curl -s -o /dev/null -m 10 -w '%{http_code}' "$@" 2>/dev/null || echo 0; }
