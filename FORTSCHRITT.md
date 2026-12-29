# Projektfortschritt

## 29.12.2026 – Rückrufbrett „Heute dran“

In der Karteikarte kann aus der aktuellen Behandlung ein Rückruf mit
Fälligkeitsdatum und Grund angelegt werden. Offene Rückrufe werden am
Patienten und optional an der ursprünglichen Behandlung geführt. Die
Karteikarte zeigt die offenen Einträge für das Tier und einen Zähler am
Knopf; die Startseite zeigt offene Rückrufe im Bereich „Heute dran“.

Die neue Seite **Kartei → Rückrufe · Heute dran** ordnet Rückrufe nach
überfällig, heute, sieben Tage und später. Einträge können mit optionalem
Ergebnis erledigt, als nicht erreicht abgeschlossen, auf ein anderes Datum
vertagt und wieder geöffnet werden. Abschluss, Bearbeiter und Verlauf bleiben
nachvollziehbar; die letzten 100 abgeschlossenen Einträge stehen im Archiv.
Lesen, Anlegen, Ändern und Löschen werden über die bestehenden
Benutzerrechte getrennt geschützt.

Schema und Indizes liegen in
`vs/tools/sql/2026-12-29_rueckruf.sql`. Die Anwendungsdokumentation steht in
[Rückrufe und Nachkontrollen](docs/rueckruf.md), im Handbuch unter 4.12 und in
der Rollout-Anleitung.

Sechs Regressionstests prüfen die Anmeldepflicht, Anlage und Behandlungsbezug,
die Abweisung einer fremden Behandlung, Abschließen und Wiederöffnen,
Vertagen mit Konfliktschutz, „Nicht erreicht“ und Löschen. Die PHP-Syntaxprüfung aller
geänderten Seiten und `git diff --check` bestanden. In Chromium wurden Anlage
über die Karteikarte, Sichtbarkeit auf Startseite und Rückrufbrett, Abschluss
mit Ergebnis, Archiv und die mobile Breite von 390 px ohne Seitenüberlauf
geprüft; JavaScript-Fehler traten nicht auf.

## 26.12.2026 – Integrationsstand im Testkunden-Branch

Die offenen Änderungen sind ausschließlich im Branch
`codex/testkunden-nach-22c7e63` zusammengeführt. `main` blieb unverändert.

- Die vollständige Umsatzsteuerauswertung für Ist- und Soll-Versteuerung
  ersetzt die frühere Vorbereitung für Zahlungseingänge. Sie verwendet die
  zentrale Steuerklasse, prüft A und B, schützt Seite und API über die
  Umsatzberechtigung und exportiert die Versteuerungsart als CSV.
- Berichte können zusätzlich als strukturiertes DOCX heruntergeladen werden.
  LibreOffice Writer und Microsoft Word öffnen den Titel, die Überschriften,
  einzelnen Behandlungs- und Befundabschnitte und Feldbezeichnungen als
  bearbeitbare Formatvorlagen. Die Anschrift bildet einen abgesetzten
  Adressblock.
- Die offene 3.6-Dokumentation ist samt native Linux-Test und Hinweisen zur
  sicheren Erzeugung der Konfigurationsdateien übernommen.
- Die noch fehlenden Praxisbeschreibungen aus dem lokalen Altbranch wurden
  aktualisiert. Nicht übernommen wurden dessen überholte Implementierungen,
  Tests und Schema-Hilfsdatei; der Testkunden-Branch enthält dafür bereits
  die neueren Fassungen.

Die gezielten Berichtstests bestehen. Das DOCX wurde zusätzlich in
LibreOffice Writer geöffnet und als A4-PDF exportiert. Der freigegebene
Testkundenstand bleibt von der Veröffentlichung auf `main` getrennt.

## 23.12.2026 – Abnahme im Praxisbetrieb bestätigt

Die zuvor genannten Abnahmepunkte sind erfüllt. Vetsoft wird nach
bestätigtem Stand bei mindestens drei Kunden im Praxisbetrieb eingesetzt.
Damit sind die in älteren Abschnitten noch als offen formulierten
Praxisprüfungen erledigt. Die Einträge bleiben als Darstellung des jeweils
damaligen Arbeitsstands erhalten.

## 22.12.2026 – UStVA-Vorbereitung

Unter `Abrechnung -> Umsatzsteuervoranmeldung` steht eine vorbereitende
Umsatzsteuerauswertung zur Verfügung. Sie wertet positive und negative
Zahlungsbeträge (`vs_bezahlt`) nach Zahlungdatum aus und verwendet für A und B
die in `vs_config` hinterlegten Steuersätze. Die Seite zeigt Brutto, Netto und
Umsatzsteuer je Satz sowie einen CSV-Export. Die amtliche ELSTER-Übermittlung
und Formularfelder sind bewusst nicht enthalten.

Die Seite und API sind durch die Berechtigung `can_view_umsatz` geschützt.
Anwenderdokumentation und Menüpunkt wurden aktualisiert.

## 19.12.2026 – Wunschliste Punkt 4: Heimtier-Rezepte (erledigt)

Die Praxis hat den Storno eines archivierten Rezepts und das anschließende
Löschen der verknüpften Medikamentenposition bestätigt. Punkt 4 ist im
vereinbarten Heimtierumfang abgeschlossen.

Amtliche Vorgaben und den bisherigen Funktionsumfang abgeglichen. Der erste
Schritt beschränkt sich auf Heimtiere, die nicht der Gewinnung von
Lebensmitteln dienen. In der Karteikarte entsteht eine fall- und
positionsgebundene Rezeptakte mit automatisch vergebener Nummer,
Besitzer-/Praxisexemplar, Ausdruck mit Unterschriftsfeld, Rezepturangaben,
optionaler Praxisvorlage sowie archiviertem HTML-Snapshot mit SHA-256-Prüfung.
Der Ausdruck ist keine elektronisch signierte Verschreibung. Als BtM
gekennzeichnete Präparate werden abgewiesen; dafür ist das amtliche
dreiteilige Formular vorgeschrieben.

Die Migration liegt in
`vs/tools/sql/2026-12-19_humanarzneimittel_rezept.sql`; die Fachquellen und
Abgrenzung stehen in [docs/humanarzneimittel-rezept.md](docs/humanarzneimittel-rezept.md).
JavaScript-Syntax und `git diff --check` bestanden. PHP-Lint und Laufzeitprüfung
konnten nicht ausgeführt werden: PHP ist auf dem Host nicht installiert und
der Zugriff auf den Docker-Socket wurde verweigert. Eine Praxisfreigabe bleibt
vor produktiver Nutzung erforderlich. Offen ist, ob BtM-Formularnummern und
Praxisexemplare zusätzlich in Vetsoft referenziert werden sollen.

## 19.12.2026 – Wunschliste Punkt 1: Bestandswarnung und optionale Blockade

Bestandswarnungen für Medikamente, Impfstoffe und Teilabgaben sind immer
aktiv und benötigen keine Bestätigung. Sie beruhen auf Zugängen,
Behandlungspositionen, manuellen Ausbuchungen und Teilpackungsanteilen.
Die Eingabe ist standardmäßig nicht blockiert. Die neue Praxiseinstellung
`lagerbestand_eingabe_sperren` kann unter Einstellungen → System → Lager
aktiviert werden; sie wird durch
`vs/tools/sql/2026-12-19_lagerbestand_eingabe_sperre.sql` angelegt.

`verfuegbar` steuert die Eingabe nicht. Nullbestand und Lagerbewegungen ändern
den Wert nicht mehr automatisch. Suchpfade und Standardbehandlungskataloge
filtern Medikamente und Impfstoffe nicht mehr anhand dieses Feldes.

Dokumentation: [Lagerbestand und Eingabewarnung](docs/lagerbestand.md).
18 gezielte Regressionstests für Karteikarte und Lagerbestand bestanden.
Alle sechs geänderten PHP-Dateien bestanden `php -l` im PHP-Container.

## 19.12.2026 – Wunschliste Schritt 2: Gewichtsverlauf

Bestand und Regressionstest geprüft. Die Karteikarten-API liefert positive
Behandlungsgewichte nach Datum und Behandlungs-ID; die Patientenkarte stellt
dieselben Einträge als Kurve und Tabelle mit Tagesdatum dar. Nach Änderung
oder Löschung einer Behandlung wird das Stammgewicht anhand des letzten
positiven Behandlungsgewichts neu berechnet. Einträge ohne Gewicht verändern
es nicht. `tests/test_kartei_gewicht.py` deckt Anlage, Änderung, Datumswechsel,
Löschung und Schutz des Stammwerts ab.

Keine fehlende technische Funktion festgestellt. Warnungen bei deutlichem
Gewichtsverlust oder Übergewicht sind bewusst nicht umgesetzt, weil
Grenzwerte und Anwendungsfälle noch nicht mit der Praxis fachlich vereinbart
sind. Die Entscheidung ist in [PLAN_WUNSCHLISTE.md](PLAN_WUNSCHLISTE.md)
dokumentiert. Eine erneute fachliche Abstimmung bleibt offen.

## 19.12.2026 – Wunschliste Punkt 3: Umwidmung

Bestandsabgleich abgeschlossen: Die fallbezogene Umwidmung wird je
Behandlungsposition erfasst. Medikament und Standardtext der Apothekenliste
werden übernommen; Indikation, tierärztliche Begründung, Tierart, Gewicht,
Grundlage und Prüfdatum können dokumentiert werden. Interne Dokumentation,
Rechnungstext und Belegtext sind getrennt. Die Ausgabezuordnung, erneutes
Öffnen und Erhalt der Dokumentation nach Storno sind durch
`test_umwidmung_pro_position_ohne_lagerzugang` und
`test_umwidmung_ausgaben_und_storno` in `tests/test_stamm_module.py` abgedeckt.
Der optionale Belegtext wird auf dem vorhandenen Beleg ausgegeben; ein
gesonderter Besitzerausdruck oder Praxisarchiv ist nicht Teil dieses Punkts.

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

## 19.12.2026 – TAM-Tierartwarnung bei Arzneimittelübernahme

- Die Karteikarten-Schnelleingabe gleicht bei vorhandener TAM-Packungszuordnung
  das aktuelle TAM-Katalogkennzeichen und Tierart-Flag gegen die Tierart des
  Patienten ab.
- Bei Abweichung wird eine Warnung angezeigt. Die fallbezogene
  Umwidmungsdokumentation öffnet mit TAM-Zulassungs-/Packungsschlüsseln,
  gelisteten Tierarten und einem editierbaren Prüftext. Der Server wiederholt
  den Abgleich beim Speichern und verlangt die Dokumentation.
- Unzugeordnete Präparate werden nicht als Abweichung bewertet; Vorschläge,
  eine allgemeine Bestandszuordnung und der zyklische TAM-Import bleiben offen.
- Die TAM-Liste bleibt ein Prüfhinweis; sie löst keine automatische
  Zulassungs- oder Umwidmungsentscheidung aus.

## 19.12.2026 – Rezept manuell starten und Medikamentenauswahl

- Ein Button in der Behandlungsleiste startet das Heimtier-Rezept unabhängig
  von Bestand oder Medikamentenposition.
- Medikamentenpositionen der Behandlung sind per Checkbox auswählbar;
  zusätzliche Arzneimittel lassen sich als Freitext ergänzen. Für jeden
  Eintrag wird wegen der individuellen Stärke, Menge und Dosierung ein
  separates Rezept archiviert.
- Freitextrezepte hängen direkt an der Behandlung; Rezeptdaten bleiben als
  unveränderlicher Snapshot gespeichert. `behposition_id` ist dafür optional.
- Die Migrationen `2026-12-19_humanarzneimittel_rezept.sql` und
  `2026-12-19_humanrezept_unabhaengig.sql` sind in `vetsoft` und `vetsoft_neu`
  angewendet und protokolliert. PHP-Syntax, JavaScript-Syntax und
  `git diff --check` sind erfolgreich.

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

## 19.12.2026 · Wunschliste 5 und 6

Punkt 5 wurde um den direkten Einstieg aus dem Verfallhinweis und
nachvollziehbare Gegenbuchungen ergänzt. Der Link auf der Startseite öffnet
das vorausgefüllte Formular für Impfstoffe und Medikamente. Bei Medikamenten
stammt das Verfalldatum aus den optionalen Angaben beim Wareneingang.
Abgänge werden je Artikel geführt, deshalb wird die tatsächlich vorhandene
Menge vor Ort geprüft. Im manuellen Formular sind für einen gewählten
Artikel nur Menge und Grund Pflicht. Korrekturen bleiben mit der
Ursprungsbuchung verknüpft.

Punkt 6 ist in der Karteikarte über **Bericht aus Historie erzeugen**
erreichbar. Kliniküberweisung, Versicherungsbericht und Labor-/Diagnosebericht
übernehmen vorhandene Angaben aus Stammdaten und Krankengeschichte. Der
Entwurf lässt sich ändern und als Textdatei herunterladen. Der Zeitraum gilt
für Behandlungen nach Behandlungstag und für Labor nach Befunddatum.
Freitextnotizen lassen sich für jede Ausgabe ein- oder ausschalten.

Die beiden SQL-Migrationen wurden in der Docker-Demo-Datenbank angewendet.
19 gezielte Regressionstests bestanden. In Chromium geprüft wurden der
Einstieg über einen Medikamenten-Verfallhinweis, Vorbelegung, Abbruch,
Ausbuchung, Gegenbuchung sowie das Erstellen, Ändern und Herunterladen aller
drei Berichtsvorlagen.

Die Berichtsentwürfe bieten zusätzlich eine A4-Druckvorschau und einen
direkten PDF-Download. Beide verwenden den bearbeiteten Entwurf. Die
Vorschau zeigt die PDF-Datei, die sich auch herunterladen lässt. Im Browser
mit einem mehrseitigen Bericht und einer nachträglichen Textänderung geprüft.

Bei der erweiterten Prüfung vor dem Push wurde in der Docker-Demo auch
`2026-12-19_umwidmung_grundlage_optional.sql` nachgezogen. Die manuell
angelegten Rezeptobjekte wurden der dortigen Anwendungsrolle zugeordnet.
Der Umwidmungstest deckt die Speicherung mit leeren optionalen Feldern ab.
