# Bestehende Installation von SourceForge auf GitHub umstellen

Seit Dezember 2026 liegt Vetsoft auf GitHub: <https://github.com/vetsoft-de/vetsoft>. Das alte
SourceForge-Repo (`git.code.sf.net/p/vetsoft/vs26`) bekommt keine Updates mehr. Jede Installation, die per
`git clone` von SourceForge eingerichtet wurde, wird **einmal** umgestellt. Danach geht es wie gewohnt mit
`git pull` weiter.

Ein einfaches `git pull` reicht für den Wechsel nicht, denn das GitHub-Repo hat eine neue Historie ohne
gemeinsame Commits mit SourceForge. Deshalb wird der Stand einmal hart auf GitHub gesetzt (Schritt 3).
Nicht versionierte Dateien bleiben dabei unberührt: `.env`, `config.inc.php`, `vs_db_objects_inc.php`,
`*.conf` der Integrationen, `vs/vsdata/` und die Datenbank.

**Dauer:** etwa 10 Minuten, die Praxis sollte in der Zeit nicht arbeiten. Alle Befehle im Repo-Ordner des
Servers (z. B. `/opt/vs`), in einem echten Terminal (SSH oder Konsole).

## 1. Stand merken und sichern

```bash
cd /opt/vs
git remote -v                                 # alte SourceForge-URL notieren (für den Rückweg)
git rev-parse HEAD > ~/vor-github.commit      # für den Rückweg
bash integrationen/haertung/backup.sh         # Datenbank, vsdata, Konfiguration
```

## 2. Lokale Änderungen prüfen

```bash
git status --short
```

- Keine Ausgabe oder nur Zeilen mit `??`: weiter mit Schritt 3.
- Zeilen mit ` M` (geänderte versionierte Dateien): Diese Änderungen gehen in Schritt 3 verloren. Erst sichern
  und hinterher prüfen, ob sie noch gebraucht werden:

  ```bash
  git diff > ~/lokale-aenderungen.patch
  ```

## 3. Auf GitHub umstellen

```bash
git remote set-url origin https://github.com/vetsoft-de/vetsoft.git
git fetch origin
git checkout -f -B main origin/main
git status -sb                                # erwartet: ## main...origin/main
```

`checkout -f -B` setzt den Branch `main` auf den GitHub-Stand und lässt ihn künftig `origin/main` folgen.
Das gilt auch, wenn der Server vorher auf einem anderen Branch stand.

## 4. Wie bei jedem Update

```bash
docker compose exec -w /var/www/html/vs php-fpm-praxis composer install
rm -rf vs/node_modules && docker compose up node-assets
docker compose up -d --force-recreate --no-deps web-praxis php-fpm-praxis
grep -o 'VETSOFT_CONFIG_LOADER_V[0-9]' vs/vs_office_inc/config.inc.php
```

Die zweite Zeile installiert die Browser-Bibliotheken (Vue, Bootstrap …) neu. Der Container `node-assets`
holt sie sonst nur, wenn `vs/node_modules` fehlt, und behielte die alten Versionen. Er beendet sich nach
`npm ci` von selbst mit `exited with code 0`; den Hinweis auf eine neue npm-Version ignorieren.

Zeigt die letzte Zeile `V2` (oder gar nichts), die alte Datei sichern und die neue Vorlage einspielen:

```bash
cp vs/vs_office_inc/config.inc.php ~/config.inc.php.vor-github
cp vs/vs_office_inc/config.inc.php.default vs/vs_office_inc/config.inc.php
```

Danach in Vetsoft unter *Stammdaten → Verwaltung → Migrationstool* offene Migrationen einspielen.

## 5. Abnahme

- Anmelden, eine Karteikarte öffnen, eine Rechnung als Vorschau drucken.
- Bei gehärteten Servern: `bash integrationen/haertung/4-abnahme.sh`
- Test für künftige Updates: `git pull` meldet `Bereits aktuell.` (bzw. `Already up to date.`).

## Rückweg

Sollte etwas nicht laufen:

```bash
git remote set-url origin <in Schritt 1 notierte URL>
git fetch origin
git checkout -f -B main "$(cat ~/vor-github.commit)"
docker compose up -d --force-recreate --no-deps web-praxis php-fpm-praxis
```

Falls in Schritt 4 `config.inc.php` ersetzt wurde, die alte Datei zurückholen:
`cp ~/config.inc.php.vor-github vs/vs_office_inc/config.inc.php`

**Datenbank:** Das setzt nur den Code zurück. In Schritt 4 eingespielte Migrationen bleiben in der
Datenbank. Meist läuft der alte Code damit weiter, weil Migrationen in der Regel nur Tabellen, Spalten und
Einstellungen ergänzen. Läuft er nicht, die Datenbank aus der Sicherung von Schritt 1 zurückspielen, z. B.
für die Praxisdatenbank:

```bash
bash integrationen/haertung/restore.sh --db vetsoft_neu ~/vetsoft-backups/<Zeitstempel>/vetsoft_neu.dump --stop
```

Die bisherige Datenbank bleibt dabei als `vetsoft_neu_vor_restore_<Zeit>` erhalten. **Achtung:** Alles, was
seit der Sicherung eingegeben wurde, fehlt danach, auch Zahlungen und ihre TSE-Signaturen. Hat die Praxis
nach dem Umzug schon gearbeitet, nicht zurückspielen, sondern den Fehler auf dem neuen Stand beheben.
