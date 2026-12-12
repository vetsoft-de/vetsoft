# Optionale Geräte-Anbindungen

Alles in diesem Ordner ist **optional** und gehört nicht zur normalen Installation
(`install-linux.sh` & Co. fassen es nicht an). Ein Server bekommt eine Anbindung nur, wenn
jemand ihre `einrichten.sh` ausführt – sonst bleiben die Dateien einfach ungenutzt liegen,
und der Menüpunkt *Extras → Röntgenbilder-Import* wird gar nicht erst angezeigt.

| Ordner | Anbindung | Doku |
|---|---|---|
| `roentgen/` | Konica Minolta ImagePilot (Röntgenbilder per Netzfreigabe) | [docs/roentgen-import.md](../docs/roentgen-import.md) |
| `dentvet/` | QuantorDentVet / FireCR Dental (Zahnröntgen) | [docs/dentvet-import.md](../docs/dentvet-import.md) |

## Einrichten (je Anbindung, einmalig)

```bash
cp integrationen/roentgen/roentgen.conf.example integrationen/roentgen/roentgen.conf
nano integrationen/roentgen/roentgen.conf          # IP/Freigabe/Benutzer des eigenen Geräts eintragen
sudo bash integrationen/roentgen/einrichten.sh     # Mount, systemd-Units, gibt die crontab-Zeile aus
```

Für `dentvet/` entsprechend mit `dentvet.conf`. Die Skripte sind idempotent und dürfen nach
einem `git pull` oder einer geänderten Konfiguration erneut ausgeführt werden.

## Bestehenden Server umstellen

Server, auf denen die Skripte noch in der Repo-Wurzel lagen (Stand vor dem 18.11.2026), werden mit den
Hilfsskripten in [umstellung/](umstellung/README.md) Schritt für Schritt umgestellt (Bestand prüfen,
Konfiguration aus den vorhandenen Mount-Units erzeugen, Units/Symlinks/crontab umschreiben, Abnahme,
Rückweg per Backup).

## Härtung, Sicherung, Datenbank-Umbau

Server-Härtung (Webroot-Sperren, Sitzungen, Datenbank-Rolle und -Schema, Backup/Restore, HTTPS) liegt in
[haertung/](haertung/README.md) – mit Schritt-für-Schritt-Anleitung für bestehende Kundenserver und Rückweg.

## Konfiguration

Pro Anbindung eine Datei `<name>.conf` (Vorlage: `<name>.conf.example`). Gesucht wird in
dieser Reihenfolge, die erste lesbare Datei gilt (siehe [gemeinsam.sh](gemeinsam.sh)):

1. `$VS_INTEGRATION_CONF`
2. `/etc/vetsoft/<name>.conf`
3. `integrationen/<name>/<name>.conf`

Die echten `*.conf` stehen in `.gitignore`: IP-Adressen und Benutzernamen eines Kunden gehören
nicht ins Repo. Passwörter stehen nie in der Konfiguration, sondern nur in
`/etc/samba/*.credentials` (root, 600). Pfade (Repo, Benutzer-Home) leiten die Skripte aus
ihrem eigenen Speicherort ab; ein Repo-Ordner ist also frei wählbar.

## Neue Anbindung ergänzen

Neuer Unterordner mit `einrichten.sh`, `job.sh`, `remount.sh`, `<name>.conf.example`; am Anfang
jedes Skripts `. …/gemeinsam.sh` und `lade_konfig <name> SCHLÜSSEL…` aufrufen. Fertig-Zustand
wird (wie bisher) durch das Verzeichnis `vs/vsdata/roentgen/` angezeigt, das `einrichten.sh` anlegt.
