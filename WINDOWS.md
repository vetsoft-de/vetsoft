# Vetsoft Office unter Windows ausprobieren

Leichtgewichtiges Setup **ohne Docker und ohne WSL**: ein einziges
PowerShell-Skript lädt PHP, PostgreSQL und nginx als portable
Programmpakete in einen Unterordner, richtet die Beispieldatenbank ein,
startet die Anwendung hinter nginx und nennt am Ende die Adresse zum
Aufrufen.

Das Setup wurde auf echtem Windows erprobt. Die dabei gefundenen
Stolpersteine (VCRUNTIME140, verwaiste `postmaster.pid`, Output-
Buffering, nginx-Arbeitsverzeichnis) sind im Skript behandelt und unten
unter "Wenn etwas nicht klappt" dokumentiert. Eine aktuelle Abnahme auf
Windows 11 Home und Pro liegt für jeden Projektstand nicht automatisch
vor; die noch nötigen Prüfschritte stehen am Ende dieses Dokuments.

Gedacht zum Ausprobieren und für einen einzelnen Windows-Rechner.
Für den Praxisbetrieb empfohlen ist Docker, am besten auf einem
kleinen Linux-Server, alternativ unter Windows über WSL2 (siehe
[INSTALL.md](INSTALL.md#docker-unter-windows-wsl2)).

## Voraussetzungen

- Windows 10 oder 11
- Internetverbindung (beim ersten Lauf werden ca. 400 MB geladen)
- Microsoft Visual C++ Redistributable (x64), falls PostgreSQL bei
  `initdb` oder beim Start Schwierigkeiten meldet:
  https://aka.ms/vs/17/release/vc_redist.x64.exe
- **Keine** Administratorrechte nötig — im Gegenteil: das Skript
  verweigert bewusst den Start als Administrator, weil PostgreSQL sich
  weigert, seine Datenbank unter einem Administrator-Konto anzulegen.

## Loslegen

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

Beim ersten Lauf dauert das einige Minuten (Downloads, Datenbankaufbau).
Danach erscheint die Adresse, und der Browser öffnet sich automatisch:

```
http://127.0.0.1:8080/home/login_form.php

Anmeldung: vetsoft / vetsoft
```

Falls PowerShell die Ausführung blockiert ("Die Datei kann nicht geladen
werden, da die Ausführung von Skripts auf diesem System deaktiviert
ist"), einmalig für dieses Fenster erlauben:

```powershell
Set-ExecutionPolicy -Scope Process -ExecutionPolicy Bypass
```

Wer sämtliche Skripte für das eigene Windows-Benutzerkonto ohne
Einzelauswahl ausführen möchte, kann die Prüfungen dauerhaft
deaktivieren:

```powershell
Set-ExecutionPolicy Bypass -Scope CurrentUser -Force
```

Das gilt nur für den aktuellen Benutzer. Die eingeschränkte Einstellung
`-Scope Process` reicht für einen einzelnen Aufruf aus und ist
sicherer, wenn dies gewünscht wird.

## Bedienung

| Aufgabe | Befehl |
|---|---|
| Starten (und beim ersten Mal einrichten) | `.\setup-windows.ps1` |
| Beenden | `.\setup-windows.ps1 -Stop` |
| Beispieldaten zurücksetzen | `.\setup-windows.ps1 -Reset` |
| Anderer Web-Port | `.\setup-windows.ps1 -Port 8090` |
| Ohne automatischen Browserstart | `.\setup-windows.ps1 -NoBrowser` |
| Alles wieder rückgängig machen | `.\setup-windows.ps1 -Clean` |

Ein erneuter Lauf richtet nichts doppelt ein — bereits Geladenes und die
vorhandene Datenbank bleiben unangetastet, es wird nur gestartet.
`-Reset` löscht dagegen den lokalen PostgreSQL-Datenbankordner
`windows-runtime\pgdata` und baut die Beispieldatenbank neu auf. Dabei
gehen alle Änderungen in dieser lokalen Datenbank verloren. Vorher
wichtige Daten außerhalb von `windows-runtime` sichern.

`-Clean` entfernt `windows-runtime\` sowie `vs\vendor\`/`vs\node_modules\`
und setzt `vs\vs_lib\vs_db_objects_inc.php` zurück — fragt vorher nach
(außer mit `-Force`) und zeigt an, was gelöscht wird. Mit
`-KeepDownloads` bleiben die bereits geladenen ZIPs erhalten (spart beim
nächsten Mal den Download von PHP/PostgreSQL/Node). Eine eigens
angepasste `config.inc.php` bleibt unangetastet, `.env` ebenfalls.

## Autostart nach einem Neustart

PostgreSQL, php-cgi und nginx laufen alle als einfache Prozesse, nicht
als Windows-Dienst (das würde für die Einrichtung Administratorrechte
brauchen — widerspricht der bewussten "nie als Administrator"-Regel
oben). Damit ein Neustart des Rechners die Anwendung trotzdem nicht
lahmlegt, richtet jeder erfolgreiche Lauf automatisch einen
**Scheduled Task** ein (`VetsoftOfficeAutoStart`, sichtbar in der
Windows-Aufgabenplanung), der `setup-windows.ps1` erneut aufruft,
sobald sich dieser Benutzer anmeldet — ganz ohne UAC-Abfrage.

Das deckt den normalen Praxis-Alltag ab (Rechner startet neu, morgens
meldet sich jemand an), aber **nicht** einen komplett unbeaufsichtigten
Neustart ganz ohne Login — dafür bräuchte es einen "Beim Systemstart"-
Trigger unter einem verwalteten Konto, was wieder Administratorrechte
voraussetzt. `-Clean` entfernt den Task wieder; `-Stop` lässt ihn
bestehen (die Anwendung startet dann beim nächsten Login erneut, auch
ohne Reboot — das ist beabsichtigt, kein Bug).

Für eine vollständige Neueinrichtung mit Protokoll (z.B. zur Fehlersuche
oder um den Ablauf an den Support zu schicken):

```powershell
.\setup-windows.ps1 -Clean *>&1 | Tee-Object -FilePath .\setup-log.txt
```

Das schreibt die komplette Ausgabe zusätzlich nach `setup-log.txt`.

## Wo liegt was

Alles Heruntergeladene und die Datenbank liegen im Ordner
`windows-runtime\`:

```
windows-runtime\
  downloads\   heruntergeladene Programmpakete (Zwischenspeicher)
  php\         PHP samt php.ini (inkl. php-cgi.exe)
  pgsql\       PostgreSQL-Programme
  pgdata\      die Datenbank selbst
  node\        Node.js (nur für die Frontend-Bibliotheken)
  nginx\       nginx samt der vom Setup erzeugten nginx.conf
  logs\        Protokolle von nginx, PHP und PostgreSQL
```

nginx läuft zusammen mit mehreren `php-cgi.exe`-Prozessen (Standard: 4,
Ports ab 9200) statt eines einzelnen PHP-Webservers — dieselbe
Server-Architektur wie die Docker-Installation, Anfragen werden also
parallel statt nacheinander bearbeitet. PHP-FPM gibt es für Windows
nicht, deshalb dieser Weg statt des unter Linux genutzten php-fpm.

Der Ordner darf jederzeit gelöscht werden — dann richtet das Skript beim
nächsten Lauf alles neu ein. Er ist von der Versionsverwaltung
ausgenommen.

Angepasst werden außerdem zwei Dateien im Projekt selbst:
`vs\vs_office_inc\config.inc.php` (nur angelegt, falls noch nicht
vorhanden) und `vs\vs_lib\vs_db_objects_inc.php` (bei jedem Lauf neu
geschrieben, damit Datenbankadresse und Port stimmen).

## Grenzen dieses Setups

Bewusst schlank gehalten — dadurch fehlt einiges, was die
Docker-Installation (siehe [INSTALL.md](INSTALL.md)) mitbringt:

- **Trotz nginx nur für kleine Praxen gedacht, nicht als vollwertiger
  Produktivbetrieb.** Anfragen werden zwar jetzt parallel bearbeitet
  (4 `php-cgi.exe`-Prozesse hinter nginx), aber ohne die Betriebshärtung
  einer echten Server-Installation (kein automatischer Neustart
  abgestürzter PHP-Prozesse, keine Log-Rotation, keine Firewall-Regeln).
  Für "mal ansehen/ausprobieren" und kleinere Testläufe passt das gut.
- **Nur die Lernversion.** Es wird ausschließlich die Datenbank mit den
  Beispieldaten eingerichtet. Der Umschalter zwischen Lernversion und
  eigener Praxis-Datenbank steht deshalb zwar im Menü, führt aber auf
  dieselben Daten.
- **"Beispieldaten zurücksetzen" im Admin-Bereich** rief bisher (beim
  eingebauten PHP-Webserver) die Anwendung intern selbst auf, was der
  einzelne Prozess nicht gleichzeitig bedienen konnte, und funktionierte
  deshalb nicht. Mit dem Prozesspool sollte das jetzt eigentlich gehen
  (ein anderer php-cgi-Prozess kann den Selbstaufruf annehmen) - noch
  nicht verifiziert, im Zweifel weiterhin stattdessen
  `.\setup-windows.ps1 -Reset` verwenden.
- **Server herunterfahren/neu starten** aus dem Admin-Bereich ist ohne
  Funktion (setzt Linux voraus).
- **TSE/Fiskaly ist standardmäßig aus** (keine `tse_id`/`client_id` in
  den Beispieldaten) — Zahlungen werden dann ohne Kassensicherung
  autark gebucht, das Buchen selbst ist davon nicht betroffen. Wer TSE
  nutzen will: `.env` mit `FISKALY_API_KEY`/`FISKALY_API_SECRET` anlegen,
  das Skript übernimmt die Werte automatisch, und eine eigene TSS wird
  über `vs/fisk_cli_v2/setup_new_tss.php` eingerichtet. Ist TSE aktiv,
  geht beim Buchen eine Anfrage an die Fiskaly-Cloud ohne zeitliche
  Obergrenze raus - hängt die, blockiert das einen der 4
  php-cgi-Prozesse, nicht mehr die komplette Anwendung wie beim früheren
  einzelnen PHP-Webserver, aber bei mehreren gleichzeitig hängenden
  Zahlungen wird der Pool trotzdem eng.

## Wenn etwas nicht klappt

Zuerst die Protokolle ansehen:

```
windows-runtime\logs\php-error.log        Fehler aus der Anwendung
windows-runtime\logs\nginx-error.log      nginx (Startprobleme, 502 etc.)
windows-runtime\logs\nginx-access.log     Zugriffe
windows-runtime\logs\php-cgi-*.err.log    php-cgi-Prozesse (Startprobleme)
windows-runtime\logs\postgres.log         Datenbank
```

**Ein Download schlägt fehl (404).** Die im Skript hinterlegten
Versionen sind inzwischen abgelöst worden. Die Fehlermeldung nennt die
Seite mit den aktuellen Paketen; die neue Adresse oben in
`setup-windows.ps1` bei `$PhpZipUrl`, `$PgZipUrl`, `$NodeZipUrl` bzw.
`$NginxZipUrl` eintragen. Bei PostgreSQL muss es **Version 18 oder
neuer** sein, sonst lässt sich `vs\beispiele.dmp` nicht einlesen.

**"nginx-Konfiguration ungültig" oder "Nur X von 4 php-cgi-Prozessen
laufen".** Logs prüfen (`nginx-error.log`, `php-cgi-*.err.log`) - meist
ein bereits belegter Port aus den vorherigen `-Stop` nicht sauber
beendet. `.\setup-windows.ps1 -Stop` und danach neu starten.

**"Port ist bereits belegt".** Anderen Port wählen, z. B.
`.\setup-windows.ps1 -Port 8090`.

**Die Seite bleibt weiß oder zeigt einen Datenbankfehler.** Meist läuft
PostgreSQL nicht — `windows-runtime\logs\postgres.log` prüfen, im Zweifel
`.\setup-windows.ps1 -Stop` und danach neu starten.

**`initdb` schlägt fehl oder PostgreSQL meldet eine fehlende
Visual-C++-Runtime.** Microsoft Visual C++ Redistributable für x64
vorab installieren:
https://aka.ms/vs/17/release/vc_redist.x64.exe
Danach `.\setup-windows.ps1` erneut ausführen.

**"PostgreSQL hat sich sofort wieder beendet" mit `lock file "postmaster.pid"
already exists` im Log.** Ein vorheriger Lauf ist nach dem PostgreSQL-Start
abgebrochen (z. B. wegen des VCRUNTIME140-Fehlers oben), PostgreSQL blieb
dadurch verwaist im Hintergrund stehen oder hat eine `postmaster.pid`
hinterlassen, die auf einen längst nicht mehr laufenden Prozess zeigt. Das
Skript räumt das inzwischen selbst auf (Aufräum-Trap bei jedem Abbruch +
Karteileichen-Prüfung vor dem PostgreSQL-Start) — einfach erneut starten.
Bleibt der Fehler trotzdem bestehen, hilft manuell:

```powershell
.\setup-windows.ps1 -Stop
# falls das nichts findet: windows-runtime\pgdata\postmaster.pid loeschen
.\setup-windows.ps1
```

**"composer install ist fehlgeschlagen" mit `PHP Warning: 'VCRUNTIME140.dll'
... is not compatible with this PHP build`.** Die installierte Visual-C++-
Runtime ist älter als das, was der PHP-8.4-Build von windows.php.net
mitbringt. Aktuelles Visual C++ Redistributable installieren:
https://aka.ms/vs/17/release/vc_redist.x64.exe, danach `.\setup-windows.ps1`
erneut starten — PHP/PostgreSQL/nginx sind schon eingerichtet und werden
übersprungen, Composer setzt genau dort wieder an.

**Weiße/leere Seite direkt nach dem Login** (PostgreSQL läuft, `psql`
antwortet) mit `PHP Warning: Cannot modify header information - headers
already sent by (output started at ... bs_visual_objects.php:...) in
home/login_form.php` in `php-error.log`. Die Anwendung gibt beim Login erst
Seiten-HTML aus und leitet danach per `header("Location: ...")` weiter -
das braucht Output-Buffering (`output_buffering`), das die selbst erzeugte
`php.ini` bislang nicht setzte (die Docker-Installation setzt es in
`docker-compose\config\php.ini`, PHPs eigene `php.ini-production` ebenso -
beides an dieser eigenen `php.ini` bislang vorbeigegangen). Seit
`output_buffering = 8192` in der von `setup-windows.ps1` erzeugten
`php.ini` steht, passiert das bei einer neuen Installation nicht mehr. Bei
einer bereits bestehenden `windows-runtime\php\php.ini` (vor diesem Fix
erzeugt) einmalig:

```powershell
Remove-Item .\windows-runtime\php\php.ini
.\setup-windows.ps1
```

## Prüfkatalog Windows 11

Für eine Abnahme auf Windows 11 Home und Pro jeweils mit einem normalen
Benutzerkonto (nicht „Als Administrator ausführen“) prüfen. Die ZIP-Datei
von GitHub in einen neuen, beschreibbaren Ordner entpacken; kein Git und
keine vorinstallierten PHP-, PostgreSQL- oder Node-Werkzeuge voraussetzen.

1. Doppelklick auf `setup-windows.ps1` dokumentieren: PowerShell kann das
   Skriptfenster je nach Windows-Einstellung sofort schließen. Als
   unterstützten Einsteigerweg danach die hier beschriebene PowerShell-
   Eingabe testen; bei Ausführungsrichtlinien-Sperre nur für dieses Fenster
   `Set-ExecutionPolicy -Scope Process -ExecutionPolicy Bypass` setzen.
2. `.\setup-windows.ps1 -NoBrowser` ausführen und Downloads, PostgreSQL-
   Initialisierung, Beispieldaten, Migrationen, Composer, npm, vier
   `php-cgi`-Prozesse, nginx-Konfiguration und HTTP-Gegenprobe protokollieren.
3. `http://127.0.0.1:8080/home/login_form.php` öffnen und mit
   `vetsoft` / `vetsoft` anmelden; Startseite und eine Karteikarte aufrufen.
4. Skript erneut ausführen und prüfen, dass Laufzeitdateien und Datenbank
   erhalten bleiben; danach `-Stop` und Neustart ausführen.
5. Den Autostart-Task in der Aufgabenplanung kontrollieren, Windows neu
   starten, als derselbe Benutzer anmelden und die URL erneut öffnen.
6. Einen belegten Web-Port simulieren und prüfen, dass die Fehlermeldung
   `-Port 8090` anbietet. Zusätzlich `-Reset` nur nach separater Sicherung
   einer wegwerfbaren Testdatenbank prüfen.

Auf dem Linux-Arbeitsplatz dieser Dokumentationsänderung waren QEMU und
`qemu-img` vorhanden, aber weder `/dev/kvm`, ein Windows-Installations-ISO
noch PowerShell (`pwsh`) oder Wine. Damit ließ sich die Windows-VM hier
nicht sinnvoll installieren oder `setup-windows.ps1` ausführen. Die obige
Matrix ist daher ein reproduzierbarer Abnahmeplan, kein behauptetes
Testergebnis; die Home-/Pro-Abnahme bleibt offen.
