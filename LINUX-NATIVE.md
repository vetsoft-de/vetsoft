# Vetsoft Office unter Linux ausprobieren (ohne Docker)

Ein Installationstest mit Ubuntu 26.04 im Incus-Systemcontainer ist in
[docs/linux-native-incus-test.md](docs/linux-native-incus-test.md) dokumentiert.

Schlankes Setup **ohne Docker**: ein einziges Bash-Skript installiert
fehlende Pakete über `apt` (nginx, PHP-FPM, PostgreSQL, Composer,
Node.js), legt die Beispieldatenbank an, startet die Anwendung und
nennt am Ende die Adresse zum Aufrufen. nginx + php-fpm laufen dabei
mit eigener Config unter `linux-runtime/` (keine System-weite nginx-/
php-fpm-Konfiguration wird angefasst), aber als aktivierte systemd-
Units, genau wie PostgreSQL auch — dieselbe Server-Architektur wie die
Docker-Installation (Anfragen werden parallel statt nacheinander
bearbeitet), zusätzlich überstehen alle drei Dienste einen Reboot und
starten bei einem Absturz automatisch neu.

Die Alternative für Rechner, auf denen kein Docker laufen soll. Für
den Praxisbetrieb empfohlen ist die Docker-Installation
([INSTALL.md](INSTALL.md#docker-unter-linux-empfohlen)): Härtung,
Sicherung, HTTPS und Updates sind dafür ausführlich beschrieben, und
am System selbst wird nichts installiert.

## Voraussetzungen

- Debian/Ubuntu (oder ein Derivat mit `apt-get`)
- Internetverbindung (fehlende Pakete werden per `apt` nachinstalliert)
- `sudo`-Rechte für die Paketinstallation, PostgreSQL und die
  systemd-Units (siehe unten) — das Skript selbst darf aber **nicht**
  als root gestartet werden, es fragt gezielt per `sudo` nach, wo
  nötig. Auf Debian-Minimalinstallationen ist `sudo` nicht immer
  vorinstalliert, das Skript prüft das und sagt dann, wie nachrüsten.

## Loslegen

Repo per `git clone` in ein beliebiges Verzeichnis herunterladen, das
man sich selbst aussuchen kann (z. B. das eigene Home-Verzeichnis) —
`git clone` legt darin automatisch einen neuen Unterordner mit der
Anwendung an. Im Terminal in genau diesen Ordner wechseln (`cd
vetsoft`), dann:

```bash
./setup-linux-native.sh
```

Beim ersten Lauf dauert das einige Minuten (Paketinstallation,
Datenbankaufbau). Danach erscheint die Adresse:

```
http://127.0.0.1:8080/home/login_form.php

Anmeldung: vetsoft / vetsoft
```

## Bedienung

| Aufgabe | Befehl |
|---|---|
| Starten (und beim ersten Mal einrichten) | `./setup-linux-native.sh` |
| Beenden | `./setup-linux-native.sh --stop` |
| Beispieldaten zurücksetzen | `./setup-linux-native.sh --reset` |
| Anderer Web-Port | `./setup-linux-native.sh --port 8090` |
| Alles wieder rückgängig machen | `./setup-linux-native.sh --uninstall` |

Ein erneuter Lauf richtet nichts doppelt ein — bereits installierte
Pakete und die vorhandene Datenbank bleiben unangetastet, es wird nur
gestartet.

## Rückgängig machen

`--uninstall` entfernt **präzise nur das, was dieses Skript selbst
hinzugefügt hat** — nachvollziehbar in `linux-runtime/install-state.sh`,
die bei jedem Schritt mitgeschrieben wird:

- per `apt` installierte Pakete — nicht nur die direkt angeforderten
  (`postgresql`, `php-pgsql`, …), sondern auch alle dabei neu
  mitinstallierten Abhängigkeiten (z. B. `postgresql-18`), ermittelt per
  Vorher/Nachher-Vergleich der Paketliste
- Rolle/Datenbank `vetsoft` in PostgreSQL
- `vs/vendor/`, `vs/node_modules/`
- `vs/vs_office_inc/config.inc.php`, falls von diesem Skript angelegt
- die systemd-Units `vetsoft-php-fpm.service`/`vetsoft-nginx.service`
  (gestoppt, deaktiviert, aus `/etc/systemd/system/` entfernt)
- der PostgreSQL-Dienst wird gestoppt, falls er vorher inaktiv war

War schon vor dem ersten Lauf eine `vs/vs_lib/vs_db_objects_inc.php`
vorhanden (z. B. vom Docker-Setup), wird sie vor dem ersten Überschreiben
gesichert und bei `--uninstall` auf genau diesen Inhalt zurückgesetzt —
nicht einfach gelöscht. Alles, was schon vorher auf dem Rechner
installiert war, bleibt in jedem Fall unangetastet.


**Pakete bleiben nach `--uninstall` stehen?** Ist ein Setup-Lauf vor dem
Speichern von `install-state.sh` abgebrochen (z. B. „Keine Berechtigung“),
kennt `--uninstall` die installierten Pakete nicht. Dann hilft
`./uninstall-linux-native-pakete.sh` (vorher `--dry-run` zum Ansehen): Es
liest die Pakete aus dem apt-Verlauf (`/var/log/apt/history.log*`) und
entfernt nur solche, die keine andere Software (z. B. Docker) braucht.
Grundsystem-Pakete bleiben ebenfalls stehen.

## Wo liegt was

PostgreSQL läuft als normaler **System-Dienst** (so wie `apt` ihn
einrichtet). nginx und php-fpm laufen mit eigener Config unter
`linux-runtime/` (keine System-weite nginx-/php-fpm-Konfiguration wird
angefasst), aber ebenfalls als echte, aktivierte systemd-Units
(`vetsoft-php-fpm.service`, `vetsoft-nginx.service` unter
`/etc/systemd/system/`) — deshalb `sudo`-Rechte auch für diesen Schritt
nötig. `--stop` beendet nginx + php-fpm (per `systemctl stop`),
PostgreSQL bleibt als Systemdienst laufen. Reboot oder Absturz? Beide
Units starten von selbst wieder (`Restart=on-failure`, `systemctl
enable`) — kein manuelles erneutes Ausführen des Skripts nötig.
Status/Logs direkt über systemd: `systemctl status vetsoft-nginx` bzw.
`journalctl -u vetsoft-php-fpm`.

Angelegt werden dabei:
- Rolle/Datenbank `vetsoft` im lokalen PostgreSQL
- `vs/vs_office_inc/config.inc.php` (nur, falls noch nicht vorhanden)
- `vs/vs_lib/vs_db_objects_inc.php` (bei jedem Lauf neu geschrieben)
- `linux-runtime/nginx.conf`, `linux-runtime/php-fpm.conf` (bei jedem
  Lauf neu geschrieben) sowie `linux-runtime/logs/` — Protokolle von
  nginx und php-fpm

## Grenzen dieses Setups

- **Nur die Lernversion, mit spürbaren Folgen.** "demo" und "neu" zeigen
  auf dieselbe (bereits befüllte) Datenbank. Dadurch erkennt
  `welcome.php` beim ersten Aufruf sofort Benutzer in der "neu"-Datenbank
  und setzt die Sitzung automatisch auf `neu` statt `demo` — der
  Auswahlbildschirm "Beispieldaten lernen / Neue Praxis einrichten"
  erscheint gar nicht erst, man landet direkt im Login. Das
  Lernversions-Banner selbst erscheint trotzdem korrekt (es hängt an
  einem Datenbank-Flag, nicht an der Session). Was aber nicht
  funktioniert: der Menüpunkt zeigt "Lernversion aufrufen" statt "Eigene
  Praxis einrichten", und **"Beispieldaten zurücksetzen" im
  Admin-Bereich funktioniert nicht** (die Funktion prüft explizit auf
  `vs_active_db === 'demo'`) — stattdessen
  `./setup-linux-native.sh --reset` verwenden.
- **TSE/Fiskaly ist inaktiv**, solange keine `.env` mit
  `FISKALY_API_KEY`/`FISKALY_API_SECRET` im Projektordner liegt.
- Nutzt Port **5432** für PostgreSQL und **8080** für den Webserver
  (änderbar mit `--port`) — kollidiert das mit einer bereits laufenden
  Docker-Installation dieses Projekts auf demselben Rechner, zuerst
  `docker compose down` oder einen anderen `--port` wählen.

## Wenn etwas nicht klappt

Logs:
```
linux-runtime/logs/php-error.log      Fehler aus der Anwendung
linux-runtime/logs/php-fpm-error.log  php-fpm selbst (Startprobleme)
linux-runtime/logs/nginx-error.log    nginx (Startprobleme, 502 etc.)
linux-runtime/logs/nginx-access.log   Zugriffe
```

**PostgreSQL-Version zu alt.** `vs/beispiele.dmp` benötigt PostgreSQL
>= 18. Ubuntu 24.04 und älter sowie Debian bringen per `apt` oft eine
ältere Version mit — dann das offizielle PGDG-Repository einbinden:
Ubuntu <https://www.postgresql.org/download/linux/ubuntu/>,
Debian <https://www.postgresql.org/download/linux/debian/>.

**"sudo: command not found".** Auf Debian (v.a. Minimal-/Server-
Installationen) ist `sudo` nicht immer vorinstalliert. Einmalig als
root: `apt-get install sudo && usermod -aG sudo $USER`, danach neu
einloggen und das Skript erneut ausführen.

**"Keine Berechtigung" / "darf im Programmverzeichnis nicht schreiben".**
Das Programmverzeichnis gehört root (z.B. per `sudo git clone` nach
`/opt` angelegt, oder ein früherer Lauf erfolgte als root). Einmalig
`sudo chown -R $USER: /pfad/zum/checkout` ausführen und das Skript
danach erneut als normaler Benutzer starten.

**"Port ist bereits belegt".** Anderen Port wählen:
`./setup-linux-native.sh --port 8090`.

**Anwendung nach einem Reboot nicht erreichbar.** Sollte nicht mehr
vorkommen (systemd startet beide Units automatisch) - falls doch:
`systemctl status vetsoft-nginx vetsoft-php-fpm` prüfen, im Zweifel
`./setup-linux-native.sh` erneut ausführen (richtet nichts doppelt ein,
schreibt nur die Configs/Units neu und startet neu).
