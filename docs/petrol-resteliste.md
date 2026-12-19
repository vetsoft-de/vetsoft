# 3.2 – Resteliste zum Petrol-Design

Stand 19.12.2026. Referenz für die Arbeitsseiten ist `vs/vs_office_inc/app.css`
mit `--bs-primary` (#086b69), `--vs-selected`, Karten, Fokus und Modalstilen.
Warnungen, Fehler und Erfolg behalten ihre Signalfarben.

## Erster Durchgang

Chromium mit Demo-Zugang, Fenster 390 × 844 (Smartphone), 768 × 1024
(Tablet) und 1440 × 900 (Desktop). Geprüft wurden Start, öffentliche Anmeldung
und alle 36 PHP-Hauptseiten mit direkter Einbindung von app.css.
Gemessen wurde `document.documentElement.scrollWidth - innerWidth` nach
dem Laden und Ändern der Fenstergröße. Einziger positiver Wert vor der
Korrektur waren 9 px bei Preislisten auf dem Tablet. Lokales Scrollen in
Tabellen, abgeschnittene Inhalte, Berechtigungen und geöffnete Dialoge
werden von dieser Messung nicht erfasst.

## Erledigte Befunde

Nachprüfung aller fünf geänderten Seiten bei 390, 768, 992 und 1440 px
Breite ergab jeweils 0 px horizontalen Seitenüberlauf.

| Modul und Ansicht | Befund | Umsetzung |
|---|---|---|
| Preislisten, Kategorieauswahl | Vier Spalten ab 768 px lassen zu wenig Platz für Standardbehandlungen | Spalten erst später verdichten und lange Wörter umbrechen |
| Besitzer- und Patientenkarte | Gruppensymbole und Kennzahlen verwenden #0d6efd | Primärfarbe übernehmen |
| Patientenkarte, Gewicht | Kurve und Messpunkte verwenden #0d6efd | SVG an Primärfarbe binden |
| Lagerbestand, Kennzahlen und Bestellung, Status 1 | Lokales Bootstrap-Blau | Primärfarbe übernehmen |

## Umgestellte Dialoge nach Modul

Nachtrag zur Bestandsaufnahme für alle drei Fenstergrößen – In stamm.js kommen Präparateingabe, Einzel- und Sammellöschung mit Referenzwarnungen hinzu.

29 Bestätigungen verwenden jetzt `confirmText`. Der gemeinsame Dialog
maskiert dynamische Texte, erhält Zeilenumbrüche und fokussiert zuerst
„Abbrechen“. Zwei Eingabeformulare für Terminarten und Präparate prüfen
die Bezeichnung vor dem Anlegen. Beim Schließen kehrt der Fokus zum
Auslöser zurück. Die öffentliche Aufnahme und die Schaltflächen zum
Anlegen nutzen jetzt den Petrolton der Arbeitsseiten.

| Priorität | Modul | Dialog oder Aktion |
|---|---|---|
| 1 | Karteikarte, Leistungen | Position samt Umwidmungsdokumentation löschen |
| 1 | Kasse, Kassenbewegung, DSFinV-K | Abschluss oder Bewegung stornieren, Abschlüsse eines Zeitraums ersetzen |
| 1 | Termine | Neue Terminart per Formular eingeben |
| 2 | Stammdaten | Lieferant, Benutzer, Standardbehandlung oder einzelne Position entfernen |
| 2 | Wartezimmer, Aufgaben, Bestellung | Eintrag, Aufgabe oder Bestellung löschen |
| 2 | Labor und Röntgen | LDT- und scil-vIP-Datei löschen, Röntgenimport bestätigen, Worklist-Auftrag löschen |
| 2 | Kommunikation und Wissen | Impferinnerung als versendet markieren, Serienbriefvorlage oder Wissenseintrag löschen |
| 2 | Einstellungen und Migration | Standardwert wiederherstellen, Demo zurücksetzen oder aktivieren, Migration und Datenkorrekturen bestätigen |

## Nachprüfung in Chromium

- 38 Einstiegsansichten bei 390 × 844, 768 × 1024 und 1440 × 900 px
  erneut geladen und Bildschirmbilder verglichen. Kein horizontaler
  Seitenüberlauf. Karteikarte, Besitzer- und Patientenkarte zusätzlich
  mit einem Demo-Datensatz bei allen drei Breiten ohne Seitenüberlauf.
- Login von `vetsoft_neu` bei allen drei Breiten ohne Seitenüberlauf.
- Bei 390 px im Terminkalender einen neuen Termin geöffnet, das Formular
  für die Terminart aufgerufen und mit Escape geschlossen. Fokus wieder
  auf „Neue Terminart anlegen“.
- `python3 tests/petrol_dialoge.py` mit Playwright und Chromium prüft
  ohne Datenbank die beiden Dialogtypen bei den drei Größen und 1024 × 768.
  Alle 20 Fälle bestanden. Geprüft sind lange Texte, HTML als Text,
  sichtbare Fußzeile, Startfokus, Escape, Enter, Bestätigen, leere Eingabe,
  getrimmte Rückgabe und Fokusrückgabe.
- Im Demo-Zugang waren Verwaltung, Serienbriefe, Röntgenimport,
  Laborimporte, Zahlungseingänge, DSFinV-K und Umsatzbilanz gesperrt.
  Die öffentliche Aufnahme zeigte einen Hinweis. Die Breitenmessung
  dieser Seiten erfasst nur den jeweils sichtbaren Zustand.

## Abschlussprüfung auf vetsoft_neu

Die aktive Datenbank wurde im Migrationstool überprüft. Start und 36
Arbeitsseiten wurden mit Praxiszugang bei 390, 768, 1024 und 1440 px
geprüft. Preislisten und Impferinnerungen wurden nach einem Zeitlimit
erneut geladen. Nach der Korrektur blieben alle Seiten bei 0 px
horizontalem Seitenüberlauf. Das Testtool sperrt Testläufe auf der
Praxisdatenbank planmäßig.

- Migrationen ragten bei 390 px um 545 px und bei 768 px um 167 px über
  das Fenster hinaus. Die Tabelle verwendet feste Spalten, umbrechende
  Dateinamen und Statusangaben sowie gestapelte Zellen auf Smartphones.
  Die SQL-Vorschau scrollt lokal. Alle vier Reiter nachgeprüft.
- Einstellungen mit neuer Variable und Rücksetzdialog geprüft. Escape
  schloss den Dialog und stellte den Fokus wieder her.
- Zahlungseingänge mit Export und Buchungszeitraum, beide Layouts im
  Vorschaufenster sowie die aus einer Rechnung geöffnete Karteikarte
  blieben innerhalb der Fensterbreite. Keine PDF-Ausgabe oder Buchung.
- Die Messung gilt für die geöffneten Zustände. Die folgenden fachlichen
  Bedienabläufe sind keine vollständig ausgeführte Regressionstestsuite.

## Prüfkatalog für die fachliche Abnahme

Die folgenden Punkte sind Prüffälle. Für jeden Fall zusätzlich am Desktop
Fokus, Kontrast, Auswahl und Fehlermeldungen prüfen.

| Modul und Ansicht | Smartphone | Tablet |
|---|---|---|
| Login, Einrichtung, Start, Info und Datenbank | Formulare, lange Meldungen, Menü öffnen | entry.css und gemeinsame Kopfzeile vergleichen |
| Öffentliche Aufnahme und Eingang | Eigene Akzentfarbe #1f7a6d beurteilen, Tastatur und Formularende prüfen | Eingabe und Übernahme im Querformat |
| Suche, offene Behandlungen, Besitzer und Patienten | Lange Namen und Wechsel zwischen Liste und Details | Auswahl, Kennzahlen und Gewichtskurve |
| Karteikarte | Behandlung, Medikamente, Umwidmung und Sammelzahlung mit Tastatur | Dokumente, Labor und Röntgen mit geöffneten Details |
| Antibiotika-Meldung | Zuordnungsvorschläge und amtliche Packung mit langen Namen | Scrollen im Dialog und erreichbare Fußzeile |
| Rechnungen und Zahlungseingänge | Rest ausbuchen, Zahlung und Storno mit Fehlermeldung | Beide Druckvorschauen, Filter und Positionsübernahme |
| Stammdaten, Lager, Bestellung und Verfügbarkeit | Positionseditor und lange Artikelbezeichnungen | Listenbreite, Status und Aktionsleisten |
| Kasse, Bewegungen, DSFinV-K und Umsatzbilanz | Zeitraum und Beträge mit passender Berechtigung | Breite Tabellen und Exportaktionen |
| Termine, Wartezimmer und Aufgaben | Tageswechsel und Bearbeitung | Kalender und lange Einträge im Querformat |
| Importe und Worklist | Lange Dateinamen und Fehlertexte | Zuordnung und Vorschau |
| Serienbriefe, Impferinnerungen, Wissen, Weblinks und Welpenrechner | Editor, Linkumbruch und Diagramm | Listen und Vorschau nebeneinander |
| Einstellungen, Migration und Testtool | Lange Protokollzeilen und Schaltflächen | Bestätigungen mit langen Datenbanknamen |

Für die Abnahme auch echte Touchgeräte mit Bildschirmtastatur verwenden.
