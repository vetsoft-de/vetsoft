# Installation

**Empfohlener Weg: Docker unter Linux.** Damit laufen alle
Kundenserver, darauf beziehen sich Härtung, Sicherung, HTTPS und die
Update-Anleitungen, und dafür gibt es die meiste Erfahrung. Datenbank,
PHP, nginx und Node.js laufen in eigenen Containern — auf dem Rechner
selbst muss außer Docker nichts installiert werden, und nichts am
System wird verbogen.

Ohne Docker gibt es zwei Setup-Skripte (Linux und Windows, siehe
[Ohne Docker](#ohne-docker-setup-skripte)). Sie sind für Lern- und
Testinstallationen gedacht und decken Härtung und Betrieb nicht im selben
Umfang ab. Das Windows-Skript richtet ausschließlich die Lernversion mit
Beispieldaten ein, nicht eine Praxisdatenbank. Für Windows-Betrieb mit
Praxisdaten ist Docker unter WSL2 beschrieben; für den produktiven Einsatz
wird ein Linux-Server mit Docker empfohlen.

## Docker unter Linux (empfohlen)

### Voraussetzungen

- Ein Linux-Rechner oder -Server (Debian/Ubuntu oder vergleichbar)
- Docker Engine mit Compose-Plugin: `docker compose version` muss
  funktionieren. Installationsanleitung je nach Distribution:
  [docs.docker.com/engine/install](https://docs.docker.com/engine/install/)
- Der eigene Benutzer muss in der Gruppe `docker` sein, sonst kommt
  "permission denied while trying to connect to the docker API":
  `sudo usermod -aG docker $USER`, danach ab- und wieder anmelden.

Weder Node.js/npm noch PHP/Composer noch PostgreSQL müssen lokal
installiert sein, alles läuft in Containern (`node-assets`,
`php-fpm-praxis`, `postgres-praxis`, `web-praxis`).

### Installieren

Im Terminal in ein Verzeichnis wechseln, in dem die Anwendung liegen
soll (z. B. das eigene Home-Verzeichnis oder auf Servern `/opt`).
`git clone` legt darin einen Unterordner `vetsoft` an:

```bash
git clone https://github.com/vetsoft-de/vetsoft.git
cd vetsoft
./install-linux.sh
```

`install-linux.sh` führt alle Schritte in einem Rutsch aus: Prüfen der
Voraussetzungen, `.env` und Config-Dateien aus den Vorlagen anlegen,
`docker compose up -d --build`, `composer install`. Das Skript ist
idempotent — ein erneuter Lauf überschreibt keine bereits vorhandene
`.env` oder Config. Wer die Schritte einzeln nachvollziehen will,
findet sie im Skript selbst.

Danach: [http://localhost:8080/home/login_form.php](http://localhost:8080/home/login_form.php),
Login `vetsoft` / `vetsoft` (Lernversion mit Beispieldaten, siehe
`vs/beispiele.dmp`). Von dort aus richtet man auch die eigene Praxis ein.

**Für den Praxisbetrieb vor dem ersten Start:** `.env` anlegen und eine
eingeschränkte Datenbank-Rolle setzen (`VS_DB_USER=vs_app`,
`VS_DB_PASSWORD=<openssl rand -hex 16>`). Außerdem
`POSTGRES_PRAXIS_PASSWORD` durch ein eigenes Passwort ersetzen. Für eine
neue Installation werden Rolle und Schema beim ersten Aufbau der leeren
Datenbank angelegt. Am einfachsten: `cp .env.example .env`, Werte
eintragen, dann erst `./install-linux.sh`. Bei einer bereits
initialisierten Datenbank ändert eine Änderung in `.env` das gespeicherte
PostgreSQL-Passwort nicht; das bestehende Konto muss separat in Postgres
geändert werden. Sicherung und HTTPS siehe
[Härtung und Sicherung](#härtung-und-sicherung).

Ohne Git geht es auch: [aktuellen Stand als ZIP herunterladen](https://github.com/vetsoft-de/vetsoft/archive/refs/heads/main.zip),
entpacken und darin `./install-linux.sh` ausführen. Für spätere Updates
ist `git clone` aber deutlich bequemer.

### Bedienung

Alle Befehle im Ordner `vetsoft`:

| Aufgabe | Befehl |
|---|---|
| Status ansehen | `docker compose ps` |
| Logs ansehen | `docker compose logs -f php-fpm-praxis web-praxis` |
| Anhalten | `docker compose stop` |
| Wieder starten | `docker compose up -d` |
| Update einspielen | `git pull`, dann `docker compose up -d --force-recreate --no-deps web-praxis php-fpm-praxis` und `docker compose exec php-fpm-praxis composer install --working-dir=/var/www/html/vs` |

Die Container sind mit `restart: always` angelegt und starten nach einem
Neustart des Rechners von selbst, sobald der Docker-Dienst läuft
(`sudo systemctl enable --now docker`).

Nach einem `git pull` müssen Web- und PHP-Container neu **erzeugt**
werden (wie in der Tabelle), ein bloßes `restart` genügt bei den als
einzelne Dateien eingebundenen nginx-Konfigurationen nicht.
Datenbankänderungen aus einem Update spielt man anschließend über das
Migrationstool ein (*Stammdaten → Verwaltung*).

### Anpassungen und Sonderfälle

Ist Port 8080 auf dem Zielrechner schon belegt, in `.env`
`WEB_PRAXIS_PORT=<anderer-port>` setzen (siehe `.env.example`) und
`web-praxis` neu erzeugen. Für PostgreSQL gilt dasselbe mit
`POSTGRES_PRAXIS_PORT`.

`docker compose up` startet zuerst den `node-assets`-Container
(offizielles `node`-Image), der `npm ci` im gemounteten `vs/`-Verzeichnis
ausführt und danach beendet wird — `web-praxis` (nginx) wartet auf dessen
erfolgreichen Abschluss, bevor es startet. Ist `vs/node_modules` bereits
vorhanden, wird `npm ci` übersprungen. Um Frontend-Abhängigkeiten nach
einer Änderung an `package.json`/`package-lock.json` neu zu installieren:

```bash
rm -rf vs/node_modules
docker compose up -d node-assets
```

Das PHP-Image (`docker-compose/Dockerfile`) baut auf `php:8-fpm`, also dem
jeweils aktuellen PHP 8.x. Ab PHP 8.6 enthält das offizielle Image kein `pecl`
mehr; Erweiterungen wie xdebug werden deshalb mit PIE installiert. xdebug ist
standardmäßig **nicht** im Image (Kundenserver). Entwicklungsrechner, die mit
VS Code debuggen, setzen in der `.env` `VS_XDEBUG=1` und bauen neu:

```bash
docker compose build php-fpm-praxis
docker compose up -d --force-recreate --no-deps php-fpm-praxis
```

Server mit scilvip-Anbindung benötigen zusätzlich einen CIFS-Mount für
`vs/vsdata/scilvip/{requests,results}` — siehe
[docs/scilvip-cifs-mount.md](docs/scilvip-cifs-mount.md).

Röntgen-Anbindungen (ImagePilot, QuantorDentVet) sind ebenfalls optional und
liegen in `integrationen/`. Sie werden nur auf Servern eingerichtet, die das
Gerät wirklich haben: `integrationen/<name>/<name>.conf.example` kopieren,
anpassen und `sudo bash integrationen/<name>/einrichten.sh` ausführen —
siehe [integrationen/README.md](integrationen/README.md).

### Docker unter Windows (WSL2)

Auch unter Windows ist Docker möglich: Docker Desktop mit aktivierter
WSL-Integration (oder Docker Engine direkt in einer WSL2-Distribution),
das Repo **innerhalb** des Linux-Dateisystems klonen (z. B. `~/vetsoft`,
nicht unter `/mnt/c/...`) und dort `./install-wsl.sh` ausführen. Das
Skript prüft die typischen WSL-Stolperfallen und ruft danach
`install-linux.sh` auf.

Für eine Praxis ist ein eigener kleiner Linux-Server mit Docker die
bessere Wahl als ein Windows-Arbeitsplatz. Wer Vetsoft nur auf einem
einzelnen Windows-Rechner ohne Docker ansehen will, nimmt
`setup-windows.ps1` (siehe unten).

## Ohne Docker: Setup-Skripte

Für Rechner, auf denen kein Docker laufen soll oder kann. Ein einziger
Aufruf richtet Datenbank, Webserver und Abhängigkeiten direkt auf dem
System ein und startet die Anwendung. Eingerichtet wird nur die
Lernversion; Härtung und Sicherung sind für diesen Weg nur
eingeschränkt beschrieben (siehe
[integrationen/haertung/](integrationen/haertung/README.md#ohne-docker-installation-per-setup-linux-nativesh)).

**Linux:** installiert fehlende Pakete über `apt` (nginx, PHP-FPM,
PostgreSQL, Composer, Node.js) und fragt dafür nach `sudo`.

```bash
git clone https://github.com/vetsoft-de/vetsoft.git
cd vetsoft
./setup-linux-native.sh
```

Details und wie man alles wieder rückgängig macht:
[LINUX-NATIVE.md](LINUX-NATIVE.md).

**Windows:** lädt PHP/PostgreSQL/nginx/Node als portable ZIPs, keine
Administratorrechte nötig. Das Repo [als ZIP herunterladen](https://github.com/vetsoft-de/vetsoft/archive/refs/heads/main.zip),
entpacken, im entpackten Ordner ein PowerShell-Fenster öffnen
(Umschalttaste + Rechtsklick → „PowerShell-Fenster hier öffnen“) und:

```powershell
.\setup-windows.ps1
```

Falls PowerShell Skriptausführungen sperrt, für das aktuelle Fenster
`Set-ExecutionPolicy -Scope Process -ExecutionPolicy Bypass` setzen.
Wer diese Prüfung für alle Skripte des eigenen Benutzerkontos dauerhaft
überspringen möchte:

```powershell
Set-ExecutionPolicy Bypass -Scope CurrentUser -Force
```

Schlägt PostgreSQL bei der Datenbankinitialisierung (`initdb`) wegen
fehlender Laufzeitbibliotheken fehl, zuerst das
[Microsoft Visual C++ Redistributable (x64)](https://aka.ms/vs/17/release/vc_redist.x64.exe)
installieren und das Setup danach erneut starten.

Details und wie man alles wieder rückgängig macht: [WINDOWS.md](WINDOWS.md).

Beide Skripte sind idempotent (ein erneuter Lauf richtet nichts doppelt
ein) und bringen eigene Befehle zum Beenden, Zurücksetzen der
Beispieldaten und vollständigen Rückgängigmachen mit.

## Nach der Installation: Erweiterungsmodule einschalten

Vetsoft startet als **Basisversion**. Alles, was ein Gerät, einen Vertrag oder eine
besondere Pflicht voraussetzt, ist ein Erweiterungsmodul und erscheint in der eigenen
Praxis-Datenbank erst, wenn es eingerichtet oder eingeschaltet ist. Ein Menüpunkt, der
fehlt, ist also kein Fehler, sondern ein Modul, das noch aus ist.

Die Schalter liegen unter **Stammdaten → Verwaltung → Einstellungen (nur Sysadmin)**, links
Gruppe **System → Module**. Je Modul gibt es *automatisch*, *an* oder *aus*. Bei
*automatisch* erkennt Vetsoft selbst, ob das Modul eingerichtet ist:

| Modul | Bei einer neuen Installation | erscheint bei „automatisch“, sobald … |
|---|---|---|
| TSE und DSFinV-K | aus | eine TSE (`tse_id`) eingetragen ist, siehe [docs/kasse-tse.md](docs/kasse-tse.md) |
| scil vIP | aus | `scilviphost` eingetragen ist, siehe [docs/scilvip.md](docs/scilvip.md) |
| Röntgenbilder-Import (ImagePilot, DentVet) | aus | `integrationen/roentgen` bzw. `dentvet/einrichten.sh` gelaufen ist |
| Röntgen-Worklist (GDT) | aus | es einen Worklist-Eintrag gibt |
| Antibiotika-Meldung (HI-Tier) | aus | die Betriebsnummer `hit_bnr` eingetragen ist |
| Notdienst-Tablet | aus | ein Tablet angelegt ist (dafür zuerst auf *an* stellen) |
| Vet-ABC/Reflovet | aus | nie, kein Erkennungsmerkmal: von Hand auf *an* |
| Fremdlabor (LDT) | aus | nie, kein Erkennungsmerkmal: von Hand auf *an* |

**Lernversion:** Die Beispieldatenbank zeigt, was ihre Daten hergeben. Spielen die
Setup-Skripte die Migrationen ein (native Installation unter Linux und Windows), sind dort
auch Vet-ABC/Reflovet und LDT an, weil die Beispiele Laborwerte enthalten. Bei der
Docker-Installation laufen die Migrationen nicht von selbst (Migrationstool unter
*Stammdaten → Verwaltung*), bis dahin gilt überall *automatisch*.

**Empfehlung:** Nach der Installation die Liste mit der Praxis durchgehen und einschalten,
was sie nutzt. Der Schalter blendet nur aus: Abgeschaltete Module verlieren keine Daten,
und ihre Seiten bleiben über die Adresse erreichbar. Technische Details:
[ARCHITEKTUR.md](ARCHITEKTUR.md#erweiterungsmodule).

## Härtung und Sicherung

Beschrieben für den Docker-Betrieb. Neue Server sollten direkt mit eingeschränkter Datenbank-Rolle starten: vor dem
ersten `./install-linux.sh` bzw. `docker compose up -d` in der `.env` `VS_DB_USER=vs_app` und
`VS_DB_PASSWORD=<openssl rand -hex 16>` setzen. Bestehende Server werden mit den Skripten in
[integrationen/haertung/](integrationen/haertung/README.md) umgestellt (Bestand prüfen, sichern, umstellen, Abnahme,
Rückweg); dort stehen auch nächtliche Sicherung, Wiederherstellung und die optionale HTTPS-Einrichtung (Caddy).
Nach einem `git pull` müssen Web- und PHP-Container neu **erzeugt** werden, siehe [Bedienung](#bedienung).
