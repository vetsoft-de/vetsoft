#!/bin/bash
#
# backup.sh - sichert Datenbanken, Dokumente/Röntgenbilder und Konfiguration eines VetSoft-Servers.
#
#   bash integrationen/haertung/backup.sh                    Sicherung nach ~/vetsoft-backups/<Datum>/
#   bash integrationen/haertung/backup.sh --ziel /mnt/nas    anderes Ziel (z. B. eingehängte NAS/USB-Platte)
#   bash integrationen/haertung/backup.sh --behalte 30       30 Sicherungen aufheben (Standard 14)
#
# Je Lauf entsteht ein Ordner <ziel>/<JJJJMMTT-HHMMSS>/ mit
#   <db>.dump        Postgres-Dump (pg_dump -Fc) von vetsoft und vetsoft_neu (soweit vorhanden)
#   vsdata.tar.gz    Dokumente, Fotos, Röntgenbilder, LDT-Dateien (vs/vsdata)
#   konfig.tar.gz    .env, config.inc.php, vs_db_objects_inc.php, db_zugang.local.php, *.conf der Integrationen
#                    (enthält Zugangsdaten: Ordner und Dateien haben Rechte 700/600)
#   SHA256SUMS       Prüfsummen; wird nach dem Schreiben automatisch geprüft
# Alte Sicherungen werden nur entfernt, wenn sie von diesem Skript stammen (Ordnername JJJJMMTT-HHMMSS
# mit Datei SHA256SUMS), die letzte Sicherung fehlerfrei war und mehr als --behalte vorhanden sind.
#
# Wichtig: Eine Sicherung auf derselben Platte schützt nicht vor Plattenausfall/Diebstahl - Ziel auf ein
# anderes Medium legen oder den Ordner regelmäßig woandershin kopieren (siehe README.md, "Backup").
# Die Sicherung der Datenbanken hält den Betrieb nicht an (pg_dump arbeitet mit einem konsistenten Schnappschuss).
set -u -o pipefail
# shellcheck source=lib.sh
. "$(cd "$(dirname "$(readlink -f "$0")")" && pwd)/lib.sh"

ZIEL=$BACKUP_DIR; BEHALTE=14; OHNE_DATEIEN=0
while [ $# -gt 0 ]; do
    case $1 in
        --ziel) shift; ZIEL=$1 ;;
        --behalte) shift; BEHALTE=$1 ;;
        --ohne-dateien) OHNE_DATEIEN=1 ;;
        --lokal) PG_MODUS=lokal ;;
        -h|--help) sed -n '2,20p' "$0"; exit 0 ;;
        *) abbruch "unbekannte Option: $1" ;;
    esac
    shift
done
[[ $BEHALTE =~ ^[0-9]+$ ]] && [ "$BEHALTE" -ge 1 ] || abbruch "--behalte braucht eine Zahl >= 1"
FEHLER=0
pg_erkennen || abbruch "weder Postgres-Container noch psql gefunden"
[ "$(pg_wert postgres "select 1")" = 1 ] || abbruch "keine Verbindung zu Postgres"
umask 077
mkdir -p "$ZIEL" || abbruch "Ziel $ZIEL nicht anlegbar"
chmod 700 "$ZIEL" 2>/dev/null || true
OUT="$ZIEL/$(date +%Y%m%d-%H%M%S)"
mkdir "$OUT" || abbruch "Ordner $OUT nicht anlegbar"
echo "== Sicherung nach $OUT"

# --- Datenbanken
for db in $DB_NAMEN; do
    if ! pg_db_gibt_es "$db"; then info "$db: nicht vorhanden - übersprungen"; continue; fi
    if pg_dump_sup -Fc -d "$db" > "$OUT/$db.dump" 2>"$OUT/.$db.err"; then
        n=$(pg_restore_sup -l < "$OUT/$db.dump" 2>/dev/null | wc -l)
        if [ "$n" -gt 50 ]; then
            ok "$db: $(du -h "$OUT/$db.dump" | cut -f1), $n Einträge"
        else bad "$db: Dump unplausibel ($n Einträge)"; fi
    else
        bad "$db: pg_dump fehlgeschlagen: $(head -n 2 "$OUT/.$db.err")"
    fi
done

# --- Dateien
VSDATA=$REPO/vs/vsdata
if [ "$OHNE_DATEIEN" = 0 ]; then
    if [ -d "$VSDATA" ]; then
        # tar meldet bei Dateien, die sich während des Laufs ändern, Exit 1 - bei laufendem Betrieb normal
        # Laufzeitzustand (Login-Sperre) gehört nicht in die Sicherung und ist nur für www-data lesbar
        tar -C "$REPO/vs" -czf "$OUT/vsdata.tar.gz" --warning=no-file-changed --exclude='.vs_login_throttle*' vsdata 2>"$OUT/.tar.err"
        rc=$?
        if [ "$rc" -le 1 ] && tar -tzf "$OUT/vsdata.tar.gz" >/dev/null 2>&1; then
            ok "Dateien: $(du -h "$OUT/vsdata.tar.gz" | cut -f1)"
            [ "$rc" = 1 ] && warn "tar meldete Dateien, die sich während der Sicherung geändert haben (normal im Betrieb)"
        elif [ "$rc" = 2 ] && tar -tzf "$OUT/vsdata.tar.gz" >/dev/null 2>&1 && ! grep -qv -e 'Keine Berechtigung' -e 'Permission denied' -e 'Beende mit Fehlerstatus' -e 'Exiting with failure' "$OUT/.tar.err"; then
            # Archiv ist lesbar, nur einzelne Dateien waren für diesen Benutzer nicht lesbar (z. B. root-eigene Mounts)
            ok "Dateien: $(du -h "$OUT/vsdata.tar.gz" | cut -f1)"
            warn "$(grep -c -e 'Keine Berechtigung' -e 'Permission denied' "$OUT/.tar.err") Datei(en) nicht lesbar und NICHT gesichert, z. B.: $(sed -n '1s/^tar: //p' "$OUT/.tar.err") (Rechte prüfen oder Sicherung als der Benutzer laufen lassen, dem die Dateien gehören)"
        else bad "Dateien: tar fehlgeschlagen (Exit $rc, siehe $OUT/.tar.err)"; fi
    else info "vs/vsdata fehlt - keine Dateien zu sichern"; fi
    FILES=()
    for f in "$REPO/.env" "$REPO/vs/vs_office_inc/config.inc.php" "$REPO/vs/vs_lib/vs_db_objects_inc.php" "$ZUGANG_DATEI" \
             "$INTEGRATIONEN"/*/*.conf; do [ -f "$f" ] && FILES+=("${f#"$REPO"/}"); done
    if [ ${#FILES[@]} -gt 0 ]; then
        if tar -C "$REPO" -czf "$OUT/konfig.tar.gz" "${FILES[@]}" 2>/dev/null; then ok "Konfiguration: ${#FILES[@]} Dateien (enthält Zugangsdaten!)"
        else bad "Konfiguration: tar fehlgeschlagen"; fi
    fi
fi

# --- Prüfsummen und Verifikation
( cd "$OUT" && sha256sum -- ./*.dump ./*.tar.gz > SHA256SUMS 2>/dev/null )
if ( cd "$OUT" && sha256sum -c --quiet SHA256SUMS ) >/dev/null 2>&1; then ok "Prüfsummen stimmen"; else bad "Prüfsummen stimmen nicht"; fi
[ -n "$(ls "$OUT"/*.dump 2>/dev/null)" ] || bad "keine einzige Datenbank gesichert"

# --- Aufräumen: nur eigene, ältere Sicherungen, und nur nach einer fehlerfreien neuen
if [ "$FEHLER" = 0 ]; then
    mapfile -t ALTE < <(find "$ZIEL" -mindepth 1 -maxdepth 1 -type d -regextype posix-extended -regex '.*/[0-9]{8}-[0-9]{6}' \
                        -exec test -f '{}/SHA256SUMS' \; -print | sort -r | tail -n +$((BEHALTE + 1)))
    for d in "${ALTE[@]}"; do
        if [ -n "$d" ] && [ "$(dirname "$d")" = "${ZIEL%/}" ] && [[ $(basename "$d") =~ ^[0-9]{8}-[0-9]{6}$ ]]; then
            rm -rf -- "${d:?}" && info "alte Sicherung entfernt: $(basename "$d")"
        fi
    done
fi
echo
if [ "$FEHLER" = 0 ]; then echo "Sicherung fertig: $OUT"; exit 0; fi
echo "$FEHLT Sicherung unvollständig: $OUT"; exit 1
