# Vetsoft Office

Freie Praxisverwaltung für Tierarztpraxen: Karteikarte, Abrechnung, Kasse, Termine und
Stammdaten im Browser. PHP und PostgreSQL im Backend, Vue 3 und Bootstrap 5 im Frontend.
Empfohlen wird der Betrieb in Docker unter Linux; ohne Docker läuft es auch direkt unter Linux oder Windows.

*Free practice management software for veterinary clinics (German user interface).
Licensed under the GNU GPL, version 2 or later.*

![Startbildschirm der Lernversion](vs/hilfe/img/handbuch/01_startbildschirm.png)

## Was Vetsoft kann

Vetsoft startet als **Basisversion**, die jede Praxis ohne Zusatzgeräte und Zusatzverträge
betreiben kann:

- **Karteikarte:** Besitzer und Patienten, Behandlungen mit Leistungen, Medikamenten und
  Gebühren, Dokumente, Röntgen-Reiter, Laborwerte, Krankengeschichte
- **Praxisalltag:** Wartezimmer, Terminkalender mit Abwesenheiten, Aufgaben, Bestellungen,
  Lagerbestand, Impferinnerungen, Serienbriefe, Wissensdatenbank
- **Abrechnung:** Rechnungsdruck als PDF, E-Rechnung (ZUGFeRD/XRechnung), Mailversand,
  Zahlungen, Storno, Sammelrechnung, Kasse und Kassenbuch, Umsatzlisten
- **Stammdaten und Verwaltung:** Leistungen, Medikamente, Textbausteine, Benutzer und Rechte,
  Einstellungen, Migrationstool, Lernversion mit Beispieldaten

https://github.com/user-attachments/assets/7124eb40-6b35-43c5-b7a8-c9db73f02214

*Rundgang durch die Basisfunktionen (knapp zweieinhalb Minuten, ohne Ton, mit Untertiteln):
Karteikarte suchen, Behandlung und Leistungen erfassen, bezahlen, Wartezimmer, Termine,
Aufgaben, Abrechnung und Stammdaten.*

Dazu kommen **Erweiterungsmodule**, die man je Praxis nach Bedarf einschaltet:

| Modul | Wofür |
|---|---|
| TSE und DSFinV-K (Fiskaly) | Kassensicherung nach KassenSichV und Datenexport für die Kassenprüfung |
| Laborgeräte und Fremdlabor | Vet-ABC/Reflovet-Schnelleingabe, scil vIP, LDT-Import vom Einsendelabor |
| Röntgen | Bildübernahme aus Konica Minolta ImagePilot und QuantorDentVet, Röntgen-Worklist (GDT) |
| Antibiotika-Meldung | Meldung an die HI-Tier-Datenbank (TAMG) |
| Notdienst-Tablet | Neukund:innen erfassen ihre Daten selbst auf einem Kiosk-Tablet |

Die Module werden unter *Stammdaten → Verwaltung → Einstellungen*, Gruppe *System → Module*
ein- und ausgeblendet. Was ohne Einrichtung bei einer neuen Installation sichtbar ist, steht in
[INSTALL.md](INSTALL.md#nach-der-installation-erweiterungsmodule-einschalten).

Die Bestandswarnung bei Medikamenten und Impfstoffen ist stets aktiv. Eine
optionale Eingabesperre kann unter *Stammdaten → Verwaltung → Einstellungen →
System → Lager* eingeschaltet werden; standardmäßig bleibt die Eingabe möglich.
Details: [Lagerbestand und Eingabewarnung](docs/lagerbestand.md).

![Karteikarte mit Behandlungen](vs/hilfe/img/handbuch/03_karteikarte_kopf.png)

## Schnellstart

Empfohlen ist **Docker unter Linux**: Voraussetzung ist nur Docker mit Compose-Plugin, alles
andere (PostgreSQL, PHP, nginx, Node.js) läuft in Containern.

```bash
git clone https://github.com/vetsoft-de/vetsoft.git
cd vetsoft
./install-linux.sh
```

Details, Bedienung und Updates in [INSTALL.md](INSTALL.md#docker-unter-linux-empfohlen).

Ohne Docker gibt es Setup-Skripte, die alles direkt auf dem System einrichten (für Lern- und
Testinstallationen):

- **Linux:** `./setup-linux-native.sh`, Details in [LINUX-NATIVE.md](LINUX-NATIVE.md)
- **Windows:** `.\setup-windows.ps1`, Details in [WINDOWS.md](WINDOWS.md)

Danach im Browser `http://127.0.0.1:8080/home/login_form.php` öffnen. Die **Lernversion**
mit Beispieldaten meldet sich mit `vetsoft` / `vetsoft` an. Von dort aus richtet man auch die
eigene Praxis ein.

Für den Praxisbetrieb gehören außerdem die Härtung (eigene Datenbank-Rolle, Sicherung, HTTPS)
und eine regelmäßige Datensicherung dazu, siehe
[INSTALL.md](INSTALL.md#härtung-und-sicherung) und
[integrationen/haertung/](integrationen/haertung/README.md).

## Dokumentation

| Für wen | Wo |
|---|---|
| Praxis | Anwenderhandbuch in der Anwendung (*Information → Hilfe (Anwenderhandbuch)*), Quelle [vs/hilfe/handbuch.html](vs/hilfe/handbuch.html) |
| Installation und Betrieb | [INSTALL.md](INSTALL.md), [LINUX-NATIVE.md](LINUX-NATIVE.md), [WINDOWS.md](WINDOWS.md), [integrationen/](integrationen/README.md) |
| Entwicklung | [ARCHITEKTUR.md](ARCHITEKTUR.md), [tests/README.md](tests/README.md) |
| Erweiterungsmodule | [docs/](docs/), Übersicht in [ARCHITEKTUR.md](ARCHITEKTUR.md#erweiterungsmodule) |
| Sicherheit | [SECURITY.md](SECURITY.md) |

## Entwicklung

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

## Sicherheitslücken melden

Bitte nicht öffentlich als Ticket, sondern vertraulich, siehe [SECURITY.md](SECURITY.md).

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

Projektseite: <http://www.vetsoft.de/>
