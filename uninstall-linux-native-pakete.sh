#!/bin/bash
# uninstall-linux-native-pakete.sh
#
# Entfernt die apt-Pakete wieder, die setup-linux-native.sh installiert hat
# (PHP, php-fpm, nginx, PostgreSQL, Composer, Node.js samt aller dabei
# mitgezogenen Abhaengigkeiten) - gedacht fuer Rechner, auf denen das
# native Setup nur versehentlich lief bzw. die auf Docker umgestellt werden.
#
# Anders als "setup-linux-native.sh --uninstall" verlaesst sich dieses Skript
# nicht auf linux-runtime/install-state.sh (das fehlt oder ist leer, wenn der
# Setup-Lauf vor dem Speichern abgebrochen ist), sondern liest die
# tatsaechlich installierten Pakete aus dem apt-Verlauf
# (/var/log/apt/history.log*): genau die Transaktionen, deren Aufruf
# "apt-get install -y <nur Pakete aus der Setup-Liste>" lautete.
#
# Sicherheitsnetz: Pakete, deren Entfernung etwas mitreissen wuerde, das
# NICHT aus diesen Transaktionen stammt (z.B. weil Docker oder ein spaeter
# installiertes Programm sie inzwischen braucht), bleiben installiert. Vor
# dem Entfernen wird die komplette Liste angezeigt und nachgefragt.
#
# Verwendung:
#   ./uninstall-linux-native-pakete.sh            # anzeigen, nachfragen, entfernen
#   ./uninstall-linux-native-pakete.sh --dry-run  # nur anzeigen, nichts entfernen
#
# Achtung: Das Entfernen von PostgreSQL loescht auch dessen Datenbanken
# (/var/lib/postgresql) - beim nativen Setup ist das nur die Lern-DB "vetsoft".
# Die Docker-Installation ist davon nicht betroffen (eigenes Volume).

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
DRY_RUN=0
for arg in "$@"; do
    case "${arg}" in
        --dry-run) DRY_RUN=1 ;;
        *) echo "Unbekannte Option: ${arg}" >&2; exit 1 ;;
    esac
done

# Zum Testen ueberschreibbar, sonst der echte apt-Verlauf
APT_HISTORY_GLOB="${APT_HISTORY_GLOB:-/var/log/apt/history.log*}"

# Genau die Paketnamen, die setup-linux-native.sh per apt-get anfordern kann
SETUP_PKGS=" php-cli nodejs npm composer nginx postgresql php-fpm php-pgsql php-gd php-zip php-mbstring php-curl php-intl php-xml "

step() { echo "==> $*"; }
info() { echo "    $*"; }

if [ "$(id -u)" -eq 0 ]; then
    echo "Fehler: Bitte als normaler Benutzer starten, das Skript fragt selbst per sudo nach." >&2
    exit 1
fi

if [ -f /etc/systemd/system/vetsoft-nginx.service ] || [ -f /etc/systemd/system/vetsoft-php-fpm.service ]; then
    echo "Die Dienste des nativen Setups sind noch eingerichtet. Bitte zuerst:" >&2
    echo "  ${SCRIPT_DIR}/setup-linux-native.sh --uninstall" >&2
    echo "und danach dieses Skript erneut starten." >&2
    exit 1
fi

# shellcheck disable=SC2086
if ! ls ${APT_HISTORY_GLOB} >/dev/null 2>&1; then
    echo "Fehler: kein apt-Verlauf gefunden (${APT_HISTORY_GLOB})." >&2
    exit 1
fi

# ---------------------------------------------------------------------
# 1. Passende Transaktionen im apt-Verlauf finden
# ---------------------------------------------------------------------
step "Durchsuche apt-Verlauf nach Installationen durch setup-linux-native.sh"

# Ausgabe pro Fund: "DATUM<TAB>Kommandozeile<TAB>paket1 paket2 ..."
# zcat -f liest gepackte und ungepackte Logs gleichermassen.
# shellcheck disable=SC2086
FOUND="$(zcat -f ${APT_HISTORY_GLOB} 2>/dev/null | awk -v setup="${SETUP_PKGS}" '
    function flush() {
        if (cmd != "" && inst != "") {
            n = split(cmd, w, " ")
            ok = (n >= 4 && w[1] == "apt-get" && w[2] == "install" && w[3] == "-y")
            for (i = 4; ok && i <= n; i++) if (index(setup, " " w[i] " ") == 0) ok = 0
            if (ok) {
                pk = ""
                m = split(inst, e, /\), /)
                for (i = 1; i <= m; i++) {
                    name = e[i]; sub(/^ +/, "", name); sub(/ .*/, "", name); sub(/:.*/, "", name)
                    if (name != "") pk = pk " " name
                }
                print date "\t" cmd "\t" pk
            }
        }
        cmd = ""; inst = ""; date = ""
    }
    /^Start-Date: /  { flush(); date = substr($0, 13) }
    /^Commandline: / { cmd = substr($0, 14) }
    /^Install: /     { inst = substr($0, 10) }
    END { flush() }
')"

if [ -z "${FOUND}" ]; then
    info "Keine passende Installation im apt-Verlauf gefunden - nichts zu tun."
    info "(Entweder hat setup-linux-native.sh nie etwas installiert, oder der Verlauf"
    info " wurde inzwischen weg-rotiert.)"
    exit 0
fi

while IFS=$'\t' read -r d c _; do
    info "${d}: ${c}"
done <<< "${FOUND}"

# Alle Pakete dieser Transaktionen, davon nur die noch installierten
CANDIDATES=()
while read -r p; do
    [ -n "${p}" ] || continue
    if [ "$(dpkg-query -W -f='${db:Status-Status}' "${p}" 2>/dev/null || true)" = "installed" ]; then
        CANDIDATES+=("${p}")
    fi
done < <(cut -f3 <<< "${FOUND}" | tr ' ' '\n' | LC_ALL=C sort -u)

if [ "${#CANDIDATES[@]}" -eq 0 ]; then
    info "Alle damals installierten Pakete sind bereits entfernt - nichts zu tun."
    exit 0
fi

# ---------------------------------------------------------------------
# 2. Sicherheitsnetz: nichts entfernen, was Fremdes mitreissen wuerde
# ---------------------------------------------------------------------
step "Pruefe ${#CANDIDATES[@]} Pakete auf Abhaengigkeiten anderer Software (Simulation) ..."

in_list() { local x="$1"; shift; local y; for y in "$@"; do [ "${x}" = "${y}" ] && return 0; done; return 1; }

# Liefert die Paketnamen, die "apt-get purge <args>" entfernen wuerde.
# Verweigert apt die Entfernung (essenzielles Paket, unaufloesbare
# Abhaengigkeiten - apt-get -s liefert dabei trotzdem Exit-Code 0!) oder
# taucht keine Purg-/Remv-Zeile auf, kommt stattdessen die Markierung
# "__APT_VERWEIGERT__" - der Aufrufer behaelt das Paket dann.
simulate_removal() {
    local out
    out="$(LC_ALL=C apt-get -s purge "$@" 2>&1 || true)"
    if grep -qE '^E: |Unmet dependencies|broken packages|essential package' <<< "${out}" \
       || ! grep -qE '^(Purg|Remv) ' <<< "${out}"; then
        echo "__APT_VERWEIGERT__"
        return
    fi
    awk '/^(Purg|Remv) / { sub(/:.*/, "", $2); print $2 }' <<< "${out}"
}

# Mitgliedschaft per assoziativem Array statt Schleife - bei mehreren
# hundert Paketen (npm zieht unter Debian sehr viele node-*-Pakete mit)
# waere ein Listenvergleich pro Simulationsergebnis viel zu langsam.
declare -A IS_CANDIDATE=()
for p in "${CANDIDATES[@]}"; do IS_CANDIDATE["${p}"]=1; done

# Grundsystem nie anfassen, egal was der Verlauf sagt (ein dpkg-query-Aufruf)
NONESSENTIAL=()
KEEP=()
while IFS='|' read -r p ess prio; do
    if [ "${ess}" = "yes" ] || [ "${prio}" = "required" ] || [ "${prio}" = "important" ]; then
        KEEP+=("${p} (Teil des Grundsystems)")
    else
        NONESSENTIAL+=("${p}")
    fi
done < <(dpkg-query -W -f='${Package}|${Essential}|${Priority}\n' "${CANDIDATES[@]}" 2>/dev/null)

# Gibt die Pakete aus, die beim Entfernen von "$@" zusaetzlich (ausserhalb
# der Kandidaten) mitgerissen wuerden - bzw. "__APT_VERWEIGERT__".
foreign_of() {
    local r out=""
    while read -r r; do
        [ -n "${r}" ] || continue
        if [ "${r}" = "__APT_VERWEIGERT__" ]; then echo "__APT_VERWEIGERT__"; return; fi
        [ -n "${IS_CANDIDATE[${r}]:-}" ] || out="${out} ${r}"
    done < <(simulate_removal "$@")
    echo "${out}"
}

TO_REMOVE=()
if [ "${#NONESSENTIAL[@]}" -gt 0 ]; then
    # Schneller Weg: ein einziger Simulationslauf ueber alles. Nur wenn der
    # etwas Fremdes treffen wuerde, wird Paket fuer Paket geprueft.
    total="$(foreign_of "${NONESSENTIAL[@]}")"
    if [ -z "${total// /}" ]; then
        TO_REMOVE=("${NONESSENTIAL[@]}")
    else
        info "Gesamtentfernung wuerde Fremdes betreffen (${total# }) - pruefe einzeln, das dauert einige Minuten ..."
        n=0
        for p in "${NONESSENTIAL[@]}"; do
            n=$((n + 1))
            [ $((n % 50)) -eq 0 ] && info "... ${n}/${#NONESSENTIAL[@]}"
            f="$(foreign_of "${p}")"
            if [ "${f}" = "__APT_VERWEIGERT__" ]; then
                KEEP+=("${p} (apt verweigert die Entfernung)")
            elif [ -n "${f// /}" ]; then
                KEEP+=("${p} (gebraucht von:${f})")
            else
                TO_REMOVE+=("${p}")
            fi
        done
    fi
fi

if [ "${#TO_REMOVE[@]}" -eq 0 ]; then
    info "Keines der Pakete laesst sich entfernen, ohne andere Software mitzureissen - nichts zu tun."
    exit 0
fi

# Gegenprobe ueber die endgueltige Liste
declare -A IS_CANDIDATE=()
for p in "${TO_REMOVE[@]}"; do IS_CANDIDATE["${p}"]=1; done
FOREIGN_TOTAL="$(foreign_of "${TO_REMOVE[@]}")"
if [ -n "${FOREIGN_TOTAL// /}" ]; then
    echo "Fehler: Simulation wuerde zusaetzlich entfernen:${FOREIGN_TOTAL}" >&2
    echo "Abbruch, es wurde nichts veraendert." >&2
    exit 1
fi

# ---------------------------------------------------------------------
# 3. Anzeigen, nachfragen, entfernen
# ---------------------------------------------------------------------
step "Folgende ${#TO_REMOVE[@]} Pakete werden entfernt (inkl. Konfiguration):"
echo "${TO_REMOVE[*]}" | fmt -w 90 | sed 's/^/    /'

if [ "${#KEEP[@]}" -gt 0 ]; then
    step "Bleiben installiert, weil andere Software sie braucht:"
    printf '    %s\n' "${KEEP[@]}"
fi

if in_list postgresql-common "${TO_REMOVE[@]}" || printf '%s\n' "${TO_REMOVE[@]}" | grep -q '^postgresql-[0-9]'; then
    echo ""
    echo "    ACHTUNG: Mit PostgreSQL werden auch dessen lokale Datenbanken unter"
    echo "    /var/lib/postgresql geloescht (Docker-Datenbank nicht betroffen)."
fi

if [ "${DRY_RUN}" -eq 1 ]; then
    echo ""
    info "--dry-run: nichts entfernt."
    exit 0
fi

echo ""
read -r -p "Diese Pakete jetzt entfernen? [j/N] " answer
case "${answer}" in
    j|J|ja|Ja|JA|y|Y) ;;
    *) echo "Abgebrochen, nichts veraendert."; exit 0 ;;
esac

step "Entferne Pakete (sudo) ..."
# Bewusst kein "apt-get autoremove": die Liste enthaelt bereits alle damals
# mitgezogenen Abhaengigkeiten, autoremove wuerde zusaetzlich fremde, schon
# vorher verwaiste Pakete entfernen.
sudo DEBIAN_FRONTEND=noninteractive apt-get purge -y "${TO_REMOVE[@]}"

echo ""
echo "Fertig. ${#TO_REMOVE[@]} Pakete entfernt."
