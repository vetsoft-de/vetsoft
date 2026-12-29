# Vetsoft Office – Tierarzt Software kostenlos und Open Source

**Vom Wartezimmer bis zur Rechnung. Vom Gewichtsverlauf bis zur Kliniküberweisung.**

Wer Tierarzt Software kostenlos sucht, findet in Vetsoft Office eine kostenlose
Open-Source-Praxissoftware für die deutschsprachige Tierarztpraxis. Sie verbindet
digitale Patientenakten, Terminplanung, Rückrufe, Medikamentenlager und Abrechnung
inklusive E-Rechnung (ZUGFeRD/XRechnung) in einer Browser-Anwendung. Die
Basissoftware ist lizenzkostenfrei und lässt sich selbst hosten, ohne Pflichtabo.
Für den Praxisbetrieb wird Linux mit Docker empfohlen; Lern- und Testinstallationen
sind auch nativ unter Linux und Windows möglich. Optionale externe Dienste können
Kosten verursachen. Vetsoft wird seit über 20 Jahren in Tierarztpraxen eingesetzt
und wurde 2026 modernisiert.

**[Mit Beispieldaten ausprobieren](#schnellstart)** ·
[Tierarzt Software kostenlos: Funktionen und Installation](https://www.vetsoft.de/Hp/) ·
[Video-Rundgang](#vetsoft-in-aktion) ·
[Neue Praxisfunktionen](#neu-für-den-praxisalltag) ·
[Installation für den Praxisbetrieb](INSTALL.md)

**Veterinary practice management software**

Vetsoft Office is free, open-source, self-hosted veterinary practice management software
with a German user interface. It includes electronic patient records, scheduling,
medication inventory, billing and invoicing. The backend uses PHP and PostgreSQL.
Licensed under the GNU GPL, version 2 or later.

[Official project website / Offizielle Projektseite](https://www.vetsoft.de/) ·
[Historisches Projekt auf SourceForge](https://sourceforge.net/projects/vetsoft/)

![Startbildschirm der Lernversion](vs/hilfe/img/handbuch/01_startbildschirm.png)

## Neu für den Praxisalltag

Diese Funktionen und Erweiterungen gehören zur neuen Version. Die verlinkten
Anleitungen und Screenshots zeigen den aktuellen Stand auf GitHub.
[Neue Version ansehen](https://github.com/vetsoft-de/vetsoft/tree/69856d3)

- **Rückrufe und Nachkontrollen zuverlässig im Blick.** Aus einer Behandlung einen
  Rückruf mit Fälligkeitsdatum und Grund anlegen. Die Karteikarte zeigt die offenen
  Einträge des Tieres, die Startseite bündelt sie unter *Heute dran*. Das
  Rückrufbrett ordnet nach überfällig, heute, sieben Tage und später; Erledigen,
  Nicht erreicht, Vertagen und Wiederöffnen bleiben mit Ergebnis, Bearbeiter und
  Verlauf nachvollziehbar. [Rückrufe und Nachkontrollen](https://github.com/vetsoft-de/vetsoft/blob/69856d3/docs/rueckruf.md)
- **Kliniküberweisungen und Berichte aus der Patientenakte.** Zeitraum und Inhalte
  auswählen, den Entwurf bearbeiten und als PDF, bearbeitbares Word-Dokument
  (DOCX) oder Text ausgeben oder bei der Behandlung ablegen. Es gibt Vorlagen für
  Kliniküberweisungen, Versicherungsberichte und Labor-/Diagnoseberichte.
  [Berichte aus der Patientenhistorie](https://github.com/vetsoft-de/vetsoft/blob/69856d3/vs/hilfe/handbuch.html#bericht-aus-historie)
- **Heimtier-Rezepte direkt aus der Behandlung.** Arzneimittel aus der Behandlung
  übernehmen oder frei erfassen, Besitzer- und Praxisexemplar drucken und das
  Rezept später im Archiv wieder aufrufen. Auch ein Storno mit Begründung bleibt
  dort nachvollziehbar. [Heimtier-Rezepte](https://github.com/vetsoft-de/vetsoft/blob/69856d3/docs/humanarzneimittel-rezept.md)
- **Umwidmungen am konkreten Fall dokumentieren.** Die Dokumentation bleibt an
  der Medikamentenposition auffindbar. Rechnung und Beleg haben jeweils eigene
  Hinweistexte. [Umwidmung erfassen und ausgeben](https://github.com/vetsoft-de/vetsoft/blob/69856d3/vs/hilfe/handbuch.html#humanarzneimittel-fallbeschreibung)
- **Medikamentenlager mit Chargen, Verfall und Teilmengen.** Die Erfassung warnt
  bei zu geringem Bestand und kann die Eingabe auf Wunsch sperren. Abgelaufene
  oder beschädigte Ware lässt sich ausbuchen und bei Bedarf nachvollziehbar
  gegenbuchen. [Lagerbestand](https://github.com/vetsoft-de/vetsoft/blob/69856d3/docs/lagerbestand.md)
- **Doppelte Präparate gezielt zusammenführen.** Das Migrationstool schlägt
  passende Einträge vor. Die Praxis prüft jede Zusammenführung einzeln.
  Vorhandene Abgabeeinheiten und die zugehörigen Vorgänge bleiben erhalten.
  [Präparate bereinigen](https://github.com/vetsoft-de/vetsoft/blob/69856d3/vs/hilfe/handbuch.html#migrationstool)
- **Rechnungsübersicht mit Filtern und Druckvorschau.** Rechnungen nach Suchbegriff,
  Status und Zeitraum finden und beide Drucklayouts vor der Buchung prüfen.
- **Steuern und Buchhaltung klar getrennt.** Die Umsatzsteuer-Übersicht zeigt
  steuerbare Umsätze nach Ist- oder Soll-Versteuerung und den Steuersätzen A/B
  samt CSV-Export. Für die Übergabe an die Buchhaltung stehen das
  ADDISON-Buchhaltungsjournal, getrennte Zahlungseingangs-Exporte für DATEV EXTF
  und Lexware sowie frei konfigurierbare CSV-Exportprofile bereit. Eine amtliche
  ELSTER-Übermittlung ist nicht enthalten; die Exporte sind kein vollständig
  ausgeglichener Buchungsstapel. [Steuern und Buchhaltung](https://github.com/vetsoft-de/vetsoft/blob/69856d3/docs/konzept-steuern-buchhaltung.md)
- **Gewichtsverlauf auf einen Klick.** Die Patientenkarte zeigt Freigänger-Kennzeichen,
  Chipnummer und das letzte Messdatum. Ein Klick aufs Gewicht öffnet die Kurve
  mit der Veränderung zur vorherigen Messung. [Gewichtshistorie](https://github.com/vetsoft-de/vetsoft/blob/69856d3/vs/hilfe/handbuch.html#gewichtshistorie)

![Bearbeitbarer Entwurf einer Kliniküberweisung mit Druckvorschau und PDF-Ausgabe](https://raw.githubusercontent.com/vetsoft-de/vetsoft/69856d3/vs/hilfe/img/handbuch/04c_bericht_entwurf.png)

## Von der Anmeldung bis zum Tagesabschluss

Die Basisversion deckt den Praxisalltag ohne Zusatzgeräte und Zusatzverträge ab.

| Bereich | Was Vetsoft Office bietet |
|---|---|
| Patienten und Behandlungen | Besitzer- und Patientensuche, Krankengeschichte, Diagnosen, Leistungen und Gebühren, Medikamente und Impfungen, Befunde, Röntgen und Dokumente in der Karteikarte; Gewichtsverlauf, Heimtier-Rezepte, Umwidmungen sowie bearbeitbare Berichte und Kliniküberweisungen als PDF, DOCX oder Text |
| Empfang und Terminplanung | Wartezimmer, Terminkalender mit Abwesenheiten, Rückrufbrett mit Nachkontrollen, Aufgaben, Impferinnerungen, Serienbriefe |
| Rechnungen und Zahlungen | Rechnungen nach Suchbegriff, Status und Zeitraum finden, zwei Drucklayouts vor der Buchung prüfen, PDF und E-Rechnung (ZUGFeRD/XRechnung), Mailversand, Sammelrechnungen, Zahlungen und Storno |
| Steuern und Buchhaltung | Umsatzsteuer-Übersicht für Ist- und Soll-Versteuerung mit CSV-Export sowie getrennte Exportwege für ADDISON-Journal, DATEV EXTF, Lexware und eigene CSV-Profile |
| Kasse und Verwaltung | Kasse, Kassenbuch und Umsatzlisten, Bestellungen, Leistungs- und Medikamentenkatalog, Textbausteine, Wissensdatenbank, Benutzer und Rechte |

## Vetsoft in Aktion

Der Video-Rundgang zeigt in rund zweieinhalb Minuten den Weg von der Karteikarte
über Behandlung und Terminplanung bis zur Abrechnung. Das Video hat Untertitel
und läuft ohne Ton.

https://github.com/user-attachments/assets/7124eb40-6b35-43c5-b7a8-c9db73f02214

## Erweiterungen passend zur Praxisausstattung

| Modul | Wofür |
|---|---|
| TSE und DSFinV-K (Fiskaly) | Kassensicherung nach KassenSichV und Datenexport für die Kassenprüfung |
| Laborgeräte und Fremdlabor | Vet-ABC/Reflovet-Schnelleingabe, scil vIP, LDT-Import vom Einsendelabor |
| Röntgen | Bildübernahme aus Konica Minolta ImagePilot und QuantorDentVet, Röntgen-Worklist (GDT) |
| Antibiotika-Meldung (HI-Tier) | Amtliche TAM-Arzneimittelliste importieren, Packungen mit Zuordnungsvorschlägen abgleichen, Meldungen in der Vorschau prüfen und getrennt an Test- oder Produktivsystem senden |
| Notdienst-Tablet | Neukund:innen erfassen ihre Daten selbst auf einem Kiosk-Tablet |

Die Anzeige der Module lässt sich unter *Stammdaten → Verwaltung → Einstellungen*
in der Gruppe *System → Module* steuern.
[Module einrichten](INSTALL.md#nach-der-installation-erweiterungsmodule-einschalten) ·
[HI-Tier und Arzneimittel-Zuordnung](docs/antibiotika-meldung.md)

## Schnellstart

Die **Lernversion mit Beispieldaten** ist der schnellste Einstieg. Unter Linux
braucht sie Docker mit Compose-Plugin. PostgreSQL, PHP, nginx und Node.js laufen
in Containern.

```bash
git clone https://github.com/vetsoft-de/vetsoft.git
cd vetsoft
./install-linux.sh
```

Anschließend die [lokale Lernversion](http://127.0.0.1:8080/home/login_form.php)
öffnen und mit `vetsoft` / `vetsoft` anmelden.

Für Lern- und Testinstallationen ohne Docker gibt es zwei Setup-Skripte.

- **Linux:** `./setup-linux-native.sh`, Details in [LINUX-NATIVE.md](LINUX-NATIVE.md)
- **Windows:** `.\setup-windows.ps1`, Details in [WINDOWS.md](WINDOWS.md)

Für den **Praxisbetrieb** empfehlen wir Linux mit Docker. Die Installationsanleitung
beschreibt die Einrichtung einer eigenen Praxisdatenbank, HTTPS, Datensicherung
und Updates. [Installation und Updates](INSTALL.md#docker-unter-linux-empfohlen) ·
[Härtung und Sicherung](INSTALL.md#härtung-und-sicherung)

## Dokumentation

| Für wen | Wo |
|---|---|
| Praxis | Anwenderhandbuch in der Anwendung (*Information → Hilfe (Anwenderhandbuch)*), Quelle [vs/hilfe/handbuch.html](vs/hilfe/handbuch.html) |
| Installation und Betrieb | [INSTALL.md](INSTALL.md), [LINUX-NATIVE.md](LINUX-NATIVE.md), [WINDOWS.md](WINDOWS.md), [integrationen/](integrationen/README.md) |
| Entwicklung | [ARCHITEKTUR.md](ARCHITEKTUR.md), [tests/README.md](tests/README.md) |
| Erweiterungsmodule | [docs/](docs/), Übersicht in [ARCHITEKTUR.md](ARCHITEKTUR.md#erweiterungsmodule) |
| Sicherheit | [SECURITY.md](SECURITY.md) |

## Entwicklung

Vetsoft Office verwendet **PHP und PostgreSQL** im Backend sowie **Vue 3 und
Bootstrap 5** im Frontend.

- Kein Build-Schritt: Seiten sind PHP-Dateien mit Vue 3 aus `vs/node_modules`, jedes Modul als
  Paar `<modul>.php` (Seite) und `<modul>-api.php` (JSON-API). Aufbau und Regeln in
  [ARCHITEKTUR.md](ARCHITEKTUR.md).
- Tests: eine pytest-Suite gegen die laufenden APIs (`tests/`). Schnellprüfung vor jedem Commit:

  ```bash
  bash ci/run.sh
  ```

  Sie prüft PHP- und Shell-Syntax, ob neue SQL-Abfragen ohne Parameter dazugekommen sind, die
  Härtung und `composer audit`. Mit `--voll` läuft zusätzlich die ganze Suite.
- Datenbankänderungen kommen als Migration nach `vs/tools/sql/` und werden über das
  Migrationstool eingespielt.

## Mitmachen

Sie haben einen Vorschlag aus dem Praxisalltag oder einen Fehler gefunden?
Beschreiben Sie Ihren Anwendungsfall auf GitHub. Wenn Ihnen das Projekt gefällt,
hilft ein Stern dabei, Vetsoft Office sichtbarer zu machen.
[Vorschlag oder Fehler melden](https://github.com/vetsoft-de/vetsoft/issues) ·
[Vetsoft Office auf GitHub](https://github.com/vetsoft-de/vetsoft)

Sicherheitslücken bitte vertraulich melden. [Hinweise zur Meldung](SECURITY.md)

## Geschichte

Vetsoft Office wurde in den 90er-Jahren von Dr. Norbert Klumpp, Tierarzt in Andernach, begonnen,
zunächst mit Delphi. Ab der Jahrtausendwende stellte er das Programm auf Linux, PHP und
PostgreSQL um. Seine Absicht war eine kostenfreie Software, mit der Kolleginnen und Kollegen
ihre Praxis digital führen können, ohne von Pharmafirmen oder kommerziellen
Softwareherstellern abhängig zu sein. Nach seinem Tod führt ein Opensource-Team das Projekt
weiter. 2026 wurde die Oberfläche komplett erneuert.

## Lizenz

GNU General Public License, Version 2 oder (nach Wahl) jede spätere Version, siehe
[LICENSE](LICENSE).

Copyright © 2005–2013 Dr. Norbert Klumpp, © seit 2013 Dirk Walter, Klaus Munsteiner,
Markus Angeli und weitere Mitwirkende. Mitgelieferte Fremdbibliotheken (z. B. TinyMCE,
TCPDF, FPDI) stehen unter ihren eigenen Lizenzen, siehe die jeweiligen Ordner.

[Projektseite von Vetsoft Office](https://www.vetsoft.de/)
