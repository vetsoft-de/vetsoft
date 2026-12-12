#!/bin/bash
#
# zurueck.sh - stellt den Zustand aus einem Backup von 3-umstellen.sh wieder her (als root):
# Unit-Dateien, Symlinks in /usr/local/sbin und die crontab. Zugangsdaten werden nie verändert.
# Den Git-Stand fasst das Skript NICHT an: die alten Skripte kommen mit
#   git -C <REPO> checkout $(cat ~/vor-umstellung.commit)
# zurück (danach läuft der Server wie vor der Umstellung; später zurück auf main: git checkout main).
#   sudo bash integrationen/umstellung/zurueck.sh ~/umstellung-backup-<Zeitstempel>
set -u
# shellcheck source=lib.sh
. "$(cd "$(dirname "$(readlink -f "$0")")" && pwd)/lib.sh"
B=${1:?Backup-Ordner angeben, z. B. ~/umstellung-backup-20261120-101500}
[ -d "$B" ] || { echo "$B ist kein Ordner."; exit 1; }
[ "$(id -u)" = 0 ] || { echo "Bitte mit sudo starten."; exit 1; }
OWNER=$(repo_benutzer)

for f in "$B"/*.mount "$B"/*.automount "$B"/*.service "$B"/*.path; do
    [ -f "$f" ] && { cp -p "$f" "$UNIT_DIR/"; echo "$OK Unit zurückgespielt: $(basename "$f")"; }
done
while read -r name ziel; do
    [ -n "${name:-}" ] && { ln -sf "$ziel" "$SBIN_DIR/$name"; echo "$OK $SBIN_DIR/$name -> $ziel"; }
done < "$B/sbin-links.txt"
if [ -s "$B/crontab.txt" ]; then crontab -u "$OWNER" "$B/crontab.txt" && echo "$OK crontab von $OWNER zurückgespielt"; fi
systemctl daemon-reload
for u in roentgen-remount.path roentgen-lauf.path dentvet-remount.path scilvip-remount.path; do
    [ -f "$UNIT_DIR/$u" ] && systemctl restart "$u" 2>/dev/null
done
echo
echo "Jetzt noch die alten Skripte zurückholen:"
echo "    git -C $REPO checkout $(cat "$B/vor-umstellung.commit" 2>/dev/null || echo '<Commit vor dem Pull>')"
