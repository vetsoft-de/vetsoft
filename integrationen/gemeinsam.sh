# gemeinsam.sh - wird von den Skripten unter integrationen/ per "source" geladen (nicht direkt aufrufen).
#
# Setzt REPO (Wurzel des VetSoft-Repos, aus dem Ort dieser Datei abgeleitet - nichts ist fest verdrahtet)
# und stellt lade_konfig bereit, das die Konfiguration einer Integration einliest. Gesucht wird in dieser
# Reihenfolge, die erste lesbare Datei gilt:
#   1. $VS_INTEGRATION_CONF
#   2. /etc/vetsoft/<name>.conf
#   3. <REPO>/integrationen/<name>/<name>.conf        (liegt in .gitignore, nie einchecken)
# Variablen, die schon in der Umgebung stehen (z. B. "NUC=10.0.0.5 sudo -E bash einrichten.sh"), gewinnen
# gegenüber der Datei.
INTEGRATIONEN=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
REPO=$(dirname "$INTEGRATIONEN")

# lade_konfig NAME SCHLÜSSEL... - Rückgabe 1, wenn keine Konfigurationsdatei gefunden wurde
lade_konfig() {
    local name=$1 datei k
    local -A vorher=()
    shift
    KONFIG=""
    for datei in "${VS_INTEGRATION_CONF:-}" "/etc/vetsoft/$name.conf" "$INTEGRATIONEN/$name/$name.conf"; do
        if [ -n "$datei" ] && [ -r "$datei" ]; then KONFIG=$datei; break; fi
    done
    for k in "$@"; do
        [ -n "${!k+x}" ] && vorher[$k]=${!k}
    done
    # shellcheck disable=SC1090
    [ -n "$KONFIG" ] && . "$KONFIG"
    for k in "${!vorher[@]}"; do printf -v "$k" '%s' "${vorher[$k]}"; done
    [ -n "$KONFIG" ]
}
