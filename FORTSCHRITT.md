# Projektfortschritt

## 19.12.2026 – 3.5 Geräte und Modul-APIs

GitHub main und lokales main bei 7b308e9 abgeglichen. Die fünf Commits
sind 65260eb, 7cb1790, ad7bd95, 3c44952 und 7b308e9.

- „Aus“ blendet nur Bedienelemente aus. API-Rechte bleiben unverändert.
- 32 Härtungstests, 36 weitere Regressionstests und 51 isolierte
  Gerätetests bestanden. 249 PHP-Dateien und 37 Shell-Skripte geprüft.
- Zwei Röntgen-Tests benötigen aktive systemd-Dienste. Bei scil vIP waren
  die eingebundenen Verzeichnisse nicht beschreibbar. Die 30 scil-vIP-Tests
  bestanden mit temporären Verzeichnissen in ci/geraete.sh. Die reale
  Freigabe wurde nicht geändert. Hardwareprüfung am Gerät bleibt offen.
- Weasis 4.8.1 öffnete eine Test-DICOM mit Umlaut und Leerzeichen auf einem
  virtuellen Bildschirm. Snap und Browserübergabe vor Ort noch prüfen.
- SQL-Prüfung bestanden. Composer-Audit nach Aktualisierung von sechs
  Paketen ohne offene Meldungen abgesehen von der dokumentierten
  TCPDF-Ausnahme. Weiter mit 3.6.

## 19.12.2026 – 3.4 Kasse und TSE im Testsystem geprüft

Mit `vs/fisk_cli_v2/setup_new_tss.php` in einem separaten Verzeichnis
eine neue TSE und einen Client angelegt. Fiskaly bestätigte für beide
die Umgebung TEST und die Zustände INITIALIZED und REGISTERED.
Beide IDs sind ausschließlich in der lokalen Demo-Datenbank `vetsoft`
eingetragen. Die neue PIN und PUK liegen außerhalb des Webverzeichnisses.
Vollzahlung und Storno mit Gegenbuchung bestanden mit der Test-TSE.
Der temporäre Demo-Stichtag 19.12.2026 wurde nach dem Test wieder geleert.

- Beide Testclients wurden als DSFinV-K-Kassen in TEST registriert.
  Der frühere Testclient ist registriert und hat keine Einreichungen.
  Acht Phase-3-Tests, 15 DSFinV-K-Tests einschließlich zweifacher
  Nachreichung und Export sowie 397 PHP-Prüfungen bestanden.
  Die DSFinV-K-Tests erzeugen jetzt einen signierten ersten Beleg.
- Der Neuaufbau prüft die Zuordnung und ob für bereits gemeldete gültige
  Abschlüsse Ersatz erzeugt werden kann. Die Massenkorrektur baut den
  jeweiligen Ersatz vor dem Löschen. Keine Nachreichung auf LIVE.
- Praxisklon, nur gelesen: 989 gültige Abschlüsse, davon 903 mit ID.
  86 ohne ID vom 31.03. bis 07.09.2021. Für 85 ist mit dem früheren
  Client eine lokale Vorschau möglich. Beim ersten Abschluss (Nr. 15)
  liegt der Anfangsbestand eine Sekunde später und zählt zum Folgetag.
  Am 07.09.2021 gibt es einen signierten Anfangsbestand ohne direkten
  Verweis aus der Kassenbewegung. Die Zuordnungsprüfung fand keinen
  eindeutigen Kandidaten. Keine automatische Verknüpfung.
- Offen im Praxis-Konto: Existenz des früheren LIVE-Clients, der
  DSFinV-K-Kasse und bereits übermittelter Abschlüsse mit
  [client_pruefen.php](docs/tse-nachreichen.md#prüfung-eines-früheren-kassen-clients)
  abgleichen. Die vorhandenen TEST-Zugangsdaten erlauben keine Aussage
  über LIVE. Keine der 86 lokalen Lücken ungeprüft nachreichen.

## 19.12.2026 – 3.3 Regressionstests durchgeführt

Auf `demo` wurden Karteikarte, Medikamente und Umwidmungen, Lager,
Abrechnung, Zahlung, Storno und Kasse geprüft. Im ersten Lauf bestanden
196 Tests, 11 scheiterten und 11 wurden übersprungen. Nach den Korrekturen
bestanden 207 Tests ohne Fehler, 11 wurden übersprungen.

- Bei Abschlüssen in derselben Sekunde entscheidet jetzt die höhere
  Kassen-ID über die Reihenfolge. Sollberechnung und Stornofreigabe
  verwenden dieselbe Reihenfolge. Der Test prüft auch den Vortrag nach Storno.
- Zehn Tests erwarteten trotz fehlender TSE Transaktions-IDs. Die Tests
  prüfen vor der Buchung die Konfiguration. Mit TSE verlangen sie eine ID,
  ohne TSE muss sie null sein. Eine teilweise Einrichtung lässt den Test scheitern.
- Ungültige Umwidmungen dürfen keine Position hinterlassen. Der Versuch,
  eine dokumentierte Position in eine Leistung zu ändern, muss scheitern.
- Auf dem Klon `vetsoft_neu` bestanden beide Umwidmungsfälle sowie zwei
  Katalogtests. Der Cefalexin-Test fand keinen passenden unzugeordneten
  Eintrag. Teststammdaten und ursprüngliche Zuordnung wurden kontrolliert.
- Auf `demo` fehlten für drei Tests der Arzneimittelkatalog und für acht
  Phase-3-Tests die TSE mit Stichtag. 395 Prüfungen in
  `tests/php/tse_klassen_test.php` mit simulierter Gegenstelle bestanden.
  Eine echte TSE-Signatur wurde nicht verifiziert. Bei 3.4 mit einer
  eingerichteten Sandbox nachprüfen.

### Wiederholung auf der Demo-Datenbank mit Bash

```bash
cd tests
VETSOFT_TEST_DB=demo .venv/bin/python -m pytest -q --tb=short -ra \
  test_{behandlung_delete_copy,besitzer_patient,bestellung,impfstoff_verfall,kartei_*,lagerbestand*,leistungen_sperre}.py \
  test_{medikament_verfuegbarkeit,offene_behandlungen,stamm_module,standardbehandlung,tamg_meldungen_26}.py \
  test_{rechnung_*,zahlung_abgabe,kasse_abrechnung,kassenbewegung,tse_phase3}.py
```

## 19.12.2026 – 3.2 Petrol-Design abgeschlossen

Die [Resteliste zum Petrol-Design](docs/petrol-resteliste.md) enthält die
Befunde und offenen Prüffälle nach Modul, Dialog und Bildschirmgröße.

### Ursprüngliche Aufgabenstellung

Das Petrol-Design der gesamten Anwendung prüfen. Zuerst eine Resteliste
nach Modul und Dialog erstellen, die auch Tablet und Smartphone berücksichtigt.

### Bereits erledigte Arbeiten

- Die Resteliste erstellt und Browserabfragen im Quelltext erfasst.

- In `vs/kartei/besitzerkarte.php` und `vs/kartei/patientenkarte.php`
  verwenden Gruppensymbole und Kennzahlen jetzt die gemeinsame Primärfarbe
  `--bs-primary`. Das gilt auch für Linie und Messpunkte der Gewichtskurve.
- In `vs/tools/lagerbestand.php` und `vs/tools/bestellung.php` übernehmen
  die Lagerkennzahlen und das Abzeichen für Bestellstatus 1 dieselbe Farbe.
- In `vs/tools/preislisten.php` erscheinen vier Spalten erst ab 992 px.
  Lange Kategorienamen können umbrechen. Damit entfällt der zuvor bei
  768 px gemessene horizontale Überlauf von 9 px.

- Die öffentliche Aufnahme und die Schaltflächen zum Anlegen verwenden Petrol.
- 29 Bestätigungen und zwei Eingaben in Karteikarte, Stammdaten,
  Werkzeugen und Verwaltung verwenden die gemeinsamen Dialoge in
  `vs/vs_office_inc/app.js`. Die Modulliste steht im Prüfprotokoll.

### Prüfung

Alle 38 Einstiegsansichten blieben in Chromium bei 390, 768 und 1440 px
innerhalb der Fensterbreite. 20 Dialogtests in `tests/petrol_dialoge.py`,
PHP-Syntaxprüfung der geänderten Dateien und `git diff --check` bestanden.
Mit Praxiszugang auf `vetsoft_neu` wurden Start und 36 Arbeitsseiten
bei vier Breiten nachgeprüft. Der dabei gefundene Seitenüberlauf im
Migrationstool ist behoben. Die Resteliste dokumentiert die geprüften
Dialoge und die Grenzen der Browserprüfung. Echte Touchgeräte mit
Bildschirmtastatur stehen für die Praxisabnahme aus.

## 19.12.2026 – 3.1 Rechnungswesen laut Übergabe

Laut [AGENTS.md](AGENTS.md) sind die Rechnungsübersicht mit Suche, Status-
und Zeitraumfilter und 50 Einträgen pro Seite, die buchungsfreie Vorschau
beider Drucklayouts, die überarbeiteten Dialoge und der direkte Menüpunkt
Rechnungen umgesetzt. Die URL-Filter der Karteikarte bleiben erhalten.
Die gezielten Tests waren laut Übergabe erfolgreich und wurden im ersten
Durchgang von 3.2 nicht erneut ausgeführt.

### Bereits bei der Übergabe geänderte Dateien

- Oberfläche und Menü – `vs/rechnung/rechnung.php`, `vs/vs_office_inc/bs_navbar.php`
- API und Druck – `vs/rechnung/rechnung-api/rechnung.php`, `vs/rechnung/rech_ausdruck.php`, `vs/rechnung/rech_ausdruck_ai.php`
- Tests – `tests/test_rechnung_angaben.py`, `tests/test_rechnung_druck.py`

## Weitere offene Aufgaben laut Projektplanung

- **3.2** Echte Touchgeräte mit Bildschirmtastatur in der Praxis prüfen. Die lokalen Browserprüfungen sind abgeschlossen; siehe [Resteliste zum Petrol-Design](docs/petrol-resteliste.md#prüfkatalog-für-die-fachliche-abnahme).
- **3.4** Vor einer eventuellen Nachreichung im passenden Praxis-Konto den früheren LIVE-Client, den DSFinV-K-Kasseneintrag und bereits übermittelte Abschlüsse abgleichen. Keine Nachreichung ohne diesen Abgleich.
- **3.5** Hardwareprüfung vor Ort: Röntgen mit aktiven systemd-Diensten und scil-vIP auf den echten Freigaben prüfen. Außerdem Weasis-Snap und Browserübergabe vor Ort kontrollieren. Die lokalen Geräteprüfungen sind abgeschlossen.
- **3.6** Dokumentation und Installation für den produktiven Einsatz aktualisieren.

## 19.12.2026 – 3.6 Dokumentation und Windows-Installation

- `INSTALL.md` präzisiert den empfohlenen Produktionsweg und weist darauf
  hin, dass das native Windows-Skript nur die Lernversion einrichtet.
- Windows-Anleitung um Datenverlustwarnung für `-Reset` und einen
  nachvollziehbaren Windows-11-Abnahmekatalog für Home und Pro ergänzt.
- Bei der Produktivinstallation klargestellt: `POSTGRES_PRAXIS_PASSWORD`
  in `.env` setzt ein Passwort nur beim initialen Datenbankaufbau; bei
  bestehenden Datenbanken muss das PostgreSQL-Konto separat geändert werden.
- Eine Windows-11-VM war in dieser Umgebung nicht sinnvoll verfügbar:
  QEMU vorhanden, aber kein `/dev/kvm`, kein Installations-ISO, kein
  PowerShell (`pwsh`) und kein Wine. Deshalb wurde `setup-windows.ps1` hier
  nicht ausgeführt. Die Home-/Pro-Abnahme bleibt der offene Integrationsschritt.
