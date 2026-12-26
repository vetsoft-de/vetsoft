#!/bin/bash
# setup-linux-native.sh
#
# Leichtgewichtiges Linux-Setup OHNE Docker: installiert fehlende
# Pakete ueber apt (PHP-FPM, nginx, PostgreSQL, Composer, Node.js),
# legt eine lokale Datenbank mit den Beispieldaten an und startet die
# Anwendung auf einem selbst verwalteten nginx+php-fpm-Paar (keine
# System-Dienste, kein Docker) - dieselbe Server-Architektur wie die
# Docker-Installation, deshalb OHNE deren Single-Request-Einschraenkung
# (siehe fruehere Fassung/LINUX-NATIVE.md-Historie: der eingebaute PHP-
# Webserver "php -S" bearbeitete Anfragen nacheinander statt parallel).
#
# Verwendung:
#   ./setup-linux-native.sh              # einrichten und starten
#   ./setup-linux-native.sh --stop       # laufende Dienste (nginx+php-fpm) beenden
#   ./setup-linux-native.sh --reset      # Datenbank auf Beispieldaten zuruecksetzen
#   ./setup-linux-native.sh --port 8090  # anderer Web-Port
#   ./setup-linux-native.sh --uninstall  # alles entfernen, was dieses Skript hinzugefuegt hat
#
# PostgreSQL laeuft als normaler System-Dienst (wie von apt
# eingerichtet). nginx und php-fpm laufen mit eigener Config unter
# linux-runtime/ (keine System-weite nginx-/php-fpm-Konfiguration wird
# angefasst), aber - wie PostgreSQL auch - als echte, aktivierte
# systemd-Units (vetsoft-php-fpm.service/vetsoft-nginx.service unter
# /etc/systemd/system/): ueberleben damit einen Reboot und einen
# Prozess-Absturz (Restart=on-failure), genau wie im Praxisbetrieb
# noetig. Nur fuer EINE Installation auf einem Rechner gedacht (fester
# Service-Name, feste Datenbank "vetsoft") - ein zweiter Checkout auf
# demselben Rechner wuerde denselben Dienst ueberschreiben.
#
# --uninstall macht praezise nur das rueckgaengig, was das Skript
# selbst hinzugefuegt hat (nachvollziehbar in linux-runtime/install-
# state.sh) - bereits vorher vorhandene apt-Pakete, eine bereits
# vorhandene vs_db_objects_inc.php (z.B. vom Docker-Setup) etc. bleiben
# unangetastet bzw. werden auf ihren urspruenglichen Inhalt zurueckgesetzt.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "${SCRIPT_DIR}"

PORT=8080
DO_STOP=0
DO_RESET=0
DO_UNINSTALL=0

while [ $# -gt 0 ]; do
    case "$1" in
        --stop) DO_STOP=1; shift ;;
        --reset) DO_RESET=1; shift ;;
        --uninstall) DO_UNINSTALL=1; shift ;;
        --port) PORT="$2"; shift 2 ;;
        *) echo "Unbekannte Option: $1" >&2; exit 1 ;;
    esac
done

VS_DIR="${SCRIPT_DIR}/vs"
RUNTIME_DIR="${SCRIPT_DIR}/linux-runtime"
LOG_DIR="${RUNTIME_DIR}/logs"
PHP_FPM_PID_FILE="${RUNTIME_DIR}/php-fpm.pid"
NGINX_PID_FILE="${RUNTIME_DIR}/nginx.pid"
PHP_FPM_SOCK="${RUNTIME_DIR}/php-fpm.sock"
PHP_FPM_CONF="${RUNTIME_DIR}/php-fpm.conf"
NGINX_CONF="${RUNTIME_DIR}/nginx.conf"
STATE_FILE="${RUNTIME_DIR}/install-state.sh"
CONFIG_INC="${VS_DIR}/vs_office_inc/config.inc.php"
DB_INC="${VS_DIR}/vs_lib/vs_db_objects_inc.php"
DB_INC_BACKUP="${RUNTIME_DIR}/vs_db_objects_inc.php.orig"
DB_NAME="vetsoft"
DB_USER="vetsoft"
DB_PASSWORD="vetsoft"
DB_HOST="127.0.0.1"
DB_PORT="5432"

# systemd-Units fuer nginx/php-fpm (siehe Kopfkommentar) - fester Name,
# nur fuer eine Installation pro Rechner gedacht.
UNIT_DIR="/etc/systemd/system"
SERVICE_PHP_FPM="vetsoft-php-fpm.service"
SERVICE_NGINX="vetsoft-nginx.service"
RUN_USER="$(id -un)"
RUN_GROUP="$(id -gn)"

step()  { echo "==> $*"; }
info()  { echo "    $*"; }
ok()    { echo "    $*"; }
warn()  { echo "    WARNUNG: $*" >&2; }

# Das Skript laeuft als normaler Benutzer und schreibt in den Checkout
# (linux-runtime/, vs/vs_office_inc, vs/vs_lib, vendor/, node_modules/).
# Gehoert der Checkout root (z.B. "sudo git clone" nach /opt) oder hat
# ein frueherer Lauf als root dort Dateien hinterlassen, scheiterte das
# sonst erst nach der kompletten apt-Installation mit einem knappen
# "Keine Berechtigung" - deshalb hier frueh pruefen und konkret sagen,
# wie es zu beheben ist.
if [ "$(id -u)" -ne 0 ]; then
    NOT_WRITABLE=""
    for p in "${SCRIPT_DIR}" "${VS_DIR}" "${VS_DIR}/vs_office_inc" "${VS_DIR}/vs_lib" "${CONFIG_INC}" "${DB_INC}"; do
        if [ -e "${p}" ] && [ ! -w "${p}" ]; then
            NOT_WRITABLE="${NOT_WRITABLE}  ${p}"$'\n'
        fi
    done
    if [ -d "${RUNTIME_DIR}" ]; then
        while IFS= read -r p; do
            NOT_WRITABLE="${NOT_WRITABLE}  ${p}"$'\n'
        done < <(find "${RUNTIME_DIR}" ! -writable 2>/dev/null)
    fi
    if [ -n "${NOT_WRITABLE}" ]; then
        echo "Fehler: Benutzer '$(id -un)' darf im Programmverzeichnis nicht schreiben:" >&2
        printf '%s' "${NOT_WRITABLE}" | head -n 10 >&2
        echo "Vermutlich wurde ${SCRIPT_DIR} als root angelegt (z.B. 'sudo git clone')" >&2
        echo "oder ein frueherer Lauf erfolgte als root. Einmalig beheben mit:" >&2
        echo "  sudo chown -R $(id -un):$(id -gn) \"${SCRIPT_DIR}\"" >&2
        echo "und das Skript danach erneut als normaler Benutzer starten." >&2
        exit 1
    fi
fi

mkdir -p "${RUNTIME_DIR}" "${LOG_DIR}"

# ---------------------------------------------------------------------
# Installations-Historie: haelt fest, was dieses Skript selbst neu
# installiert/angelegt hat, damit --uninstall genau (und nur) das
# wieder entfernen kann. Defaults zuerst, dann ggf. mit dem Stand aus
# einem frueheren Lauf ueberschreiben.
# ---------------------------------------------------------------------
PKGS_INSTALLED=""
PG_SERVICE_WAS_ACTIVE=""
PG_ROLE_CREATED="0"
PG_DB_CREATED="0"
CONFIG_INC_CREATED="0"
DB_INC_PREEXISTED=""
VENDOR_CREATED="0"
NODE_MODULES_CREATED="0"

if [ -f "${STATE_FILE}" ]; then
    # shellcheck disable=SC1090
    source "${STATE_FILE}"
fi

save_state() {
    cat > "${STATE_FILE}" <<STATEEOF
PKGS_INSTALLED="${PKGS_INSTALLED}"
PG_SERVICE_WAS_ACTIVE="${PG_SERVICE_WAS_ACTIVE}"
PG_ROLE_CREATED="${PG_ROLE_CREATED}"
PG_DB_CREATED="${PG_DB_CREATED}"
CONFIG_INC_CREATED="${CONFIG_INC_CREATED}"
DB_INC_PREEXISTED="${DB_INC_PREEXISTED}"
VENDOR_CREATED="${VENDOR_CREATED}"
NODE_MODULES_CREATED="${NODE_MODULES_CREATED}"
STATEEOF
}

stop_webserver() {
    # "|| true": beide Aufrufe sollen auch dann nichts abbrechen, wenn die
    # Unit (noch) gar nicht existiert (erster Lauf) oder schon gestoppt ist.
    sudo systemctl stop "${SERVICE_NGINX}" 2>/dev/null || true
    sudo systemctl stop "${SERVICE_PHP_FPM}" 2>/dev/null || true
    rm -f "${PHP_FPM_SOCK}"
}

# ---------------------------------------------------------------------
# --stop: nur nginx/php-fpm beenden, PostgreSQL bleibt als Systemdienst
# unangetastet.
# ---------------------------------------------------------------------
if [ "${DO_STOP}" -eq 1 ]; then
    step "Beende laufende Dienste"
    stop_webserver
    exit 0
fi

if [ "$(id -u)" -eq 0 ]; then
    echo "Fehler: Bitte nicht als root ausfuehren (kein 'sudo ./setup-linux-native.sh')." >&2
    echo "Das Skript fragt gezielt per sudo nach, wo es noetig ist (Paketinstallation)." >&2
    exit 1
fi

if ! command -v apt-get >/dev/null 2>&1; then
    echo "Fehler: apt-get wurde nicht gefunden. Dieses Skript ist fuer Debian/Ubuntu gedacht." >&2
    echo "Auf anderen Distributionen: PHP 8.x (+pgsql,gd,zip,mbstring,curl,intl), PostgreSQL >= 18," >&2
    echo "Composer und Node.js manuell installieren, siehe INSTALL.md fuer die noetigen Schritte." >&2
    exit 1
fi

# Ubuntu bringt sudo immer vorkonfiguriert fuer den Erstbenutzer mit, Debian
# (v.a. Minimal-/Server-Installationen per netinst) nicht zuverlaessig -
# ohne diese Pruefung waere der erste "sudo apt-get ..."-Aufruf weiter
# unten ein kryptisches "sudo: command not found" ohne Hinweis, was zu tun ist.
if ! command -v sudo >/dev/null 2>&1; then
    echo "Fehler: 'sudo' wurde nicht gefunden (auf Debian-Minimalinstallationen nicht" >&2
    echo "immer vorhanden). Einmalig als root nachinstallieren:" >&2
    echo "  apt-get install sudo && usermod -aG sudo \$USER" >&2
    echo "Danach neu einloggen (Gruppenmitgliedschaft wird erst bei neuer Sitzung wirksam)" >&2
    echo "und dieses Skript erneut als normaler Benutzer ausfuehren." >&2
    exit 1
fi

# ---------------------------------------------------------------------
# --uninstall: alles entfernen, was dieses Skript laut install-state.sh
# selbst hinzugefuegt hat. Was vorher schon da war, bleibt unangetastet
# bzw. wird auf den urspruenglichen Inhalt zurueckgesetzt.
# ---------------------------------------------------------------------
if [ "${DO_UNINSTALL}" -eq 1 ]; then
    step "Raeume auf, was setup-linux-native.sh hinzugefuegt hat"
    stop_webserver
    sudo systemctl disable "${SERVICE_NGINX}" "${SERVICE_PHP_FPM}" 2>/dev/null || true
    sudo rm -f "${UNIT_DIR}/${SERVICE_NGINX}" "${UNIT_DIR}/${SERVICE_PHP_FPM}"
    sudo systemctl daemon-reload
    info "systemd-Units entfernt."

    if [ ! -f "${STATE_FILE}" ]; then
        info "keine Installations-Historie gefunden - nichts weiter zu tun."
        rm -rf "${RUNTIME_DIR}"
        exit 0
    fi

    if [ "${PG_DB_CREATED}" = "1" ] || [ "${PG_ROLE_CREATED}" = "1" ]; then
        if systemctl is-active --quiet postgresql 2>/dev/null; then
            if [ "${PG_DB_CREATED}" = "1" ]; then
                sudo -u postgres psql -c "DROP DATABASE IF EXISTS ${DB_NAME};" >/dev/null
                info "Datenbank '${DB_NAME}' entfernt."
            fi
            if [ "${PG_ROLE_CREATED}" = "1" ]; then
                sudo -u postgres psql -c "DROP ROLE IF EXISTS ${DB_USER};" >/dev/null
                info "Rolle '${DB_USER}' entfernt."
            fi
        else
            warn "PostgreSQL-Dienst laeuft nicht - Rolle/Datenbank '${DB_USER}'/'${DB_NAME}' konnten nicht entfernt werden."
        fi
    fi

    if [ "${DB_INC_PREEXISTED}" = "1" ] && [ -f "${DB_INC_BACKUP}" ]; then
        cp "${DB_INC_BACKUP}" "${DB_INC}"
        info "vs_db_objects_inc.php auf urspruenglichen Inhalt zurueckgesetzt."
    elif [ "${DB_INC_PREEXISTED}" = "0" ] && [ -f "${DB_INC}" ]; then
        rm -f "${DB_INC}"
        info "vs_db_objects_inc.php entfernt (gab es vor dem Setup nicht)."
    fi

    if [ "${CONFIG_INC_CREATED}" = "1" ] && [ -f "${CONFIG_INC}" ]; then
        rm -f "${CONFIG_INC}"
        info "config.inc.php entfernt (gab es vor dem Setup nicht)."
    fi

    if [ "${VENDOR_CREATED}" = "1" ]; then
        rm -rf "${VS_DIR}/vendor"
        info "vs/vendor entfernt."
    fi
    if [ "${NODE_MODULES_CREATED}" = "1" ]; then
        rm -rf "${VS_DIR}/node_modules"
        info "vs/node_modules entfernt."
    fi

    if [ "${PG_SERVICE_WAS_ACTIVE}" = "0" ] && systemctl is-active --quiet postgresql 2>/dev/null; then
        sudo systemctl stop postgresql
        info "PostgreSQL-Dienst beendet (war vor dem Setup nicht aktiv)."
    fi

    if [ -n "${PKGS_INSTALLED}" ]; then
        info "entferne per apt installierte Pakete: ${PKGS_INSTALLED}"
        # shellcheck disable=SC2086
        sudo apt-get purge -y ${PKGS_INSTALLED}
        sudo apt-get autoremove --purge -y
        ok "Pakete entfernt."
    fi

    rm -rf "${RUNTIME_DIR}"
    echo ""
    echo "Fertig - der Rechner sollte wieder so aussehen wie vor dem ersten Setup-Lauf."
    echo ""
    exit 0
fi

# ---------------------------------------------------------------------
# Fehlende Pakete ueber apt nachinstallieren. Wo moeglich wird auf
# funktionale Verfuegbarkeit geprueft (command -v / php -m), nicht auf
# das apt-Paket selbst - PHP/Node sind haeufig auch ueber andere Wege
# installiert (nvm, PPA, manuell), dann waere ein dpkg-Check falsch
# negativ und wuerde unnoetig eine zweite Installation anstossen.
# ---------------------------------------------------------------------
step "System-Pakete pruefen"

MISSING_PACKAGES=()

command -v php  >/dev/null 2>&1 || MISSING_PACKAGES+=("php-cli")
command -v node >/dev/null 2>&1 || MISSING_PACKAGES+=("nodejs")
command -v npm  >/dev/null 2>&1 || MISSING_PACKAGES+=("npm")
command -v composer >/dev/null 2>&1 || MISSING_PACKAGES+=("composer")
command -v nginx >/dev/null 2>&1 || MISSING_PACKAGES+=("nginx")
dpkg -s postgresql >/dev/null 2>&1 || MISSING_PACKAGES+=("postgresql")
# php-fpm hat keinen eigenen "command -v"-tauglichen, versionsneutralen
# Namen im PATH (Binary heisst z.B. php-fpm8.5) - Paketpraesenz pruefen.
dpkg -s php-fpm >/dev/null 2>&1 || MISSING_PACKAGES+=("php-fpm")

if command -v php >/dev/null 2>&1; then
    LOADED_EXT="$(php -m)"
    for ext_pair in pgsql:php-pgsql gd:php-gd zip:php-zip mbstring:php-mbstring \
                    curl:php-curl intl:php-intl xml:php-xml; do
        ext_name="${ext_pair%%:*}"
        ext_pkg="${ext_pair##*:}"
        echo "${LOADED_EXT}" | grep -qi "^${ext_name}$" || MISSING_PACKAGES+=("${ext_pkg}")
    done
else
    MISSING_PACKAGES+=(php-pgsql php-gd php-zip php-mbstring php-curl php-intl php-xml)
fi

if [ "${#MISSING_PACKAGES[@]}" -gt 0 ]; then
    info "fehlend: ${MISSING_PACKAGES[*]}"
    info "installiere per sudo apt-get (Passwort-Abfrage folgt ggf.) ..."
    sudo apt-get update -qq
    # Vollstaendige Paketliste vor/nach dem Install vergleichen statt nur
    # die angeforderten Pakete zu tracken: "postgresql" zieht z.B.
    # postgresql-18/-18-jit als Abhaengigkeiten mit, die apt-get autoremove
    # spaeter trotz korrektem "auto"-Flag nicht zuverlaessig als verwaist
    # erkennt (vermutlich Recommends-Gewichtung). Die Differenz erfasst
    # alle tatsaechlich neu hinzugekommenen Pakete, --uninstall purgt dann
    # genau diese Liste direkt, ohne sich auf autoremove zu verlassen.
    # LC_ALL=C erzwingen: comm braucht strikte POSIX-Byte-Sortierung, die
    # locale-abhaengige Sortierung von "sort" (z.B. unter de_DE.UTF-8)
    # weicht davon ab ("comm: input is not in sorted order").
    BEFORE_PKGS="$(dpkg-query -W -f='${Package}\n' 2>/dev/null | LC_ALL=C sort)"
    sudo apt-get install -y "${MISSING_PACKAGES[@]}"
    AFTER_PKGS="$(dpkg-query -W -f='${Package}\n' 2>/dev/null | LC_ALL=C sort)"
    NEWLY_INSTALLED="$(LC_ALL=C comm -13 <(echo "${BEFORE_PKGS}") <(echo "${AFTER_PKGS}"))"
    PKGS_INSTALLED="$(echo "${PKGS_INSTALLED} ${NEWLY_INSTALLED}" | xargs -n1 | sort -u | xargs)"
    save_state
    ok "Pakete installiert (inkl. Abhaengigkeiten fuer --uninstall erfasst: ${NEWLY_INSTALLED})."
else
    info "alle benoetigten Pakete bereits vorhanden."
fi

PG_VERSION="$(psql --version | grep -oE '[0-9]+' | head -1)"
if [ "${PG_VERSION}" -lt 18 ]; then
    warn "PostgreSQL ${PG_VERSION} gefunden, benoetigt wird >= 18 (vs/beispiele.dmp wurde mit pg_dump 18 erzeugt)."
    warn "pg_restore wird vermutlich fehlschlagen. Auf Debian/Ubuntu ggf. das PGDG-Repo einbinden:"
    warn "Ubuntu:  https://www.postgresql.org/download/linux/ubuntu/"
    warn "Debian:  https://www.postgresql.org/download/linux/debian/"
fi

if [ -z "${PG_SERVICE_WAS_ACTIVE}" ]; then
    if systemctl is-active --quiet postgresql 2>/dev/null; then
        PG_SERVICE_WAS_ACTIVE=1
    else
        PG_SERVICE_WAS_ACTIVE=0
    fi
    save_state
fi

if ! systemctl is-active --quiet postgresql 2>/dev/null; then
    step "PostgreSQL-Dienst starten"
    sudo systemctl start postgresql
fi

# ---------------------------------------------------------------------
# Anwendungs-Konfiguration
# ---------------------------------------------------------------------
step "Anwendungs-Konfiguration"

if [ ! -f "${CONFIG_INC}" ]; then
    cp "${VS_DIR}/vs_office_inc/config.inc.php.default" "${CONFIG_INC}"
    CONFIG_INC_CREATED=1
    save_state
    ok "config.inc.php angelegt."
else
    info "config.inc.php vorhanden, bleibt unveraendert."
fi
if [ "${CONFIG_INC_CREATED}" = "1" ]; then
    chmod 600 "${CONFIG_INC}"
fi

# vs_db_objects_inc.php zeigt in der Vorlage auf den Docker-Service
# "postgres-praxis" - hier auf die lokale Instanz umschreiben. War
# bereits eine Datei vorhanden (z.B. vom Docker-Setup), wird sie vor
# dem Ueberschreiben einmalig gesichert, damit --uninstall sie wieder-
# herstellen kann. Beide Verbindungen (demo/neu) zeigen bewusst auf
# dieselbe Datenbank: dieses Setup bringt nur die Lernversion mit.
if [ -z "${DB_INC_PREEXISTED}" ]; then
    if [ -f "${DB_INC}" ]; then
        DB_INC_PREEXISTED=1
        cp "${DB_INC}" "${DB_INC_BACKUP}"
        info "bestehende vs_db_objects_inc.php gesichert (${DB_INC_BACKUP}), wird bei --uninstall wiederhergestellt."
    else
        DB_INC_PREEXISTED=0
    fi
    save_state
fi

cat > "${DB_INC}" <<EOF
<?php
/*
 * Von setup-linux-native.sh erzeugt (natives Linux-Setup ohne Docker).
 * Verbindet gegen den lokalen PostgreSQL-Systemdienst.
 * Wird bei jedem Setup-Lauf neu geschrieben.
 */

  define("vs_host","${DB_HOST}");
  define("vs_port","${DB_PORT}");
  define("vs_dbname","${DB_NAME}");
  define("vs_user","${DB_USER}");
  define("vs_password","${DB_PASSWORD}");
  define("vs_dbtyp","1");

  // Dieses Setup enthaelt nur die Lernversion/Beispieldaten, deshalb
  // zeigen beide Verbindungen auf dieselbe Datenbank.
  define("vs_constring_demo", "host=${DB_HOST} port=${DB_PORT} dbname=${DB_NAME} user=${DB_USER} password=${DB_PASSWORD}");
  define("vs_constring_neu",  "host=${DB_HOST} port=${DB_PORT} dbname=${DB_NAME} user=${DB_USER} password=${DB_PASSWORD}");
  define("vs_constring", vs_constring_demo);

  function vs_active_constring()
  {
      if (session_status() === PHP_SESSION_NONE) {
          @session_start();
      }
      if (isset(\$_SESSION['vs_active_db']) && \$_SESSION['vs_active_db'] === 'neu') {
          return vs_constring_neu;
      }
      return vs_constring_demo;
  }
?>
EOF
chmod 600 "${DB_INC}"
ok "vs_db_objects_inc.php auf ${DB_HOST}:${DB_PORT} gesetzt."

# ---------------------------------------------------------------------
# Datenbank
# ---------------------------------------------------------------------
step "Datenbank vorbereiten"

if ! sudo -u postgres psql -tAc "SELECT 1 FROM pg_roles WHERE rolname='${DB_USER}'" | grep -q 1; then
    info "lege Datenbank-Rolle '${DB_USER}' an ..."
    sudo -u postgres psql -c "CREATE ROLE ${DB_USER} WITH LOGIN PASSWORD '${DB_PASSWORD}' SUPERUSER;" >/dev/null
    PG_ROLE_CREATED=1
    save_state
    ok "Rolle angelegt."
else
    info "Rolle '${DB_USER}' vorhanden."
fi

export PGPASSWORD="${DB_PASSWORD}"
PSQL=(psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}")

if [ "${DO_RESET}" -eq 1 ]; then
    if "${PSQL[@]}" -d postgres -tAc "SELECT 1 FROM pg_database WHERE datname='${DB_NAME}'" | grep -q 1; then
        warn "--reset: bestehende Datenbank '${DB_NAME}' wird geloescht und neu aufgebaut."
        dropdb -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" "${DB_NAME}"
    fi
fi

# -d postgres: ohne explizite Datenbank verbindet sich psql standardmaessig
# gegen eine Datenbank namens wie der Benutzer ("vetsoft") - existiert die
# noch nicht (erster Lauf), gibt das eine irritierende FATAL-Meldung, obwohl
# das Ergebnis (Datenbank existiert nicht) ohnehin korrekt erkannt wird.
# "postgres" existiert als Wartungsdatenbank garantiert.
if ! "${PSQL[@]}" -d postgres -tAc "SELECT 1 FROM pg_database WHERE datname='${DB_NAME}'" | grep -q 1; then
    info "lege Datenbank '${DB_NAME}' an und importiere Beispieldaten ..."
    createdb -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" "${DB_NAME}"
    "${PSQL[@]}" -d postgres -q -c "ALTER DATABASE \"${DB_NAME}\" SET search_path = vetsoft, public"
    pg_restore -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USER}" -d "${DB_NAME}" \
        --no-owner "${VS_DIR}/beispiele.dmp" 2>&1 | grep -iE "error|fehler" || true

    # Gegenprobe: ohne Besitzer-Daten ist der Import schiefgegangen
    cnt="$("${PSQL[@]}" -d "${DB_NAME}" -tAc "SELECT count(*) FROM vs_besitzer" || echo 0)"
    if [ -z "${cnt}" ] || [ "${cnt}" -lt 1 ]; then
        echo "Fehler: Import der Beispieldaten fehlgeschlagen (keine Besitzer in der Datenbank)." >&2
        exit 1
    fi
    # beispiele.dmp bringt eine mittlerweile toten Fiskaly-Sandbox-TSS als
    # tse_id/client_id mit. Bezahlung ist ohne TSE-Konfiguration bewusst
    # autark moeglich (siehe tse_lib.php::tse_aktiv()) - deshalb hier leeren,
    # statt jede Zahlung gegen die tote TSS laufen und mit einem
    # Fiskaly-Fehler scheitern zu lassen. TSE-Nutzung: fisk_cli_v2/setup_new_tss.php.
    "${PSQL[@]}" -d "${DB_NAME}" -q -c \
        "UPDATE vs_config SET var_value = '' WHERE var_name IN ('tse_id','client_id');"

    PG_DB_CREATED=1
    save_state
    ok "Beispieldaten importiert (${cnt} Besitzer)."
else
    info "Datenbank '${DB_NAME}' vorhanden (Zuruecksetzen: --reset)."
fi

# Offene SQL-Migrationen einspielen - Skripte sind mit IF NOT EXISTS /
# WHERE NOT EXISTS formuliert, ein erneuter Lauf ist unschaedlich.
SQL_DIR="${VS_DIR}/tools/sql"
if [ -d "${SQL_DIR}" ]; then
    info "wende SQL-Migrationen an ..."
    for f in "${SQL_DIR}"/*.sql; do
        [ -e "${f}" ] || continue
        "${PSQL[@]}" -d "${DB_NAME}" -q -f "${f}" 2>&1 | grep -iE "error|fehler" || true
    done
    ok "Migrationen angewendet."
fi

# beispiele.dmp bringt "datadir" (vs_config) als absoluten Docker-
# Container-Pfad mit (/var/www/html/vs/vsdata/int_data/) - zeigt bei
# diesem nativen Setup ins Leere. Dateibasierte Funktionen scheitern
# dann still (file_put_contents() auf ein fehlendes Verzeichnis liefert
# false) und das anschliessende file() liefert false statt eines Arrays,
# z.B. der Chat-"online Nutzer"-Hinweis (handlechat.php) mit einem
# Fatal Error. Immer (nicht nur beim Erstimport) auf den echten
# Projektpfad umschreiben, auch nach --reset.
info "passe datadir-Konfiguration an den lokalen Pfad an ..."
"${PSQL[@]}" -d "${DB_NAME}" -q -c \
    "UPDATE vs_config SET var_value = '${VS_DIR}/vsdata/int_data/' WHERE var_name = 'datadir';"

# ---------------------------------------------------------------------
# Abhaengigkeiten (vendor / node_modules)
# ---------------------------------------------------------------------
step "Abhaengigkeiten der Anwendung"

if [ ! -f "${VS_DIR}/vendor/autoload.php" ]; then
    info "installiere PHP-Bibliotheken (composer install) ..."
    (cd "${VS_DIR}" && composer install --no-interaction --no-progress)
    VENDOR_CREATED=1
    save_state
    ok "PHP-Bibliotheken installiert."
else
    info "vendor/ vorhanden."
fi

if [ ! -d "${VS_DIR}/node_modules/bootstrap" ]; then
    info "installiere Frontend-Bibliotheken (npm ci) ..."
    (cd "${VS_DIR}" && npm ci --no-audit --no-fund)
    NODE_MODULES_CREATED=1
    save_state
    ok "Frontend-Bibliotheken installiert."
else
    info "node_modules/ vorhanden."
fi

# ---------------------------------------------------------------------
# Webserver starten: nginx + php-fpm, jeweils als eigene systemd-Unit mit
# eigener Config unter linux-runtime/ (keine System-weite nginx-/php-fpm-
# Konfiguration wird angefasst) - dieselbe Server-Architektur wie die
# Docker-Installation (nginx + php-fpm), verarbeitet Anfragen deshalb
# parallel statt nacheinander wie ein einzelner "php -S"-Prozess. Als
# aktivierte systemd-Units (statt nohup-Hintergrundprozessen) ueberleben
# beide - wie PostgreSQL auch - einen Reboot und werden bei einem Absturz
# automatisch neu gestartet (Restart=on-failure).
# ---------------------------------------------------------------------
step "Webserver starten"

# Erst die eigenen Dienste eines frueheren Laufs stoppen, DANN den Port
# pruefen - sonst meldete jeder erneute Lauf den eigenen vetsoft-nginx
# als "Port belegt".
stop_webserver   # falls von einem vorherigen Lauf noch etwas laeuft

if ss -ltn 2>/dev/null | grep -q ":${PORT} "; then
    echo "Fehler: Port ${PORT} ist bereits belegt. Anderen Port waehlen: ./setup-linux-native.sh --port 8090" >&2
    echo "Wer ihn belegt: sudo ss -ltnp 'sport = :${PORT}'" >&2
    exit 1
fi

PHP_FPM_BIN="$(command -v php-fpm 2>/dev/null || true)"
if [ -z "${PHP_FPM_BIN}" ]; then
    # Debian/Ubuntu haben keinen versionsneutralen "php-fpm"-Namen im
    # PATH - das Binary heisst z.B. /usr/sbin/php-fpm8.5.
    PHP_FPM_BIN="$(ls /usr/sbin/php-fpm[0-9]* 2>/dev/null | sort -V | tail -1)"
fi
if [ -z "${PHP_FPM_BIN}" ] || [ ! -x "${PHP_FPM_BIN}" ]; then
    echo "Fehler: php-fpm-Binary nicht gefunden (Paket 'php-fpm' installiert?)." >&2
    exit 1
fi
NGINX_BIN="$(command -v nginx 2>/dev/null || true)"
if [ -z "${NGINX_BIN}" ]; then
    echo "Fehler: nginx-Binary nicht gefunden (Paket 'nginx' installiert?)." >&2
    exit 1
fi

# Fiskaly-Zugangsdaten aus .env als "env[...]"-Zeilen in die php-fpm-Pool-
# Config uebernehmen, wie docker-compose.yml es fuer den php-fpm-
# Container per environment: tut - php-fpm reicht die Prozessumgebung
# selbst NICHT automatisch an PHP durch (anders als der eingebaute
# php -S-Server, der die Shell-Umgebung einfach erbt). Ohne sie laeuft
# alles ausser der TSE-Anbindung.
FPM_ENV_LINES=""
if [ -f "${SCRIPT_DIR}/.env" ]; then
    while IFS='=' read -r key value; do
        case "${key}" in
            FISKALY_API_KEY|FISKALY_API_SECRET|VS_DB_USER|VS_DB_PASSWORD)
                FPM_ENV_LINES="${FPM_ENV_LINES}env[${key}] = ${value}
"
                ;;
        esac
    done < <(grep -E '^\s*(FISKALY_API_KEY|FISKALY_API_SECRET|VS_DB_USER|VS_DB_PASSWORD)\s*=' "${SCRIPT_DIR}/.env" | sed 's/^\s*//; s/\s*=\s*/=/')
    [ -n "${FPM_ENV_LINES}" ] && info "Fiskaly-Zugangsdaten aus .env uebernommen."
else
    info "keine .env vorhanden - TSE/Fiskaly bleibt inaktiv (fuer's Ausprobieren ohne Belang)."
fi

cat > "${PHP_FPM_CONF}" <<EOF
[global]
pid = ${PHP_FPM_PID_FILE}
error_log = ${LOG_DIR}/php-fpm-error.log
daemonize = no

[www]
listen = ${PHP_FPM_SOCK}
listen.mode = 0660
pm = dynamic
pm.max_children = 8
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 4
php_admin_value[date.timezone] = Europe/Berlin
php_admin_value[upload_max_filesize] = 30M
php_admin_value[post_max_size] = 30M
php_admin_value[memory_limit] = 512M
php_admin_value[max_execution_time] = 300
php_admin_value[display_errors] = Off
php_admin_flag[log_errors] = On
php_admin_value[error_log] = ${LOG_DIR}/php-error.log
${FPM_ENV_LINES}
EOF

rm -f "${PHP_FPM_SOCK}"

sudo tee "${UNIT_DIR}/${SERVICE_PHP_FPM}" > /dev/null <<EOF
[Unit]
Description=Vetsoft Office - php-fpm (setup-linux-native.sh, ${VS_DIR})
After=network.target postgresql.service

[Service]
Type=simple
User=${RUN_USER}
Group=${RUN_GROUP}
WorkingDirectory=${SCRIPT_DIR}
ExecStart=${PHP_FPM_BIN} -y ${PHP_FPM_CONF} -F
Restart=on-failure
RestartSec=2

[Install]
WantedBy=multi-user.target
EOF

sudo systemctl daemon-reload
sudo systemctl enable "${SERVICE_PHP_FPM}" >/dev/null
# restart statt "enable --now": laeuft die Unit schon (z.B. voriger Lauf
# mit alter Config), soll die eben neu geschriebene php-fpm.conf auch
# tatsaechlich uebernommen werden - restart startet eine noch gar nicht
# laufende Unit ebenso wie "start", also kein Sonderfall fuer den ersten Lauf.
sudo systemctl restart "${SERVICE_PHP_FPM}"

for i in $(seq 1 20); do
    [ -S "${PHP_FPM_SOCK}" ] && break
    sleep 0.2
done
if ! systemctl is-active --quiet "${SERVICE_PHP_FPM}" || [ ! -S "${PHP_FPM_SOCK}" ]; then
    echo "Fehler: php-fpm konnte nicht gestartet werden. Log: ${LOG_DIR}/php-fpm-error.log (auch: journalctl -u ${SERVICE_PHP_FPM})" >&2
    exit 1
fi
ok "php-fpm laeuft (Pool-Socket: ${PHP_FPM_SOCK}, systemd-Unit: ${SERVICE_PHP_FPM})."

# Entspricht default.conf/my_nginx.conf aus dem Docker-Setup (gleiches
# Routing-Verhalten: "index home/start.php", PHP ueber FastCGI). Das
# "include /etc/nginx/fastcgi_params;" ist notwendig (nicht nur
# Konvention) - ohne die dort gesetzten Parameter (u.a. REQUEST_METHOD,
# SERVER_PROTOCOL) lieferte php-fpm beim Testen einen leeren Body statt
# der eigentlichen Seite, trotz HTTP 200.
cat > "${NGINX_CONF}" <<EOF
worker_processes 1;
error_log ${LOG_DIR}/nginx-error.log;
pid ${NGINX_PID_FILE};
daemon off;

events {
    worker_connections 128;
}

http {
    include /etc/nginx/mime.types;
    default_type application/octet-stream;
    client_max_body_size 30m;
    access_log ${LOG_DIR}/nginx-access.log;

    server {
        listen 127.0.0.1:${PORT};
        index home/start.php index.php index.html;
        root ${VS_DIR};

        # Sicherheits-Header (siehe integrationen/haertung/README.md). CSP bewusst nicht
        # streng (Vue-Inline-Templates brauchen unsafe-inline/-eval), sperrt aber fremde
        # Quellen, Einbettung in fremde Seiten, fremde Formularziele und <base>-Umbiegen.
        server_tokens off;
        fastcgi_hide_header X-Powered-By;
        add_header X-Content-Type-Options "nosniff" always;
        add_header X-Frame-Options "SAMEORIGIN" always;
        add_header Referrer-Policy "same-origin" always;
        add_header Permissions-Policy "camera=(), microphone=(), geolocation=(), payment=(), usb=()" always;
        add_header Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; frame-src 'self' blob: data:; object-src 'self' blob:; media-src 'self' blob: data:; worker-src 'self' blob:; frame-ancestors 'self'; base-uri 'self'; form-action 'self'" always;
        # Nicht ueber HTTP ausliefern: Dotfiles, DB-Dumps/SQL/Skripte,
        # Config-Backups/-Vorlagen (config.inc.php-<Datum>, *.php.default/.template)
        # und reine CLI-/Include-Verzeichnisse. Muss vor dem PHP-Block stehen.
        # Startadresse: ohne Regel lieferte index home/start.php die Seite unter /
        location = / { absolute_redirect off; return 302 /home/start.php; }
        location ~ /\. { deny all; }
        location ~* \.(dmp|sql|sh|env|log|bak)\$ { deny all; }
        location ~ \.php[.-] { deny all; }
        location ^~ /fisk_cli_v2/ { deny all; }
        location ^~ /admin/scripts/ { deny all; }
        location ^~ /admin/include/ { deny all; }

        # Patienten-/Praxisdaten und Abhaengigkeiten: nie direkt ueber HTTP
        # (die App liefert sie nur ueber die angemeldeten APIs aus).
        location ^~ /vsdata/ { deny all; }
        location ^~ /int_data/ { deny all; }
        location ^~ /Roentgen-Export { deny all; }
        location ^~ /vendor/ { deny all; }
        location ^~ /templates/ { deny all; }
        location ^~ /install-docs/ { deny all; }
        location ~ ^/(composer\.(json|lock)|package(-lock)?\.json)\$ { deny all; }
        location ~ ^/\.settings { deny all; }
        # node_modules: nur die im Frontend eingebundenen Pakete
        location ~* ^/node_modules/.*\.php\$ { deny all; }
        location ~ ^/node_modules/(?!(bootstrap|bootstrap-icons|bootstrap-datepicker|vanillajs-datepicker|jquery|lucide-static|vue|@fontsource-variable/newsreader)/) { deny all; }

        location ~ \.php\$ {
            try_files \$uri =404;
            fastcgi_split_path_info ^(.+\.php)(/.+)\$;
            fastcgi_pass unix:${PHP_FPM_SOCK};
            fastcgi_index index.php;
            include /etc/nginx/fastcgi_params;
            fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
            fastcgi_param PATH_INFO \$fastcgi_path_info;
        }
    }
}
EOF

"${NGINX_BIN}" -t -c "${NGINX_CONF}" >/dev/null 2>"${LOG_DIR}/nginx-error.log"

sudo tee "${UNIT_DIR}/${SERVICE_NGINX}" > /dev/null <<EOF
[Unit]
Description=Vetsoft Office - nginx (setup-linux-native.sh, ${VS_DIR})
After=network.target ${SERVICE_PHP_FPM}
Requires=${SERVICE_PHP_FPM}

[Service]
Type=simple
User=${RUN_USER}
Group=${RUN_GROUP}
WorkingDirectory=${SCRIPT_DIR}
ExecStartPre=${NGINX_BIN} -t -c ${NGINX_CONF}
ExecStart=${NGINX_BIN} -c ${NGINX_CONF}
ExecReload=${NGINX_BIN} -s reload -c ${NGINX_CONF}
Restart=on-failure
RestartSec=2

[Install]
WantedBy=multi-user.target
EOF

sudo systemctl daemon-reload
sudo systemctl enable "${SERVICE_NGINX}" >/dev/null
sudo systemctl restart "${SERVICE_NGINX}"   # wie beim php-fpm-Pendant: neue Config bei einem Re-Lauf uebernehmen

sleep 1
if ! systemctl is-active --quiet "${SERVICE_NGINX}"; then
    echo "Fehler: nginx konnte nicht gestartet werden. Log: ${LOG_DIR}/nginx-error.log (auch: journalctl -u ${SERVICE_NGINX})" >&2
    exit 1
fi

URL="http://127.0.0.1:${PORT}/home/login_form.php"

# Gegenprobe: antwortet die Anwendung wirklich (nicht nur "Port offen")?
if command -v curl >/dev/null 2>&1; then
    HTTP_CODE="$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "${URL}" || echo "000")"
    if [ "${HTTP_CODE}" != "200" ] && [ "${HTTP_CODE}" != "302" ]; then
        warn "Anwendung antwortet noch nicht sauber (HTTP ${HTTP_CODE})."
        warn "Logs: ${LOG_DIR}/php-error.log  /  ${LOG_DIR}/nginx-error.log"
    else
        ok "Anwendung antwortet (HTTP ${HTTP_CODE})."
    fi
fi

echo ""
echo "-----------------------------------------------------------"
echo " Vetsoft Office laeuft:"
echo ""
echo "   ${URL}"
echo ""
echo "   Anmeldung: vetsoft / vetsoft   (Beispieldaten)"
echo "-----------------------------------------------------------"
echo ""
echo "Beenden:             ./setup-linux-native.sh --stop"
echo "Daten zuruecksetzen: ./setup-linux-native.sh --reset"
echo "Alles rueckgaengig:  ./setup-linux-native.sh --uninstall"
echo ""
