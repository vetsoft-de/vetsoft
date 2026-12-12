#!/bin/bash
#
# 3-umstellen.sh - stellt den Server auf die neue Ablage um (als root):
#   1. sichert den Ist-Zustand (Units, Symlinks, crontab, Commit) in ~/umstellung-backup-<Zeitstempel>/
#   2. führt für jede in Betrieb befindliche Anbindung deren einrichten.sh aus (schreibt Units und Symlinks
#      auf die neuen Pfade, behält gespeicherte Zugangsdaten)
#   3. setzt den scil-vIP-Symlink um
# Die crontab fasst dieses Skript NICHT an (Schritt 4, als normaler Benutzer).
#   sudo bash integrationen/umstellung/3-umstellen.sh --trocken   (nur anzeigen, was passieren würde)
#   sudo bash integrationen/umstellung/3-umstellen.sh
set -u
# shellcheck source=lib.sh
. "$(cd "$(dirname "$(readlink -f "$0")")" && pwd)/lib.sh"
TROCKEN=0; [ "${1:-}" = "--trocken" ] && TROCKEN=1
[ "$TROCKEN" = 1 ] || [ "$(id -u)" = 0 ] || { echo "Bitte mit sudo starten (oder --trocken)."; exit 1; }

OWNER=$(repo_benutzer)
OWNER_HOME=$(getent passwd "$OWNER" | cut -d: -f6)
BACKUP=${BACKUP_DIR:-$OWNER_HOME/umstellung-backup-$(date +%Y%m%d-%H%M%S)}
liste=(); for n in roentgen dentvet scilvip; do in_betrieb "$n" && liste+=("$n"); done
[ ${#liste[@]} -gt 0 ] || { echo "Keine Anbindung in Betrieb - nichts zu tun."; exit 0; }
echo "== In Betrieb: ${liste[*]}  (Repo $REPO, Benutzer $OWNER)"

# Vorprüfung: Konfiguration muss da sein, bevor irgendetwas verändert wird
fehlt=0
for n in "${liste[@]}"; do
    [ "$n" = scilvip ] && continue
    if [ ! -f "$INTEGRATIONEN/$n/$n.conf" ] && [ ! -f "/etc/vetsoft/$n.conf" ] && [ -z "${VS_INTEGRATION_CONF:-}" ]; then
        echo "$FEHLT $n.conf fehlt - zuerst Schritt 2 (2-konfig-erzeugen.sh)"; fehlt=1
    fi
    [ -x "$INTEGRATIONEN/$n/einrichten.sh" ] || [ -f "$INTEGRATIONEN/$n/einrichten.sh" ] || { echo "$FEHLT $INTEGRATIONEN/$n/einrichten.sh fehlt - git pull?"; fehlt=1; }
done
[ "$fehlt" = 0 ] || exit 1

if [ "$TROCKEN" = 1 ]; then
    echo "$INFO TROCKENLAUF - es wird nichts verändert. Würde ausführen:"
    echo "        Backup nach $BACKUP"
    for n in "${liste[@]}"; do
        if [ "$n" = scilvip ]; then echo "        ln -sf $INTEGRATIONEN/scilvip/remount.sh $SBIN_DIR/scilvip-remount.sh"
        else echo "        bash $INTEGRATIONEN/$n/einrichten.sh"; fi
    done
    echo "        systemctl daemon-reload"
    exit 0
fi

# --- 1. Backup -------------------------------------------------------------------------------------------
install -d -m 700 -o "$OWNER" "$BACKUP"
for f in "$UNIT_DIR"/mnt-roentgen.* "$UNIT_DIR"/roentgen-* "$UNIT_DIR"/mnt-dentvet.* "$UNIT_DIR"/dentvet-* "$UNIT_DIR"/scilvip-remount.*; do
    [ -f "$f" ] && cp -p "$f" "$BACKUP/"
done
: > "$BACKUP/sbin-links.txt"
for l in roentgen-remount.sh dentvet-remount.sh scilvip-remount.sh; do
    [ -L "$SBIN_DIR/$l" ] && echo "$l $(readlink "$SBIN_DIR/$l")" >> "$BACKUP/sbin-links.txt"
done
crontab -u "$OWNER" -l > "$BACKUP/crontab.txt" 2>/dev/null || true
[ -s "$OWNER_HOME/vor-umstellung.commit" ] && cp "$OWNER_HOME/vor-umstellung.commit" "$BACKUP/vor-umstellung.commit"
git -C "$REPO" rev-parse HEAD > "$BACKUP/nach-pull.commit" 2>/dev/null || true
chown -R "$OWNER" "$BACKUP"
echo "$OK Backup: $BACKUP"

# --- 2. einrichten.sh je Anbindung -------------------------------------------------------------------------
rc=0
for n in "${liste[@]}"; do
    echo; echo "== $n"
    if [ "$n" = scilvip ]; then
        ln -sf "$INTEGRATIONEN/scilvip/remount.sh" "$SBIN_DIR/scilvip-remount.sh" && echo "$OK $SBIN_DIR/scilvip-remount.sh -> $INTEGRATIONEN/scilvip/remount.sh" || rc=1
    else
        if bash "$INTEGRATIONEN/$n/einrichten.sh"; then echo "$OK $n eingerichtet"
        else echo "$FEHLT $n/einrichten.sh meldet einen Fehler (siehe oben) - die Units sind trotzdem schon umgeschrieben"; rc=1; fi
    fi
done
systemctl daemon-reload

echo
echo "Backup liegt in $BACKUP  (Rückgängig: sudo bash integrationen/umstellung/zurueck.sh $BACKUP)"
[ "$rc" = 0 ] && echo "Weiter, als normaler Benutzer ($OWNER): bash integrationen/umstellung/4-crontab.sh" \
              || echo "Es gab Fehler - bitte erst klären, bevor es mit der crontab weitergeht."
exit $rc
