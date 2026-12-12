# Umstellung eines laufenden Servers auf die neue Ablage (`integrationen/`)

Für Server, auf denen die Geräte-Anbindungen (ImagePilot, DentVet, scil-vIP-Remount) **schon vor
dem 18.11.2026** eingerichtet wurden, als die Skripte noch in der Repo-Wurzel lagen
(`roentgen-job.sh`, `dentvet-job.sh`, `scilvip-remount.sh`, …). Neue Server brauchen das nicht:
dort gilt direkt [../README.md](../README.md).

**Was sich ändert:** Skripte liegen jetzt unter `integrationen/<name>/`, IP und Freigabe stehen in
einer eigenen `*.conf` statt im Code. **Was gleich bleibt:** Mount-Punkte (`/mnt/…`), Namen der
systemd-Units, gespeicherte Zugangsdaten in `/etc/samba/*.credentials`, Datenbank, bereits
importierte Bilder, die Trigger-Dateien in `vs/vsdata/`.

**Dauer:** etwa 15 Minuten. **Wichtig:** Nach dem `git pull` (Schritt 0) laufen die Cronjobs ins Leere,
bis Schritt 3 und 4 erledigt sind. Am besten außerhalb der Cron-Zeiten (vor 7 oder nach 20 Uhr) oder in
einer ruhigen Phase machen; verpasste Läufe holt der nächste Lauf nach, die Importe sind idempotent.

Alle Befehle im Repo-Ordner des Servers (hier als Beispiel `~/AI26`), `sudo` nur dort, wo es dasteht –
und in einem **echten Terminal** (SSH oder Konsole), nicht über die Claude-Code-Eingabe mit `!`.

Die Skripte erkennen selbst, welche Anbindungen auf dem Server in Betrieb sind (aus den vorhandenen
Mount-Units und dem Symlink in `/usr/local/sbin`), und fassen nur diese an.

---

## Schritt 0 – Stand merken, dann aktualisieren

```bash
cd ~/AI26
git rev-parse HEAD > ~/vor-umstellung.commit     # Rückweg, falls etwas schiefgeht
git status --short                               # sollte nichts Wichtiges Ungesichertes zeigen
git pull
```

Ab hier liegen die neuen Skripte vor, die alten Dateien in der Repo-Wurzel sind verschwunden.

## Schritt 1 – Bestand prüfen (ändert nichts)

```bash
bash integrationen/umstellung/1-bestand-pruefen.sh
```

Erwartet wird eine Liste mit `[ALT ]` (zeigt noch auf den alten Pfad) und `[FEHL]` (z. B. „Konfiguration
fehlt“). Das ist vor der Umstellung normal. Wichtig sind die Zeilen „in Betrieb“: Dort steht, welche
Anbindungen das Skript anfassen wird. Stimmt die Liste nicht (z. B. fehlt DentVet, obwohl es läuft), hier
anhalten und nachsehen, ob `/etc/systemd/system/mnt-dentvet.mount` existiert.

## Schritt 2 – Konfiguration aus dem Bestand erzeugen

```bash
bash integrationen/umstellung/2-konfig-erzeugen.sh --trocken     # erst ansehen
bash integrationen/umstellung/2-konfig-erzeugen.sh               # dann anlegen
```

Das Skript liest IP und Freigabename aus den bereits installierten Mount-Units und legt
`integrationen/roentgen/roentgen.conf` und `integrationen/dentvet/dentvet.conf` an (stehen in
`.gitignore`). Die Werte kurz gegenlesen: `NUC=` bzw. `WIN=` und `FREIGABE=` müssen die jetzigen Geräte
sein. Vorhandene Dateien werden nie überschrieben. Zugangsdaten stehen nicht darin.

Bei Röntgen-Einrichtungen vom 16.11.2026 ist `mnt-roentgen.mount` nur für root lesbar (Rechte 600). Die
Skripte holen die Werte dann über `systemctl show -p What mnt-roentgen.mount`, das ohne sudo funktioniert. Das
Skript **ohne** sudo starten, sonst gehört die `.conf` root, und der Cronjob kann sie nicht lesen.

## Schritt 3 – Umstellen (mit sudo)

```bash
sudo bash integrationen/umstellung/3-umstellen.sh --trocken      # zeigt, was passieren würde
sudo bash integrationen/umstellung/3-umstellen.sh
```

Das Skript

1. sichert Units, Symlinks, crontab und Commit nach `~/umstellung-backup-<Zeitstempel>/`,
2. führt für jede Anbindung deren `einrichten.sh` aus (schreibt die systemd-Units und Symlinks auf die
   neuen Pfade; gespeicherte Zugangsdaten bleiben, es wird **kein** Passwort abgefragt),
3. setzt den Symlink `/usr/local/sbin/scilvip-remount.sh` um.

Am Ende steht der Pfad des Backups. Meldet eine `einrichten.sh` am Ende „nicht erreichbar“ (Gerät
ausgeschaltet?), sind die Units trotzdem umgestellt; Gerät einschalten und `5-abnahme.sh` später
wiederholen.

## Schritt 4 – crontab umstellen (als normaler Benutzer, **ohne** sudo)

```bash
bash integrationen/umstellung/4-crontab.sh              # Vorschau (Diff)
bash integrationen/umstellung/4-crontab.sh --anwenden   # übernehmen
```

Ersetzt in der crontab des Benutzers die Pfade `…/roentgen-job.sh` und `…/dentvet-job.sh` durch die
neuen unter `integrationen/`. Alles andere (auch der scil-vIP-Cron-Import) bleibt unberührt. Die alte
crontab liegt danach in `~/crontab-vor-umstellung.txt`. Läuft der Cronjob unter einem anderen Benutzer
als dem, der das Skript startet, das Skript als dieser Benutzer ausführen (`sudo -u <benutzer> bash …`).

## Schritt 5 – Abnahme

```bash
bash integrationen/umstellung/5-abnahme.sh
```

Prüft: keine alten Dateien mehr in der Repo-Wurzel, Symlinks und `ExecStart` zeigen auf die neuen Pfade,
die Path-Units sind aktiv, die Freigaben lassen sich einhängen, die crontab ist umgestellt. Am Ende steht
`ERGEBNIS: alles in Ordnung` (Rückgabewert 0) oder die Zahl der offenen Punkte.

Funktionstest mit echten Läufen (der Röntgen-Lauf kann einige Minuten dauern):

```bash
bash integrationen/umstellung/5-abnahme.sh --lauf       # löst je einen Job-Lauf aus und prüft .lauf-status
bash integrationen/umstellung/5-abnahme.sh --remount    # testet den Remount über die Trigger-Dateien
                                                        # (hängt die Freigaben kurz neu ein, nicht während der Sprechstunde)
```

Zum Schluss einmal von Hand in VetSoft: *Extras → Röntgenbilder-Import* öffnen (der Menüpunkt erscheint,
weil `vs/vsdata/roentgen/` existiert), „Lauf jetzt starten“ und „Freigabe neu verbinden“ klicken. In der
Karteikarte der scil-vIP-Button „Verbindung zur scil-vIP-Freigabe wiederherstellen“.

---

## Rückgängig machen

Alles Veränderte liegt im Backup aus Schritt 3:

```bash
sudo bash integrationen/umstellung/zurueck.sh ~/umstellung-backup-<Zeitstempel>
git checkout $(cat ~/vor-umstellung.commit)      # holt die alten Skripte in die Repo-Wurzel zurück
```

`zurueck.sh` spielt Units, Symlinks und crontab zurück und lädt systemd neu. Der zweite Befehl bringt die
alten Skripte wieder (Repo steht dann auf einem losgelösten Commit). Später wieder auf den aktuellen Stand:
`git checkout main && git pull`.

## Häufige Probleme

| Meldung | Ursache und Abhilfe |
|---|---|
| Schritt 2: „Zeile What=//… nicht gefunden“ | Mount-Unit hat ein anderes Format. `roentgen.conf`/`dentvet.conf` von Hand aus der `*.conf.example` anlegen. |
| Schritt 1: „Freigabe laut Mount-Unit: ///“ oder `sed: … Keine Berechtigung` | Alte Fassung der Skripte, die Unit hat Rechte 600. `git pull` und Schritt 1 wiederholen. Ersatzweise die Werte mit `systemctl show -p What mnt-roentgen.mount` ansehen (ohne sudo) und `roentgen.conf` von Hand anlegen. |
| Schritt 2 mit sudo gestartet | Die `.conf` gehört dann root (640), und der Cronjob als normaler Benutzer kann sie nicht lesen. `sudo chown <benutzer>: integrationen/*/*.conf`. |
| Schritt 3: „roentgen.conf fehlt“ | Schritt 2 vergessen oder nur mit `--trocken` gelaufen (das legt nichts an). |
| `einrichten.sh`: „/mnt/… nicht erreichbar“ | Röntgen-NUC/Windows-Rechner aus oder Freigabe geändert. Gerät starten, `journalctl -u mnt-roentgen.mount -n 20`, danach `5-abnahme.sh`. Fragt das Skript nach einem Passwort, fehlte `/etc/samba/<name>.credentials`: das Passwort des Samba-Benutzers eingeben. |
| Abnahme: „…path nicht aktiv“ | `sudo systemctl enable --now roentgen-lauf.path roentgen-remount.path` (bzw. `dentvet-remount.path`, `scilvip-remount.path`), danach Abnahme wiederholen. |
| Abnahme: `.lauf-request nicht anlegbar` | Verzeichnis `vs/vsdata/roentgen` muss `2775`, Gruppe `www-data` haben. `einrichten.sh` setzt das; erneut ausführen. |
| Abnahme: crontab ohne Zeile | Die crontab gehört einem anderen Benutzer: `sudo -u <benutzer> bash …/5-abnahme.sh`. |

## Selbsttest der Skripte (ohne Server, ohne sudo)

Die Skripte lesen Pfade aus Umgebungsvariablen, daher lassen sich Schritte 1, 2 und 4 gefahrlos gegen
Attrappen-Verzeichnisse testen:

```bash
export UNIT_DIR=/tmp/t/units SBIN_DIR=/tmp/t/sbin SAMBA_DIR=/tmp/t/samba   # Attrappen mit Beispiel-Units
CRONTAB_DATEI=/tmp/t/cron bash integrationen/umstellung/4-crontab.sh       # statt der echten crontab
```
