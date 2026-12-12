#!/bin/bash
#
# zurueck.sh - Gesamt-Rückweg der Härtung: Datenbanken zurückschalten (db-zurueck.sh), Cron-Eintrag der Sicherung
# entfernen, auf Wunsch den Code auf den Stand vor der Härtung zurücksetzen.
#
#   bash integrationen/haertung/zurueck.sh --trocken        Plan zeigen
#   bash integrationen/haertung/zurueck.sh                  Datenbanken zurück + Container neu erzeugen
#   bash integrationen/haertung/zurueck.sh --code <Commit>  zusätzlich: git checkout <Commit> (nur bei sauberem Arbeitsverzeichnis);
#                                                           der Commit steht in <Sicherungsordner>/vor-haertung.commit
#
# ACHTUNG: Alles, was seit dem Umbau erfasst wurde, steht nur in *_gehaertet_<Zeit> (siehe db-zurueck.sh).
# Nur direkt nach dem Umstellen sinnvoll. Der alte Code kennt das Schema "vetsoft" nicht: DB-Rückweg und
# Code-Rückweg gehören zusammen (Code allein zurücksetzen NICHT).
set -u -o pipefail
# shellcheck source=lib.sh
. "$(cd "$(dirname "$(readlink -f "$0")")" && pwd)/lib.sh"

TROCKEN=0; CODE=""; ARGS=()
while [ $# -gt 0 ]; do
    case $1 in
        --trocken) TROCKEN=1; ARGS+=(--trocken) ;;
        --code) shift; CODE=$1 ;;
        --lokal) PG_MODUS=lokal; ARGS+=(--lokal) ;;
        -h|--help) sed -n '2,13p' "$0"; exit 0 ;;
        *) abbruch "unbekannte Option: $1" ;;
    esac
    shift
done
FEHLER=0
if [ -n "$CODE" ]; then
    [[ $CODE =~ ^[0-9a-f]{7,40}$ ]] || abbruch "--code erwartet einen Commit-Hash"
    git -C "$REPO" cat-file -e "$CODE^{commit}" 2>/dev/null || abbruch "Commit $CODE ist im Repo nicht bekannt"
    [ -z "$(git -C "$REPO" status --porcelain --untracked-files=no)" ] || abbruch "Arbeitsverzeichnis nicht sauber - erst git stash/commit"
fi

echo "== 1 Datenbanken zurückschalten"
bash "$HAERTUNG/db-zurueck.sh" "${ARGS[@]}" || bad "db-zurueck.sh meldet Fehler"
[ "$TROCKEN" = 1 ] && { [ -n "$CODE" ] && echo "(würde danach den Code auf $CODE zurücksetzen)"; exit 0; }
[ "$FEHLER" = 0 ] || abbruch "Datenbank-Rückweg nicht vollständig - Code nicht angefasst"

echo
echo "== 2 Cron-Eintrag der Sicherung"
bash "$HAERTUNG/backup-cron.sh" --entfernen

if [ -n "$CODE" ]; then
    echo
    echo "== 3 Code auf $CODE zurücksetzen"
    git -C "$REPO" checkout --detach "$CODE" >/dev/null 2>&1 && ok "Code steht auf $(git -C "$REPO" rev-parse --short HEAD) (losgelöster HEAD; zurück: git checkout <Branch>)" || bad "git checkout fehlgeschlagen"
    if [ "$PG_MODUS" = docker ]; then
        dc up -d --force-recreate --no-deps web-praxis php-fpm-praxis >/dev/null 2>&1 && ok "Container neu erzeugt" || bad "Container-Neuerzeugung fehlgeschlagen"
    fi
else
    info "Code bleibt auf dem Härtungs-Stand (er läuft auch mit der alten Datenbank-Anmeldung als postgres)."
fi
c=$(http_code "$WEB_URL/home/login_form.php")
if [ "$c" = 200 ] || [ "$c" = 302 ]; then ok "Login-Seite antwortet ($c)"; else bad "Login-Seite antwortet nicht ($c)"; fi
[ "$FEHLER" = 0 ]
