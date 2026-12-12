# Installation

Standardweg für alle: das jeweilige `setup-*`-Skript. Ein einziger
Aufruf, keine Vorkenntnisse, keine Administratorrechte nötig — richtet
alles selbst ein (Datenbank, Webserver, Abhängigkeiten) und startet die
Anwendung. Das gilt fürs erste Ansehen genauso wie für den laufenden
Betrieb in einer Praxis; Docker ist eine alternative Installationsmethode
(siehe unten).

**Linux:** installiert fehlende Pakete über `apt` (nginx, PHP-FPM,
PostgreSQL, Composer, Node.js).

Im Terminal zuerst in ein beliebiges Verzeichnis wechseln, in dem die
Anwendung liegen soll — das kann jeder Ordner sein, den man selbst
wählt (z. B. das eigene Home-Verzeichnis, in das man beim Öffnen eines
Terminals ohnehin meist schon startet, oder ein extra angelegter
Ordner wie `~/Programme`). `git clone` legt darin automatisch einen
neuen Unterordner `vetsoft` mit der Anwendung an:

```bash
git clone https://github.com/vetsoft-de/vetsoft.git
cd vetsoft
./setup-linux-native.sh
```

Details und wie man alles wieder rückgängig macht:
[LINUX-NATIVE.md](LINUX-NATIVE.md).

**Windows:** lädt PHP/PostgreSQL/nginx/Node als portable ZIPs, keine
Administratorrechte nötig. Auf echtem Windows verifiziert.

Das Repo als ZIP herunterladen und in ein beliebiges Verzeichnis
entpacken, das man sich selbst aussuchen kann (z. B. der eigene
Desktop oder „Eigene Dokumente“) — dort entsteht ein neuer Ordner mit
der Anwendung. Danach in genau diesem Ordner ein PowerShell-Fenster
öffnen: im Windows-Explorer mit gedrückter Umschalttaste in den Ordner
rechtsklicken → „PowerShell-Fenster hier öffnen“ (oder in die
Adresszeile oben `powershell` eintippen und Enter drücken). Darin:

```powershell
.\setup-windows.ps1
```

Details und wie man alles wieder rückgängig macht: [WINDOWS.md](WINDOWS.md).

Ohne Git geht es auch: [aktuellen Stand als ZIP herunterladen](https://github.com/vetsoft-de/vetsoft/archive/refs/heads/main.zip)
(oder auf der Projektseite <https://github.com/vetsoft-de/vetsoft> über
„Code → Download ZIP“). Entpacken, dann wie oben `./setup-linux-native.sh`
bzw. `.\setup-windows.ps1` darin ausführen.

Beide Skripte sind idempotent (ein erneuter Lauf richtet nichts doppelt
ein) und bringen eigene Befehle zum Beenden, Zurücksetzen der
Beispieldaten und vollständigen Rückgängigmachen mit — siehe die
jeweilige Detail-Doku.

## Alternative Installationsmethode: Docker

Wer lieber containerisiert installiert, statt lokal PHP/Postgres/nginx
zu betreiben (z. B. Entwickler, aber auch jeder andere, der mit Docker
vertraut ist). Beschrieben wird hier nur **Docker unter Linux** — das
ist der Weg, den auch Server-Deployments nutzen und der ohne Umwege
funktioniert.

Voraussetzungen: Docker Engine + Compose-Plugin (`docker compose version`
sollte funktionieren) — Installationsanleitung je nach Distribution:
[docs.docker.com/engine/install](https://docs.docker.com/engine/install/).
Der eigene Benutzer muss in der Gruppe `docker` sein, sonst kommt
"permission denied while trying to connect to the docker API":
`sudo usermod -aG docker $USER`, danach ab- und wieder anmelden.
Weder Node.js/npm noch PHP/Composer müssen lokal installiert sein —
beides läuft über eigene Container (`node-assets` bzw. `php-fpm-praxis`).

```bash
git clone https://github.com/vetsoft-de/vetsoft.git
cd vetsoft
./install-linux.sh
```

`install-linux.sh` führt alle Schritte in einem Rutsch aus (Prüfen der
Voraussetzungen, `.env`/Config-Dateien aus den Vorlagen anlegen,
`docker compose up -d --build`, `composer install`) und ist idempotent
— ein erneuter Lauf überschreibt keine bereits vorhandene `.env` oder
Config. Wer die Schritte einzeln nachvollziehen will, findet sie im
Skript selbst.

`docker compose up` startet dabei zuerst den `node-assets`-Container
(offizielles `node`-Image), der `npm ci` im gemounteten `vs/`-Verzeichnis
ausführt und danach beendet wird — `web-praxis` (nginx) wartet auf dessen
erfolgreichen Abschluss, bevor es startet. Ist `vs/node_modules` bereits
vorhanden, wird `npm ci` übersprungen, um nicht bei jedem Start neu zu
installieren. Um Frontend-Abhängigkeiten nach einer Änderung an
`package.json`/`package-lock.json` neu zu installieren:

```bash
rm -rf vs/node_modules
docker compose up -d node-assets
```

Danach: [http://localhost:8080/home/login_form.php](http://localhost:8080/home/login_form.php),
Login `vetsoft` / `vetsoft` (Demo-Daten, siehe `vs/beispiele.dmp`).

Ist Port 8080 auf dem Zielrechner schon belegt, in `.env`
`WEB_PRAXIS_PORT=<anderer-port>` setzen (siehe `.env.example`) und
`web-praxis` neu starten.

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

Docker geht unter Windows ebenfalls (über WSL2 + `install-wsl.sh`, analog
zum Linux-Weg oben) — das ist aber nur für Entwickler gedacht, die mit
WSL2/Docker Desktop bereits vertraut sind. Für alle anderen ist
`setup-windows.ps1` (siehe oben) der richtige Weg, auch für den
produktiven Praxisbetrieb.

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

Neue Server sollten direkt mit eingeschränkter Datenbank-Rolle starten: vor dem ersten `docker compose up -d` in der `.env`
`VS_DB_USER=vs_app` und `VS_DB_PASSWORD=<openssl rand -hex 16>` setzen. Bestehende Server werden mit den Skripten in
[integrationen/haertung/](integrationen/haertung/README.md) umgestellt (Bestand prüfen, sichern, umstellen, Abnahme,
Rückweg); dort stehen auch nächtliche Sicherung, Wiederherstellung und die optionale HTTPS-Einrichtung (Caddy).
Nach einem `git pull` müssen Web- und PHP-Container neu **erzeugt** werden
(`docker compose up -d --force-recreate --no-deps web-praxis php-fpm-praxis`), ein bloßes Neuladen genügt bei den als
einzelne Dateien eingebundenen nginx-Konfigurationen nicht.
