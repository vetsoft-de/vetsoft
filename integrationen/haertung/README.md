# Härtung eines VetSoft-Servers (`integrationen/haertung/`)

Gebündelt, was nach dem Review vom 19.11.2026 am Server und am Code gehärtet wurde – und wie ein **bestehender
Kundenserver** darauf umgestellt wird. Neue Server bekommen alles automatisch (Docker-Erstinstallation legt Schema und
Rolle selbst an, siehe Abschnitt „Neuinstallation“).

## Was sich ändert

| Bereich | Vorher | Nachher | Wirkt durch |
|---|---|---|---|
| Patientendaten per URL | `/vsdata/…`, `/int_data/…`, Röntgen-Export, `vendor/`, `composer.json` ohne Login abrufbar | gesperrt (403); Auslieferung nur über die angemeldeten APIs | `default.conf` (nginx-Container neu erzeugen) |
| Sitzungen | Cookie ohne HttpOnly/SameSite, Klartext-Passwort in der Session | HttpOnly, SameSite=Lax, Secure hinter HTTPS, Strict Mode, neue Session-ID beim Login, nur ein Hash in der Session | Code (`vs_lib/session_init.php`) |
| Passwort-Raten | unbegrenzt | dateibasierte Sperre je Benutzer und Adresse (`vs_lib/login_throttle.php`) | Code |
| Cross-Site-Anfragen | keine Prüfung | Origin-/Sec-Fetch-Site-Prüfung in allen JSON-APIs | Code (`api_common.php`) |
| Browser-Header | keine | X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy, CSP, kein `X-Powered-By`/Server-Version | `default.conf`, `my_nginx.conf` |
| Datenbank-Zugriff | App verbindet als Superuser `postgres` (Passwort `postgres`), alles in `public` | App verbindet als `vs_app` (kein Superuser), alles im Schema `vetsoft`, `public` leer, PUBLIC darf nicht verbinden | `db-umbau.sh` |
| Request-Variablen | `extract($_REQUEST)` konnte interne Variablen überschreiben | Eingabe-IDs werden normalisiert (`vs_lib/request_guard.php`) | Code |
| SQL | Teile mit zusammengesetzten Strings | geprüft; Rest ist per Test „eingefroren“ (`tests/test_sql_ratchet.py`: neue unsichere Stellen schlagen fehl) | Code + Test |
| Abhängigkeiten | Guzzle/Symfony mit bekannten Lücken, `pdfparser: *` | gepatchte Versionen, Pakete gepinnt (`composer.lock`) | `composer install` |
| Sicherung | keine | `backup.sh` (DB + Dateien + Konfiguration, Prüfsummen, Rotation), `restore.sh`, nächtlich per Cron | `backup-cron.sh` |
| HTTPS | nur HTTP | optional per Caddy-Overlay | `docker-compose.tls.yml` |

## Kundenserver umstellen (Docker-Betrieb)

Dauer: 15–30 Minuten, davon eine **kurze Betriebspause** (Sekunden bis wenige Minuten, je nach Größe der Datenbank) beim
Umbau der Datenbank. Am besten außerhalb der Sprechzeiten. In einem echten Terminal (SSH/Konsole) im Repo-Ordner des Servers.
Nichts davon löscht Daten: Die alten Datenbanken bleiben als `<name>_backup_<Datum>` erhalten.

**Schritt 0 – Code aktualisieren**

```bash
cd ~/AI26                                  # Repo-Ordner des Servers
git status --short                         # darf nichts Wichtiges Ungesichertes zeigen
git fetch && git checkout haertung-2026-11 # bzw. nach dem Merge: git pull auf main
```

**Schritt 1 – Bestand prüfen** (ändert nichts)

```bash
bash integrationen/haertung/1-bestand-pruefen.sh
```

Zeigt, was schon gehärtet ist und was noch fehlt („Noch nötig: …“). Fehlt Docker (Installation ohne Docker), siehe
Abschnitt „Ohne Docker“.

**Schritt 2 – Sichern und die Sicherung prüfen**

```bash
bash integrationen/haertung/2-sichern.sh                    # nach ~/vetsoft-backups
bash integrationen/haertung/2-sichern.sh --ziel /mnt/nas    # besser: anderes Medium
```

Sichert beide Datenbanken, `vs/vsdata` und die Konfiguration, schreibt Prüfsummen und spielt jeden Dump probeweise in eine
Wegwerf-Datenbank zurück. Erst danach ist Schritt 3 freigeschaltet (Sicherung darf nicht älter als 24 Stunden sein).
Wurde ein anderes Ziel gewählt: `VS_BACKUP_DIR=/mnt/nas bash integrationen/haertung/3-umstellen.sh …` bzw. `--backup-dir`.

**Schritt 3 – Umstellen**

```bash
bash integrationen/haertung/3-umstellen.sh --trocken        # Plan ansehen
bash integrationen/haertung/3-umstellen.sh                  # umstellen
```

Das Skript erledigt der Reihe nach (jeder Schritt ist wiederholbar, das System läuft nach jedem Schritt weiter):

- **A** Commit vor der Härtung notieren (`vor-haertung.commit` im Sicherungsordner).
- **B** `composer install` im PHP-Container (gepatchte Bibliotheken).
- **C** PHP-Image neu bauen (neue `php.ini`; schlägt der Bau fehl, bleibt das alte Image – nur eine Warnung) und Web- und
  PHP-Container neu erzeugen. *Nötig, weil nginx `default.conf` als einzelne Datei einbindet und Änderungen erst nach dem
  Neuerzeugen des Containers sieht.*
- **D** `db-umbau.sh`: Dump → Datenbank in `<name>_backup_<Datum>` umbenennen → neue Datenbank unter dem alten Namen als
  Kopie anlegen → Schema `vetsoft`, Rolle `vs_app`, Rechte → Zeilenzahlen und Sequenzstände vergleichen → Rolle prüfen.
  Schlägt etwas fehl, wird automatisch zurückgetauscht. Danach trägt das Skript `VS_DB_USER`/`VS_DB_PASSWORD` in die
  `.env` (Rechte 600) und startet den PHP-Container neu. Das Passwort steht nur dort, nicht auf dem Bildschirm.
- **E** Nächtliche Sicherung per Cron (02:30; `--uhrzeit`, `--cron-ziel`, `--ohne-cron`).
- **F** `4-abnahme.sh`.

**Schritt 4 – Abnahme** (jederzeit wiederholbar, ändert nichts)

```bash
bash integrationen/haertung/4-abnahme.sh
bash integrationen/haertung/4-abnahme.sh --url https://vetsoft.praxis.lan     # mit HTTPS
```

Prüft gesperrte Pfade, Header, Cookie-Flags, Schema/Rolle/Besitzer der Datenbanken, Zugangsdaten-Rechte, frische Sicherung,
Cron und dass Postgres nicht nach außen erreichbar ist. Danach **einmal im Browser** anmelden und eine Karteikarte öffnen.
Alle Benutzer müssen sich nach dem Umstellen **neu anmelden** (die alten Sitzungen sind ungültig).

## Rückweg

```bash
bash integrationen/haertung/zurueck.sh --trocken
bash integrationen/haertung/zurueck.sh                       # Datenbanken zurück, Cron-Eintrag raus
bash integrationen/haertung/zurueck.sh --code <Commit>       # zusätzlich Code auf den Stand davor (Commit aus vor-haertung.commit)
```

`db-zurueck.sh` setzt die jüngste `<name>_backup_*` wieder als aktive Datenbank ein und benennt die gehärtete in
`<name>_gehaertet_<Zeit>` um (nichts wird gelöscht). **Was seit dem Umbau erfasst wurde, steht dann nur in der gehärteten
Datenbank.** Der Rückweg ist für den Fall „sofort nach dem Umstellen geht etwas nicht“ gedacht; später lieber das Problem
beheben. Der Code der Härtung läuft auch mit der alten Anmeldung als `postgres`, ein Zurücksetzen des Codes ist deshalb
meist nicht nötig.

## Sicherung und Wiederherstellung

```bash
bash integrationen/haertung/backup.sh [--ziel DIR] [--behalte 14]       # Sicherung jetzt
bash integrationen/haertung/backup-cron.sh --einrichten --ziel /mnt/nas  # nächtlich, 02:30 (--uhrzeit)
bash integrationen/haertung/backup-cron.sh --status
bash integrationen/haertung/restore.sh --pruefen <dump>                  # Probe-Restore in Wegwerf-Datenbank
bash integrationen/haertung/restore.sh --db vetsoft <dump> --stop        # echter Restore (alte DB bleibt als *_vor_restore_<Zeit>)
```

- Eine Sicherung auf **derselben Platte** schützt nicht vor Plattenausfall, Diebstahl oder Verschlüsselungstrojanern. Ziel
  auf ein anderes Medium legen (NAS/USB-Platte, die nur zur Sicherung eingehängt ist) oder den Ordner regelmäßig kopieren.
- Die Sicherung enthält `.env` (Datenbankzugang): Ordner hat Rechte 700 – nicht auf ungeschützte Freigaben legen.
- Alte Sicherungen werden nur entfernt, wenn sie von `backup.sh` stammen, die neue fehlerfrei war und mehr als `--behalte` da sind.
- Dumps aus der Zeit **vor** dem Umbau (Schema `public`) lassen sich weiter zurückspielen; `restore.sh` baut sie anschließend
  (idempotent) auf das neue Schema um.

## HTTPS (optional)

```bash
echo 'VS_DOMAIN=vetsoft.praxis.lan' >> .env
docker compose -f docker-compose.yml -f docker-compose.tls.yml up -d
```

Caddy stellt (Zeile `tls internal` im `docker-compose/caddy/Caddyfile`) ein Zertifikat aus seiner eigenen
Zertifizierungsstelle aus; das Stammzertifikat (`docker compose -f … exec caddy cat /data/caddy/pki/authorities/local/root.crt`)
muss einmal auf den Arbeitsplatz-PCs als vertrauenswürdig installiert werden. Hat der Server einen öffentlichen DNS-Namen,
`tls internal` entfernen: dann holt Caddy ein Let's-Encrypt-Zertifikat. Der HTTP-Port 8080 hört danach nur noch auf
`127.0.0.1`; das Notdienst-Tablet (Port 8082) bleibt unverändert. Die Sitzungs-Cookies bekommen hinter HTTPS automatisch das
`Secure`-Flag. Wer `http://` aufruft, wird auf HTTPS umgeleitet.

HSTS (`Strict-Transport-Security`) ist im Caddyfile vorbereitet, aber standardmäßig **auskommentiert**. Eingeschaltet
rufen Browser den Server ein Jahr lang nur noch per HTTPS auf und bieten bei Zertifikatsfehlern kein „Trotzdem
fortfahren“ mehr an; ein Zurück auf HTTP sperrt dann alle Browser aus, die die Seite schon besucht haben. Erst
einschalten (Raute vor `header Strict-Transport-Security …` entfernen,
`docker compose -f docker-compose.yml -f docker-compose.tls.yml restart caddy`), wenn HTTPS dauerhaft läuft und das
Stammzertifikat auf allen Arbeitsplätzen installiert ist. `4-abnahme.sh` meldet fehlendes HSTS nur als Hinweis.

## Ohne Docker (Installation per `setup-linux-native.sh`)

Die Skripte laufen mit `--lokal` (Postgres über `sudo -u postgres psql`). Unterschiede:

- Der Datenbank-Zugang steht nicht in `.env`, sondern in `vs/vs_office_inc/db_zugang.local.php` (Rechte 600, in
  `.gitignore`); PHP-FPM muss die Datei lesen können (Besitzer prüfen). `vs_db_objects_inc.php` bleibt unverändert.
- nginx/PHP-FPM werden vom Setup-Skript verwaltet; nach Code- und Konfigurationsänderungen
  `./setup-linux-native.sh` erneut ausführen (idempotent) bzw. Dienste neu starten. Die Sperren und Header aus `default.conf`
  gelten dort nur, wenn die Konfiguration des Setups sie enthält (aktuelles `setup-linux-native.sh`).
- `3-umstellen.sh --lokal` erledigt nur D–F.

## Neuinstallation

`docker compose up -d` auf einem leeren Datenverzeichnis: sind `VS_DB_USER` und `VS_DB_PASSWORD` in der `.env` gesetzt
(Beispiel: `VS_DB_USER=vs_app`, Passwort mit `openssl rand -hex 16`), legt `03-schema-umbau.sh` Rolle und Schema direkt beim
Einrichten an. Ohne diese Werte entsteht das alte Layout (Superuser, `public`); `db-umbau.sh` baut es später um.

## Alte Kunden-DB übernehmen (`kunden-db-migration.sh`)

Für eine aus einem alten Dump eingespielte Kunden-DB (Tabellen noch in `public`) auf einem **schon gehärteten** Server
(Rolle `vs_app` vorhanden; sonst bricht das Skript mit Hinweis auf `db-umbau.sh` ab). Es verschiebt alles nach `vetsoft`,
macht die App-Rolle zum Besitzer, setzt den `search_path` und spielt alle offenen Migrationen aus `vs/tools/sql` ein
(Eintrag in `vs_migration_log`). Danach prüft es Zeilenzahlen, Sequenzen und den Zugriff der App-Rolle.

Außerdem setzt es `vs_config.datadir` auf den Pfad dieser Installation (Standard `/var/www/html/vs/vsdata/int_data/` im
php-fpm-Container, mit `--lokal` `<Repo>/vs/vsdata/int_data/`, sonst `--datadir PFAD`). Alte Dumps bringen den Pfad des
alten Servers mit; zeigt er ins Leere, bricht u. a. der Rechnungsdruck mit „TCPDF ERROR: [Image] Unable to get the size
of the image: @“ ab (TSE-QR-Code). Ist sonst nichts zu tun, korrigiert ein erneuter Lauf mit `--ausfuehren` nur diesen
Wert. `ImportConfig-inc.php` übernimmt `datadir` aus einer alten `config.inc.php` bewusst nicht.

**Kein eigener Dump, keine Kopie:** Es arbeitet direkt auf der angegebenen DB. Die Migrationen löschen Spalten
unwiderruflich (u. a. `vs_besitzer.gruppe1-5`, Zahlungsfelder); die Vorschau zeigt, wie viele Zeilen betroffen sind.

```bash
bash integrationen/haertung/kunden-db-migration.sh --db vetsoft_neu                 # Vorschau, ändert nichts
bash integrationen/haertung/kunden-db-migration.sh --db vetsoft_neu --ausfuehren    # fragt nach dem DB-Namen
```

Echtdaten gehören in den Slot `neu` (`vs_constring_neu` in `vs/vs_lib/vs_db_objects_inc.php`); `user=postgres
password=postgres` dort als Platzhalter stehen lassen, die App ersetzt ihn durch den Zugang aus `.env`. Werte aus einer
alten `config.inc.php` danach mit `vs/admin/check_config_vs_config.php … --db=neu` abgleichen und mit
`vs/admin/ImportConfig-inc.php -c … --db=neu` übernehmen.

## Fallstricke

- **Container neu erzeugen, nicht nur neu laden:** `default.conf` und `my_nginx.conf` sind einzelne Dateien im Bind-Mount;
  `docker compose restart` und `nginx -s reload` zeigen nach einem `git pull` unter Umständen noch die alte Datei.
  Immer `docker compose up -d --force-recreate --no-deps web-praxis`.
- **`php.ini` braucht ein neues Image** (`docker compose build php-fpm-praxis`); ohne das bleibt `expose_php` an
  (unkritisch: nginx versteckt den Header, die Cookie-Flags setzt der Code selbst).
- **xdebug ist im Image standardmäßig aus.** Nur Entwicklungsrechner setzen `VS_XDEBUG=1` in der `.env` und bauen das
  Image neu. Ältere Images (vor dem 20.11.2026) haben xdebug noch fest drin; der nächste Bau entfernt es.
- **`postgres-praxis` wird nicht angefasst.** Beim nächsten ungezielten `docker compose up -d` erzeugt Compose den
  Postgres-Container wegen der neuen Umgebungsvariablen einmal neu (Neustart von wenigen Sekunden, Daten bleiben).
- **Passwort der Rolle:** Existiert `vs_app` schon, ohne dass das Passwort bekannt ist, bricht `db-umbau.sh` ab – ein neues
  Passwort würde die laufende App aussperren. Für Tests mit eigener Datenbank `--rolle <anderer_name>` benutzen.
- **Demo-/Wartungsskripte, die als Superuser arbeiten** (z. B. `admin/activate_demo_access.php`, Rücksetzen der Demodaten) brauchen
  weiterhin einen Superuser-Zugang und laufen auf dem gehärteten System nur, wenn der Server ihn bereitstellt.
- **Der Superuser `postgres`** behält sein Passwort (Standard `postgres`, nur über `127.0.0.1` erreichbar). Auf Kundensystemen
  `POSTGRES_PRAXIS_PASSWORD` in der `.env` setzen *und* in Postgres ändern (`ALTER ROLE postgres PASSWORD …`) – das ist ein
  bewusst manueller Schritt, die Skripte ändern keine Passwörter bestehender Konten.
- **Röntgen-Export im Webroot** (`vs/Roentgen-Export_*`, 22 GB) ist gesperrt, gehört aber langfristig außerhalb des Webroots
  (eigener Umzugsplan; die Importskripte unter `integrationen/roentgen/` verweisen auf den Pfad).

## Tests und CI

```bash
bash ci/run.sh              # php -l, SQL-Ratchet, Skript-Syntax, Härtungs-Tests, composer audit
bash ci/run.sh --voll       # zusätzlich die gesamte pytest-Suite (braucht den laufenden Docker-Betrieb)
```

Selbsttest der Datenbank-Skripte ohne Risiko für echte Daten: Scratch-Datenbank anlegen
(`CREATE DATABASE vs_zt TEMPLATE vetsoft_backup_…`), `db-umbau.sh --nur-db --db vs_zt --rolle vs_zt_app`, danach
`db-zurueck.sh --nur-db --db vs_zt`; zum Schluss die eigene Scratch-Datenbank und -Rolle wieder entfernen.
