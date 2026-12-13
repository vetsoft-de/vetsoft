# Vetsoft: Architektur- und Entwickler-Dokumentation

Kurzreferenz für Entwickler:innen (und künftige Claude-Sessions), um sich
im Projekt zu orientieren. Für Setup-Schritte siehe [INSTALL.md](INSTALL.md).

## Überblick

Vetsoft Office ist eine PHP-Praxisverwaltung für Tierarztpraxen, Frontend
Vue 3 + Bootstrap 5 auf einem JSON-REST-Backend, Datenbank PostgreSQL.

Ziel ist eine **eigenständige Basisversion**, die jede Praxis ohne
Zusatzgeräte und Zusatzverträge betreiben kann, plus **Erweiterungsmodule**,
die man je Praxis nach Bedarf nachzieht (Kassen-TSE, Laborgeräte, Röntgen,
Meldepflichten, Tablet). Dieses Dokument beschreibt die Basis und die Regeln
für Module; jedes Modul hat seine eigene Doku unter `docs/`, siehe
[Erweiterungsmodule](#erweiterungsmodule).

**Basis:** Karteikarte (Besitzer, Patienten, Behandlungen, Positionen,
Dokumente, Röntgen-Reiter, Laborwerte von Hand), Wartezimmer, Termine, Rechnung (Druck,
ZUGFeRD/XRechnung, Mail), Zahlungen und Kasse ohne TSE, Bestellung und
Lager, Stammdaten, Serienbrief, Umsatzlisten, Benutzerverwaltung,
Administration, Startseite mit Praxis-Chat.

Bis 2026-08-17 lief parallel eine klassische, serverseitig gerenderte
Oberfläche (PHP + eigene `bs_*`-Objektbibliothek, jQuery/Bootstrap 3). Mit
dem 26er-Vollumstieg wurde sie komplett entfernt, im
November 2026 auch das `-26` aus den Dateinamen (alte `-26`-URLs liefern
bewusst 404). Bezeichner wie `app26Mixin` oder `KARTEI26_API` tragen die
Zahl weiterhin. Kommentare, die von „klassisch“ sprechen, meinen diese
entfernte Oberfläche. Im Dezember 2026 sind auch die letzten toten
Klassik-Skripte und -Pfade gefallen. Die `bs_*`-Bibliothek in `vs_lib/`
(`bs_form_objects.php`, `bs_visual_objects.php`) ist geblieben: Viele Seiten,
vor allem Druck- und Login-Seiten, binden sie noch ein.

**Repository:** <https://github.com/vetsoft-de/vetsoft>, öffentlich seit
13.12.2026 und ohne die frühere Historie (vorher SourceForge `vs26`).
Bestehende Installationen stellen einmal um:
[docs/umzug-github.md](docs/umzug-github.md).

## Verzeichnisstruktur (`vs/`)

| Ordner | Zweck |
|---|---|
| `kartei/` | Kernprozess Karteikarte: Behandlung, Besitzer/Patient, Labor, Dokumente; dazu Teile der Module (Röntgen, scil vIP, Tablet-Eingang, Antibiotika-Meldung) |
| `rechnung/` | Rechnungsverwaltung und -druck (siehe unten), ZUGFeRD/XRechnung |
| `stamm/` | Stammdaten-CRUD-Module (Rassen, Gruppen, Med-Typen, Fibu-Konten, Textbausteine, Laborwerte, Benutzerverwaltung) |
| `tools/` | Kasse, Bestellung, Lager, Serienbrief, Umsatzlisten, Wartezimmer, Termine; Modul-Seiten (DSFinV-K, LDT, scil vIP, Röntgen-Import) |
| `admin/` | Sysadmin-Werkzeuge: Config-Editor, Migrationstool, Testtool, Demo-Zugang |
| `home/` | Login/Logout, Startseite, Setup-Wizard, Chat, DB-Umschaltung (`switch_db.php`) |
| `aufnahme/` | Modul Notdienst-Tablet (eigener nginx-Server auf Port 82) |
| `vs_lib/` | Zentrale PHP-Bibliothek: DB-Objekte, API-Helfer (`api_common.php`), Modul-Schalter (`module.php`), Config-Loader (`config_loader.php`, `config_wert.php`), Sessions, Formular-/Visual-Objekte; Klassen `Kasse/` (Basis) sowie `Tse/`, `Dsfinvk/` (Modul TSE) |
| `vs_office_inc/` | Gemeinsame Includes: Layout/Navigation (`bs_navbar.php`), Grundlagen der Oberfläche (`app.js/css`), `config.inc.php` (siehe Konventionen) |
| `fisk_cli_v2/` | Modul TSE: Kommandozeilen-Skripte (Setup, Nachreichen, Exporte, Steuerberater-Übersicht, Verfahrensdokumentation), per nginx gesperrt |
| `info/` | Systeminfo, Datenbank-Übersicht, `phpinfo.php` (nur Sysadmin, zeigt Umgebungsvariablen) |
| `tse/` | Toter Altbestand des früheren Fiskaly-SDK-Wegs, per nginx gesperrt |
| `hilfe/` | Anwenderhandbuch (`handbuch.html`) |
| `tools/sql/` | SQL-Migrationen (Migrationstool, siehe Datenbank) |

Daneben im Repo-Root: `tests/` (pytest-Regressionssuite), `docker-compose/`
(Dockerfiles, PHP/Postgres-Config, xdebug per PIE nur mit `VS_XDEBUG=1` in
der `.env`), `integrationen/` (optionale Geräte-Anbindungen und
Server-Skripte, siehe [integrationen/README.md](integrationen/README.md)),
`ci/run.sh` (Schnellprüfung), `.github/` (Actions-Workflow, Issue-Vorlagen),
`docs/` (Modul- und Betriebsdoku), `docker-compose.tls.yml` (optionales
HTTPS-Overlay mit Caddy),
`vs-alt/` (totes Archiv der alten Historie vor dem 24.07.2026,
`.gitignore`d, wird von nichts bedient).

## Konventionen

- **Dateipaar-Muster:** `<modul>.php` (Seite/Vue-Mount) +
  `<modul>-api.php` (JSON-REST-Backend), optional `<modul>-config.php`
  (Feldkonfiguration, wenn generisch genug fürs CRUD-Framework).
- **Kein Build-Step:** Vue 3 und Bootstrap 5 kommen direkt aus
  `node_modules` (`<script src="../node_modules/vue/dist/vue.global.js">`),
  kein Vite/Webpack. `vs/package.json` listet die Frontend-Abhängigkeiten;
  `docker compose up` installiert sie einmalig per `npm ci` (Container
  `node-assets`), kein Build-Kommando danach nötig. Ändert sich
  `package-lock.json`, holt der Container die neuen Versionen nur, wenn
  `vs/node_modules` fehlt: `rm -rf vs/node_modules && docker compose up node-assets`.
- **Konfiguration:** Praxis-Einstellungen stehen in der Tabelle `vs_config`
  (Editor unter *Stammdaten → Verwaltung → Einstellungen*) und werden zu
  PHP-Konstanten. Die Logik dafür ist versioniert (`vs_lib/config_loader.php`,
  `config_wert.php`, löst u. a. gespeicherte `\n` und `\"` auf).
  `vs_office_inc/config.inc.php` ist gitignored, wird einmal aus
  `config.inc.php.default` kopiert und bindet nur noch den Loader ein
  (Marker `VETSOFT_CONFIG_LOADER_V3`). Ältere Installationen mit `V2` bekommen
  die Korrektur erst, wenn die Datei einmal ersetzt wird; ein `git pull`
  allein reicht nicht.
- **Gemeinsame Bausteine:** `vs_office_inc/app.css` (Layout-Klassen wie
  `.sidebar-list`, `.form-card`, `.toolbar`), `vs_office_inc/app.js`
  (Vue-Mixin `app26Mixin`: `apiFetch()` mit 401-Redirect,
  `showMessage(text, type)`), `vs_lib/api_common.php` (siehe unten).
- **Große Seiten aufgeteilt (Karteikarte, 2026-11):** `kartei/karteikarte-api.php`
  macht nur Login, Routing und Fehlerbehandlung; jedes Modul (`behandlung`,
  `behposition`, `laborus`, …) liegt in `kartei/karteikarte-api/<modul>.php`
  und läuft im Gültigkeitsbereich der Hauptdatei (`$db`, `$perm`, `$method`,
  `$action`, `$id`), gemeinsame Hilfsfunktionen in `karteikarte-api/lib_*.php`.
  Die Seite `kartei/karteikarte.php` holt Template-Teile per PHP-`include`
  aus `kartei/karteikarte-teile/` (Kopf, Sammelzahlung, je Reiter eine Datei),
  Styles aus `karteikarte.css` und die Methoden aus je einem Vue-Mixin pro
  Thema (`karteikarte-<thema>.js`). Teildateien brechen ohne die Konstante
  `KARTEI26_API` bzw. `KARTEI26_SEITE` der Hauptdatei mit 404 ab.
  Nach demselben Muster: `rechnung/rechnung-api.php` (Module in
  `rechnung/rechnung-api/`, Konstante `RECHNUNG26_API`) und
  `stamm/stamm.php` (Template-Teile in `stamm/stamm-teile/`, dazu
  `stamm.css` und `stamm.js`, Konstante `STAMM26_SEITE`).

**Rechnungsdruck:** `rechnung/rech_art_waehlen.php` fragt die Art (PDF,
ZUGFeRD, XRechnung) und leitet je nach `vs_config.aag` auf
`rech_ausdruck_aag.php` (Briefkopf-Variante) oder `rech_ausdruck.php`;
`rech_ausdruck_ai.php` ist eine überarbeitete Kopie zur Layoutprüfung. Die
drei Dateien werden noch parallel gepflegt, eine Korrektur gehört in alle
drei. Rechnungen ohne Positionen oder mit unbekannter ID enden mit einer
Meldung statt einem Fehler; `tests/test_rechnung_druck.py`. Den TSE-QR-Code
zeichnet TCPDF selbst (`write2DBarcode`, seit 12/2026 ohne `phpqrcode` und
ohne Zwischendatei). Fehlen die QR-Daten der TSE-Transaktion, bricht der Druck
mit einer Meldung ab statt mit einem TCPDF-Fehler. `rech_ausdruck_html.php`
ist nirgends verlinkt und braucht Vorlagen aus `vs/templates/`, die nicht im
Repo liegen (Altbestand).

## Datenbank-Dualität: `vetsoft` vs. `vetsoft_neu`

Zwei komplette Postgres-Datenbanken im selben `postgres-praxis`-Container:

- `vetsoft` = Lernversion/Demo-Daten (aus `vs/beispiele.dmp`, Logins
  `demo`/`demo` und `vetsoft`/`vetsoft`), `vetsoft_neu` = echte Produktivdaten.
- Umschaltung zur Laufzeit **pro Session**, nicht global: `vs_active_constring()`
  (`vs_lib/vs_db_objects_inc.php`) liefert je nach
  `$_SESSION['vs_active_db']` (`'neu'` oder Default `'demo'`) den passenden
  Connection-String; `vs_db_objects.php::connect()` ruft diese Funktion bei
  jedem Verbindungsaufbau auf.
- `home/switch_db.php?db=neu|demo` setzt die Session-Variable und löscht
  den Login (Zugangsdaten gelten pro Datenbank getrennt) - danach neu
  einloggen.
- **Wichtig für jede neue SQL-Migration:** immer gegen beide DBs anwenden
  (`vetsoft` UND `vetsoft_neu`), nicht nur gegen die gerade aktive Session.
- **Seit der Härtung (2026-11-19):** Tabellen liegen im Schema `vetsoft` (nicht `public`), die App verbindet als
  eingeschränkte Rolle `vs_app` (kein Superuser); der DB-weite `search_path` löst unqualifizierte Namen auf, SQL-Code
  muss also nicht angepasst werden. Zugangsdaten kommen aus `VS_DB_USER`/`VS_DB_PASSWORD` (`.env`, im Docker-Betrieb als
  Umgebungsvariablen des PHP-Containers) bzw. `vs/vs_office_inc/db_zugang.local.php` (ohne Docker) und werden in
  `vs_lib/db_zugang.php` in den Connection-String eingesetzt; `vs_db_objects_inc.php` (gitignored) bleibt unberührt.
  Die alten Datenbanken heißen `<name>_backup_<Datum>`. Neue SQL-Migrationen laufen weiter über beide DBs, aber als
  Besitzer-Rolle (`vs_app`) bzw. Superuser mit `SET search_path TO vetsoft`; neue Tabellen im Schema `vetsoft` anlegen,
  nie in `public`. Skripte und Anleitung: [integrationen/haertung/README.md](integrationen/haertung/README.md).

## Auth & Berechtigungen

Zwei parallele, aber konsistente Prüfmechanismen:

- **Serverseitig gerenderte Seiten** (PHP-Seitenaufrufe, Druck-/PDF-
  Endpunkte wie `rech_ausdruck.php`): `home/login_function.php::office_login($db)` -
  redirected bei fehlender/abgelaufener Session auf die Login-Seite, setzt
  globale Variablen (`$is_sysadmin`, `$user_id`, `$can_insert` etc.).
- **JSON-REST-APIs** (`*-api.php`): `vs_lib/api_common.php::api_require_login($db)` -
  gleiche Prüfung (Passwort-Hash aus `vs_user` gegen Session-Passwort per
  `password_verify()`), aber `api_fail(401, ...)` (JSON) statt Redirect.
  Liefert ein Rechte-Array zurück: `can_insert`, `can_edit`, `can_delete`,
  `user_id`, `user_name`, `can_view_umsatz`, `is_sysadmin`, `kurz`.
- **Sysadmin-only-Werkzeuge** (Migrationstool, Testtool, Admin-Bereich)
  prüfen `is_sysadmin` **zweifach**: einmal fürs Rendering (UX, damit
  Nicht-Sysadmins gar nicht erst ein leeres/falsches UI sehen), UND hart
  serverseitig in der API vor jeder Aktion - das Frontend-Verstecken allein
  ist nie die eigentliche Absicherung.
- **2026-08-14: Server-Shutdown/-Reboot-Feature komplett entfernt**
  (`admin/shutdown.php`/`reboot.php`, das "power"-Modul in
  `admin-api.php`, die Buttons in `admin.php`, das
  `enable_shutdown_reboot`-Konfigurationsflag) - ein Web-Button, der den
  Server sofort herunterfährt, war ein zu großes Risiko fürs versehentliche
  Klicken, auch mit serverseitiger Absicherung.

- **Härtung (2026-11-19):** Sessions starten ausschließlich über `vs_lib/session_init.php::vs_session_start()` (HttpOnly,
  SameSite=Lax, Secure hinter HTTPS, Strict Mode, neue ID beim Login); die Session hält nur einen Hash des Passworts
  (`$_SESSION['pwh']`), kein Klartext. `vs_lib/login_throttle.php` sperrt wiederholte Fehlversuche je Benutzer/Adresse
  (Datei in `vsdata/int_data/`, kein SQL). `api_require_login()` prüft bei schreibenden Anfragen `Origin`/`Sec-Fetch-Site`
  (`api_check_origin`). Seiten, die `extract($_REQUEST, …)` nutzen, rufen danach `vs_request_ids_normalisieren()`
  (`vs_lib/request_guard.php`) auf, damit Eingaben keine internen Variablen überschreiben.

### `api_common.php`-Referenz

| Funktion | Zweck |
|---|---|
| `api_fail($code, $message)` | Bricht mit HTTP-Statuscode + JSON-Fehler ab |
| `api_require_login($db)` | Login-Check, liefert Rechte-Array (s.o.) |
| `field_to_json($value, $def)` | DB-Feldwert → JSON gemäß Feldtyp (`bool`/`float`/`int`/`select_ref`/`date`) |
| `field_from_request($value, $def)` | Kehrfunktion zu `field_to_json` |
| `require_fields($fields, $data)` | Pflichtfeld-Check, `api_fail(422)` bei Lücke |
| `field_column($name, $def)` | Abweichender DB-Spaltenname für ein API-Feld |
| `row_to_item($row, $idValue, $fields)` | Rohe DB-Zeile → JSON-Item inkl. `id` |
| `handle_file_upload(...)` / `delete_stored_file(...)` | Datei-Upload-Handling für `datadir` |
| `row_version($row)` | md5-Fingerabdruck für Optimistic-Concurrency (`_version`) |

## Entwicklungsumgebung (Docker)

Siehe [INSTALL.md](INSTALL.md) für die Erstinstallation. Kurzüberblick der
Services (`docker-compose.yml`):

- `web-praxis` (nginx, Port 8080) - Einstiegspunkt, `root = vs/`.
- `php-fpm-praxis` - PHP aus `php:8-fpm` (das Image folgt der jeweils
  neuesten PHP-8-Version, Stand 12/2026: 8.6), baut u.a. ein eigenes venv
  unter `/opt/pytest-venv` für die pytest-Suite (siehe unten). PHP-Pakete
  kommen per Composer (`vs/composer.json`/`composer.lock`); `vs/vendor` ist
  nicht im Repo, nach einem Pull mit geändertem Lock deshalb
  `docker compose exec -w /var/www/html/vs php-fpm-praxis composer install`.
- `postgres-praxis` (Port 5432, nur auf `127.0.0.1`) - beide DBs (`vetsoft`, `vetsoft_neu`).
- `node-assets` - installiert einmalig `vs/node_modules` per `npm ci` und beendet sich.

Optional kommt `caddy` dazu (`docker-compose.tls.yml`, HTTPS vor `web-praxis`,
HSTS standardmäßig aus); Einrichtung in
[integrationen/haertung/README.md](integrationen/haertung/README.md).

## Tests

`tests/` enthält eine pytest-Suite (Schwarzkasten-HTTP-Tests gegen die
laufenden `*-api.php`-Endpunkte, siehe [tests/README.md](tests/README.md)
für Details/Prinzipien: kein Raw-SQL, `AUTOTEST_`-Präfix, Cleanup-Skript).

Zwei Wege, sie auszuführen:

1. **Lokal vom Host:** `cd tests && .venv/bin/pytest -v` - eigenes venv,
   muss manuell mit `tests/requirements.txt` synchron gehalten werden
   (`pip install -r requirements.txt`, falls ein Paket fehlt).
2. **Aus der laufenden App heraus:** `admin/testtool.php` (Sysadmin-only,
   nur gegen Test-/Demo-DB) - nutzt das Container-eigene
   `/opt/pytest-venv`. Dieses venv wird seit dem 31.07. bei **jedem
   Container-Start** automatisch gegen die echte `tests/requirements.txt`
   resynchronisiert (`docker-compose/pytest-venv-sync-entrypoint.sh`),
   damit es nicht mehr driftet, wenn dort ein Paket hinzukommt, ohne dass
   das Docker-Image neu gebaut wird.
3. **Im Container gegen den laufenden Server** (so laufen auch die Tests mit
   `psycopg2`, das im Host-venv fehlt):
   `docker compose exec -e VETSOFT_TEST_BASE_URL=http://web-praxis -e VETSOFT_TEST_PG_HOST=postgres-praxis -w /var/www/html php-fpm-praxis /opt/pytest-venv/bin/pytest tests/<datei>.py`
   (Sysadmin-Tests brauchen zusätzlich `VETSOFT_TEST_SYSADMIN_PW`).

Schnellprüfung vor jedem Commit: `bash ci/run.sh` (PHP- und Shell-Syntax,
SQL-Ratchet, Härtungs-Tests, `composer audit`); `--voll` zusätzlich die
ganze Suite. Auf GitHub läuft `ci/run.sh` bei jedem Push auf `main` und bei
jedem Pull Request (`.github/workflows/ci.yml`); ohne laufenden Server
entfallen dort die Härtungs-Tests.

## Sicherheit: Stand und Regeln

- **Härtung vom 19.11.2026** (in `main` seit 20.11.2026): Webroot-Sperren (nginx), gehärtete Sessions, Login-Sperre,
  Origin-Prüfung, Sicherheits-Header, eingeschränkte DB-Rolle + Schema
  `vetsoft`, Backup/Restore, TLS-Overlay. Umstellung bestehender Server und
  Rückweg: [integrationen/haertung/README.md](integrationen/haertung/README.md).
- SQL-Injection-Sanierung (P0-P3) ist **abgeschlossen**. Verbleibende String-zusammengesetzte
  Abfragen sind per `tests/test_sql_ratchet.py` eingefroren (Baseline
  `tests/sql_baseline.json`): neue Stellen lassen den Test fehlschlagen;
  wer Stellen auf `query_params()` umstellt, senkt die Baseline.
- **Serienbrief-Export** (`tools/serienbrief-api.php`) führt bewusst
  Freitext-SQL aus: nur für Sysadmins, nur eine einzelne Abfrage, die mit
  `SELECT` beginnt, und immer in einer `READ ONLY`-Transaktion mit
  `ROLLBACK` (seit 28.11.2026; vorher gingen z. B. `SELECT … INTO` durch).
- **HTML aus Nutzereingaben:** Was per `v-html` gerendert wird, muss
  serverseitig escaped sein. Beispiel Praxis-Chat (`home/handlechat.php`):
  Text, Kürzel und Farbe werden escaped, Schreiben nur per POST (das
  Session-Cookie ist `SameSite=Lax`, ein GET von fremder Seite trüge es
  mit); `tests/test_chat.py`.
- Immer `query_params()` mit `$1,$2` für Werte aus Request/Datenbank;
  Dateipfade nie aus Eingaben bilden (höchstens `basename()`);
  Patientendateien nur über die angemeldeten APIs ausliefern (die
  Verzeichnisse `vsdata/`, `int_data/`, `Roentgen-Export*` sind per HTTP
  gesperrt).
- Keine Zugangsdaten und keine Praxisdaten im Klartext committen: Das Repo
  ist öffentlich. Wegen solcher Funde wurde die Historie mehrfach bereinigt
  bzw. neu aufgesetzt, zuletzt beim GitHub-Start am 13.12.2026.
- Abhängigkeiten: `composer audit` ist Teil von `ci/run.sh`; auf GitHub
  melden Dependabot-Warnungen Lücken in `composer.lock` und
  `package-lock.json` (nur Meldungen, keine automatischen Pull Requests).
- Sicherheitslücken melden: [SECURITY.md](SECURITY.md).

## Erweiterungsmodule

Ein Modul ist alles, was nicht jede Praxis braucht: weil es ein Gerät, einen
Vertrag mit einem Dienstleister oder eine besondere Pflicht voraussetzt.
Die Basis muss ohne jedes Modul vollständig laufen.

**Schalter je Modul:** `vs_config.modul_<name>` unter *Stammdaten → Verwaltung →
Einstellungen (nur Sysadmin)*, links Gruppe *System → Module*, Auswahl **automatisch / an / aus** (gespeichert als 0/1/2,
Migration `2026-11-28_module_schalter.sql`). Ausgewertet wird er zentral in
`vs_lib/module.php`: `vs_modul_aktiv('<name>')` in PHP, im Frontend die
Konstante `VS_MODULE` (Karteikarte, Startseite). Bei „automatisch“ prüft
`vs_modul_erkannt()`, ob das Modul eingerichtet ist (Spalte „Erkennung“).
Der Schalter blendet nur aus (Menüpunkte, Kacheln, Knöpfe, Badge); Seiten
und APIs eines abgeschalteten Moduls bleiben erreichbar, vorhandene Daten
bleiben lesbar. Tests: `tests/test_module.py`.

| Modul (`modul_…`) | Wofür | Erkennung bei „automatisch“ | Blendet aus | Doku |
|---|---|---|---|---|
| **TSE und DSFinV-K** (`tse`) | Kassensicherung nach KassenSichV, DSFinV-K, Steuerberater-Übersicht, Verfahrensdokumentation der Kasse | `tse_id` eingetragen | Menü DSFinV-K-Export. Ohne `tse_id` signiert die Kasse ohnehin nichts | [docs/kasse-tse.md](docs/kasse-tse.md), [docs/tse-nachreichen.md](docs/tse-nachreichen.md), [docs/steuerberater-uebersicht.md](docs/steuerberater-uebersicht.md), [docs/verfahrensdokumentation.md](docs/verfahrensdokumentation.md) |
| **Vet-ABC/Reflovet** (`labor_geraete`) | Schnelleingabe der Gerätewerte | keine (bleibt aus); die Migration schaltet es an, wenn es schon Laborwerte gibt | Knöpfe im Reiter Labor | [docs/laborgeraete.md](docs/laborgeraete.md) |
| **scil vIP** (`scilvip`) | Laborauftrag per SOAP, Ergebnisse über Freigabe | `scilviphost` eingetragen | Knopf im Reiter Labor, Menü und Startkachel „Ergebnisse einlesen“ | [docs/scilvip.md](docs/scilvip.md), [docs/scilvip-cifs-mount.md](docs/scilvip-cifs-mount.md) |
| **Fremdlabor LDT** (`ldt`) | LDT-Dateien vom Einsendelabor | keine (bleibt aus); Migration wie bei `labor_geraete` | Menü und Startkachel „LDT-Datei einlesen“ | [docs/laborgeraete.md](docs/laborgeraete.md) |
| **Röntgenbilder-Import** (`roentgen`) | Bilder aus ImagePilot bzw. DentVet in die Karteikarte | `vsdata/roentgen` vorhanden (legt `einrichten.sh` an) | Menü Röntgenbilder-Import | [docs/roentgen-import.md](docs/roentgen-import.md), [docs/dentvet-import.md](docs/dentvet-import.md) |
| **Röntgen-Worklist** (`roentgen_worklist`) | Aufträge per GDT ans Röntgengerät | es gibt Worklist-Einträge | Menü Röntgen-Worklist | – |
| **Antibiotika-Meldung** (`hit_tam`) | Meldepflicht HI-Tier/TAMG | `hit_bnr` eingetragen oder schon gemeldet | Menü Antibiotika-Meldung | [docs/antibiotika-meldung.md](docs/antibiotika-meldung.md), [docs/hit-tam-datenbank.md](docs/hit-tam-datenbank.md) |
| **Notdienst-Tablet** (`tablet`) | Neukund:innen erfassen ihre Daten selbst | ein Tablet ist angelegt | Menü Tablet-Aufnahmen, Zähler am Menü Karteikarte samt Abfrage | [docs/notdienst-tablet.md](docs/notdienst-tablet.md) |

Der **Röntgen-Reiter der Karteikarte** gehört bewusst zur Basis und bleibt
immer sichtbar (Entscheidung 28.11.2026): Er dokumentiert jede Aufnahme,
auch ohne Geräteanbindung. Die Module `roentgen` und `roentgen_worklist`
blenden nur ihre Menüpunkte aus.

Ein Modul ohne Erkennungsmerkmal (oder eines, dessen Einrichtung erst über
die eigene Seite geht, wie das erste Tablet) schaltet man zum Einrichten
auf „an“.

scil vIP und DentVet sind die Vorlage für weitere Geräte: Konfiguration in
`integrationen/<name>/<name>.conf`, einmaliges `einrichten.sh`, Code in
`vs/` bleibt ungenutzt, solange nichts eingerichtet ist.

**Regeln für neue oder umgebaute Module**

- Die Basis ruft ein Modul nie zwingend auf. Fehlt die Einrichtung, verhält
  sie sich wie ohne Modul (Vorbild: `TseConfig::aktiv()` bei leerer
  `tse_id`).
- Menüpunkte, Knöpfe und Reiter eines Moduls nur zeigen, wenn
  `vs_modul_aktiv()` bzw. `VS_MODULE` es erlaubt. Ein neues Modul bekommt
  einen Eintrag in `vs_module_definitionen()`, bei Bedarf eine Regel in
  `vs_modul_erkannt()` und einen Schalter `modul_<name>` per Migration.
- Eigene Doku unter `docs/<modul>.md`: Zweck, Voraussetzungen, Einrichtung,
  Dateien, Tests. Hier nur eine Zeile in der Tabelle.
- Eigene Tabellen und `vs_config`-Schlüssel in eigenen Migrationen
  (`tools/sql/`), so benannt, dass das Modul erkennbar ist. Migrationen
  laufen trotzdem auf allen Datenbanken, damit das Schema einheitlich bleibt.
- Zugangsdaten zu Dienstleistern aus der Umgebung (`.env`) oder `vs_config`,
  nie im Code.
- Tests eines Moduls dürfen nie an echte Dienste senden (HI-Tier,
  Produktions-TSE); Sandbox oder Nachbau.

**Was für eine schlanke Basisversion noch fehlt** (Stand 28.11.2026)

- Ausgeblendet ist nicht abgeschaltet: Die APIs der Module antworten weiter.
  Ob ein abgeschaltetes Modul seine APIs sperren soll, ist offen.
- Code-Grenzen: Die TSE ist über `TseBuchung` sauber gekapselt, scil vIP
  und Tablet hängen dagegen direkt in Karteikarte und Navbar. Zielbild:
  Modul-Code in eigenen Dateien, die Basis bindet sie nur bei aktivem Modul
  ein.
- Tests nach Basis und Modul trennen, damit eine Basisinstallation ohne
  Fiskaly-Sandbox und ohne Geräte grün läuft.
