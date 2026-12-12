#!/bin/bash
#
# ci/run.sh - Schnellprüfung vor einem Commit/Merge (auch als CI-Job nutzbar). Ändert nichts am System.
#
#   bash ci/run.sh            Syntax (PHP, Shell), SQL-Ratchet, Härtungs-Tests, composer audit
#   bash ci/run.sh --voll     zusätzlich die komplette pytest-Suite (laufender Docker-Betrieb unter localhost:8080 nötig;
#                             bekannte Ausreißer: Tests mit Fiskaly-TSE-Zugriff können hängen -> Zeitlimit je Lauf)
#
# Rückgabewert 0 = alles grün. Härtungs-Tests und Ratchet brauchen den laufenden Server bzw. einen PHP-Interpreter.
set -u -o pipefail
WURZEL=$(cd "$(dirname "$(readlink -f "$0")")/.." && pwd)
cd "$WURZEL" || exit 1
VOLL=0; [ "${1:-}" = --voll ] && VOLL=1
FEHLER=0
schritt() { echo; echo "== $*"; }
gut() { echo "[ OK ] $*"; }
schlecht() { echo "[FEHL] $*"; FEHLER=$((FEHLER + 1)); }

schritt "PHP-Syntax (php -l)"
if command -v php >/dev/null 2>&1; then PHPL=(php -l)
elif command -v docker >/dev/null 2>&1 && docker ps --format '{{.Names}}' | grep -q php-fpm-praxis; then
    PHPL=(docker exec "$(docker ps --format '{{.Names}}' | grep php-fpm-praxis | head -n 1)" php -l); WURZEL_PHP=/var/www/html
else PHPL=(); fi
if [ ${#PHPL[@]} -eq 0 ]; then echo "[WARN] weder php noch php-fpm-Container - PHP-Syntaxprüfung übersprungen"
else
    n=0; bad=0
    while IFS= read -r -d '' f; do
        n=$((n + 1))
        ziel=$f; [ -n "${WURZEL_PHP:-}" ] && ziel="$WURZEL_PHP/${f#"$WURZEL"/}"
        out=$("${PHPL[@]}" "$ziel" 2>&1 | grep -v -e Xdebug -e '^No syntax errors') || true
        if [ -n "$out" ]; then bad=$((bad + 1)); echo "$out" | head -n 3; fi
    done < <(
        # nur versionierte Dateien: lokale, von Git ignorierte Reste (z. B. vs/phpqrcode) sollen das Ergebnis nicht verfälschen
        if git -C "$WURZEL" rev-parse --is-inside-work-tree >/dev/null 2>&1; then
            git -C "$WURZEL" ls-files -z -- 'vs/*.php' ':!vs/vendor/*' ':!vs/node_modules/*' |
                while IFS= read -r -d '' p; do printf '%s\0' "$WURZEL/$p"; done
        else
            find "$WURZEL/vs" -name '*.php' -not -path '*/vendor/*' -not -path '*/node_modules/*' -not -path '*/vsdata/*' -not -path '*/Roentgen-Export*' -print0
        fi)
    [ "$bad" = 0 ] && gut "$n PHP-Dateien ohne Syntaxfehler" || schlecht "$bad von $n PHP-Dateien mit Syntaxfehlern"
fi

schritt "Shell-Syntax (bash -n)"
n=0; bad=0
for f in "$WURZEL"/integrationen/*/*.sh "$WURZEL"/integrationen/*.sh "$WURZEL"/*.sh "$WURZEL"/ci/*.sh "$WURZEL"/docker-compose/postgres/DUMP/*.sh; do
    [ -f "$f" ] || continue
    n=$((n + 1)); bash -n "$f" 2>/dev/null || { bad=$((bad + 1)); echo "   Syntaxfehler: $f"; }
done
[ "$bad" = 0 ] && gut "$n Shell-Skripte ohne Syntaxfehler" || schlecht "$bad Shell-Skript(e) mit Syntaxfehlern"

schritt "Härtungs-Tests (pytest)"
if command -v pytest >/dev/null 2>&1; then
    TESTS=(tests/test_sql_ratchet.py tests/test_webroot_sperren.py tests/test_login_haertung.py)
    # Ohne laufenden Server (z. B. GitHub Actions) nur der SQL-Ratchet, der braucht bloß PHP
    URL=${VETSOFT_TEST_BASE_URL:-http://localhost:8080}
    if ! curl -s -o /dev/null --max-time 5 "$URL/" 2>/dev/null; then
        echo "[WARN] kein Server unter $URL - nur SQL-Ratchet"; TESTS=(tests/test_sql_ratchet.py)
    fi
    timeout 600 pytest -q "${TESTS[@]}" 2>&1 | tail -n 8
    [ "${PIPESTATUS[0]}" = 0 ] && gut "Härtungs-Tests grün" || schlecht "Härtungs-Tests fehlgeschlagen"
else echo "[WARN] pytest nicht installiert - übersprungen"; fi

schritt "Abhängigkeiten (composer audit)"
if command -v composer >/dev/null 2>&1; then
    out=$(cd vs && composer audit --locked --no-interaction --abandoned=report 2>&1) && gut "keine bekannten Sicherheitslücken in den PHP-Paketen" \
        || { echo "$out" | grep -E 'Package:|Severity:|Title:' | head -n 12; schlecht "composer audit meldet Lücken (composer update <Paket> --with-dependencies)"; }
else echo "[WARN] composer nicht installiert - übersprungen"; fi

if [ "$VOLL" = 1 ]; then
    schritt "Komplette pytest-Suite"
    timeout 3000 pytest -q tests 2>&1 | tail -n 25
    [ "${PIPESTATUS[0]}" = 0 ] && gut "Suite grün" || schlecht "Suite hat Fehler (siehe oben)"
fi

echo
if [ "$FEHLER" = 0 ]; then echo "ci/run.sh: alles grün"; exit 0; fi
echo "ci/run.sh: $FEHLER Prüfung(en) fehlgeschlagen"; exit 1
