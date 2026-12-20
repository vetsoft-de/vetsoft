# Kunden-Rollout der Vetsoft-Wunschliste

## Umfang und Freigabestand

Die Einführung umfasst Bestandswarnung und optionale Eingabesperre, Gewichtsverlauf, fallbezogene Umwidmung, Heimtier-Rezepte, Lagerausbuchung mit Gegenbuchung und die drei Berichte aus der Patientenhistorie. Die aktuelle Rechnungsübersicht, Kasse, Berechtigungen und eingerichtete Geräte sind Teil der Regression. Die KI-Leitplanke aus Punkt 7 ist eine Produktanforderung für spätere Arbeiten. [Wunschlistenplan](../PLAN_WUNSCHLISTE.md) · [Prüfprotokolle](../FORTSCHRITT.md)

Die Installationsbasis ist Commit `17936dc` (3.6). Die Wunschlistenänderungen bauen darauf auf. Vor dem Pilot legt die Release-Verantwortung einen vollständigen, reproduzierbaren Kandidaten fest und erfasst Commit-ID, optionalen Release-Tag, Abhängigkeiten, Migrationsliste und Prüfergebnisse. Die Veröffentlichung auf GitHub `main` ist ein eigener Schritt. Die Pilotfreigabe erfolgt nach der Abnahme. Pilot und spätere Wellen verwenden denselben freigegebenen Stand. Nach Korrekturen wird der neue Kandidat erneut auf einem Praxisklon geprüft.

## Installationswege und Vorbereitung je Praxis

- **Linux mit Docker** ist der dokumentierte Produktionsweg. Bei Neuinstallationen gilt die Linux-Anleitung. Beim Update die freigegebene Revision bereitstellen, Web- und PHP-Container gemäß Installationsanleitung neu erzeugen, Composer-Abhängigkeiten installieren und SQL separat über das Migrationstool anwenden. Praxiszugriff bleibt bis zur Abnahme gesperrt. [Installation und Updates](../INSTALL.md#bedienung)
- **Docker unter Windows mit WSL2** verwendet denselben Docker-Ablauf aus dem Linux-Dateisystem. Bei einem vorhandenen WSL-Standort zusätzlich Neustart, automatischen Wiederanlauf und Datenpfade prüfen. [WSL2](../INSTALL.md#docker-unter-windows-wsl2)
- **Native Setups unter Linux und Windows** richten die Lernversion ein und spielen dort Migrationen ein. Sie eignen sich für Schulung und Tests. Bereits abweichend betriebene Produktivinstallationen brauchen einen eigenen, auf einem Klon erprobten Update- und Restore-Ablauf. Der Windows-11-Test auf Home und Pro ist offen. [Linux nativ](../LINUX-NATIVE.md) · [Windows](../WINDOWS.md) · [Stand 3.6](../FORTSCHRITT.md#19122026--36-dokumentation-und-windows-installation)
- **Übernahme einer alten Kunden-DB** als eigenen Schritt auf einer Kopie proben. Schema, Suchpfad, Eigentümer, Anwendungsrechte und Konfiguration vor dem Feature-Update kontrollieren. [Übernahme alter Kunden-DBs](../integrationen/haertung/README.md#alte-kunden-db-übernehmen-kunden-db-migrationsh) · [Importbefund vetsoft_neu](../integrationen/vetsoft-neu-dbeaver-import.md)

IT erfasst je Standort bisherigen Commit, Betriebsart, aktive DBs, Module, Schnittstellen, Geräte und Druckwege. Die Praxisleitung bestätigt Wartungsfenster, Ansprechpersonen und zulässige Unterbrechung. Praxis- und Lern-DB eindeutig zuordnen und den tatsächlichen DB-Namen sowie das Anwendungsschema prüfen. Bei einer Instanz mit beiden Datenbanken muss der gemeinsame Code gegen beide laufen. [Datenbank-Dualität](../ARCHITEKTUR.md#datenbank-dualität-vetsoft-vs-vetsoft_neu)

## Sicherung und Wiederanlauf

Vor dem Fenster den vollständigen Restore auf einem getrennten System proben und Dauer, Login, Rechte, Dokumentzugriff und Stichproben zu Karteikarte, Rechnung und Kasse festhalten. Im Wartungsfenster Schreibzugriffe einschließlich Importe, Jobs und Geräteübergaben anhalten. Je aktiver DB einen konsistenten Dump erstellen. Passende Kopien von `vsdata` mit Dokumenten und angebundenen Ablagen, Standortkonfiguration, Compose-Dateien, benötigten Zugangsdaten und dem bisherigen Softwarestand gesichert vorhalten. Dump, Datenpfade und Zeitpunkt im Standortprotokoll erfassen. Praxiskopien geschützt ablegen und für Tests von produktiven Sendewegen trennen. [Sicherung und Wiederherstellung](../integrationen/haertung/README.md#sicherung-und-wiederherstellung)

## Migrationen je aktiver Datenbank

Als Systemadministrator **Stammdaten → Verwaltung → Migrationstool** öffnen. Vor jeder Serie den Datenbankwechsel im Menü kontrollieren und den Migrationsstatus sowie Tabellen, Spalten, Constraints und Konfigurationswerte prüfen. Ältere offene Migrationen gegen den tatsächlichen Ausgangsstand und den freigegebenen Kandidaten abgleichen und benötigte Vorläufer zuerst anwenden. Bei aktiv genutzten Schnittstellen gehören dazu je nach Ausgangsstand die vorhandenen Kalender-, Geräte-, HI-Tier-, Abrechnungs- und TSE-Migrationen. Neukunden- und Beispieldaten-SQL nur für den jeweils vorgesehenen Datensatz verwenden. [Migrationstool](../vs/hilfe/handbuch.html#migrationstool) · [SQL-Verzeichnis](../vs/tools/sql/)

Für den Wunschlistenstand und die Modulschalter gilt diese Reihenfolge. Bereits verifizierte Schritte werden übersprungen.

| Reihenfolge | Datei | Kontrolle |
| --- | --- | --- |
| 1 | [2026-11-28_module_schalter.sql](../vs/tools/sql/2026-11-28_module_schalter.sql) | Acht Modulwerte prüfen. Vorhandene Einstellungen bleiben erhalten. Laborgeräte und LDT werden anhand vorhandener Laborwerte vorbelegt. |
| 2 | [2026-12-17_vs_lager_ausbuchung.sql](../vs/tools/sql/2026-12-17_vs_lager_ausbuchung.sql) | Basistabelle und Artikelindex vorhanden. |
| 3 | [2026-12-17_vs_umwidmung.sql](../vs/tools/sql/2026-12-17_vs_umwidmung.sql) | Präparatefelder, Falldokumentation, Ausgabetexte und Positionsbezug vorhanden. |
| 4 | [2026-12-19_humanarzneimittel_rezept.sql](../vs/tools/sql/2026-12-19_humanarzneimittel_rezept.sql) | Rezeptakte, Sequenz und Vorlagenkonfiguration vorhanden. |
| 5 | [2026-12-19_humanrezept_storno.sql](../vs/tools/sql/2026-12-19_humanrezept_storno.sql) | Stornofelder vorhanden. |
| 6 | [2026-12-19_humanrezept_unabhaengig.sql](../vs/tools/sql/2026-12-19_humanrezept_unabhaengig.sql) | Rezept kann ohne Positionsbezug gespeichert werden. Die Spalte kann in neu angelegten Tabellen bereits optional sein. |
| 7 | [2026-12-19_lager_ausbuchung_gegenbuchung.sql](../vs/tools/sql/2026-12-19_lager_ausbuchung_gegenbuchung.sql) | Charge, Verfallsdatum und eindeutige Gegenbuchungsverknüpfung vorhanden. |
| 8 | [2026-12-19_lagerbestand_eingabe_sperre.sql](../vs/tools/sql/2026-12-19_lagerbestand_eingabe_sperre.sql) | Praxiswert und Standard `0` für neue Einträge prüfen. |
| 9 | [2026-12-19_med_zugang_verfall.sql](../vs/tools/sql/2026-12-19_med_zugang_verfall.sql) | Charge und Verfallsdatum im Wareneingang vorhanden. |
| 10 | [2026-12-19_umwidmung_grundlage_optional.sql](../vs/tools/sql/2026-12-19_umwidmung_grundlage_optional.sql) | Optionale Felder und Einstellung `umwidmung_grundlage` prüfen. Das SQL setzt einen vorhandenen Vorlagentext auf den Standard zurück. Individuellen Text vorab sichern und mit der Praxis anschließend wieder einstellen. |
| 11 | [2026-12-20_lager_minusbestand_korrektur.sql](../vs/tools/sql/2026-12-20_lager_minusbestand_korrektur.sql) | Referenz zur Lieferung und sechs Nachkommastellen für Korrekturmengen vorhanden. |
| 12 | [2026-12-18_vs_bericht.sql](../vs/tools/sql/2026-12-18_vs_bericht.sql) | Eigenes Berichtsdatum in gespeicherten Behandlungsdokumenten vorhanden. |
| 13 | [2026-12-20_umwidmung_historie.sql](../vs/tools/sql/2026-12-20_umwidmung_historie.sql) | Präparat, Wirkstoff, Tierarzt und belegtes Messdatum sowie Entfernung mit Zeitpunkt und Benutzer werden erfasst. |

Der Gewichtsverlauf braucht keine eigene SQL-Migration. Für gespeicherte Berichte und die Umwidmungshistorie gelten die Schritte 12 und 13. Bei `vetsoft_neu` waren E-Rechnung und der SMB2-Standard für scil vIP schon manuell eingespielt und später im Log nachgetragen. Die Rezeptbasis und das unabhängige Rezept sind für `vetsoft` und `vetsoft_neu` dokumentiert. Die Lagererweiterungen zu Verfall und Gegenbuchung waren zunächst nur in der Demo eingespielt. In `vetsoft_neu` scheiterten dadurch die Zugangs- und Ausbuchungsabfragen für Novaminsulfon 100 ml. Beide Migrationen wurden auf dieser Instanz anschließend nachgezogen, und die Abfragen für den Artikel liefen durch. Rufen Sie bei der Abnahme jeder Ziel-DB einen bestehenden Artikel in der Lageransicht auf und prüfen Sie die Startseiten-Verfallliste. Bei Abweichungen die tatsächliche Wirkung und bei Datenänderungen auch die Werte prüfen, bevor das Protokoll berichtigt oder ein Skript erneut angewendet wird. Jeden Schritt mit DB, Dateiname, Zeitpunkt und Ergebnis erfassen. [Befund zu älteren Migrationen](hit-tam-datenbank.md) · [Rezept- und Lagertests](../FORTSCHRITT.md)

Bei manuell eingespielten Rezeptmigrationen die Tabellen und Sequenzen auch
über die konfigurierte Anwendungsrolle prüfen. In der Demo fehlten dieser
Rolle Rechte, weil die Rezeptobjekte ursprünglich als Datenbankadministrator
angelegt worden waren. Prüfen Sie unter anderem Archivliste und Vorlageneinstellungen
mit der Anwendung und verwenden Sie für Schreibtests den Praxisklon.

## Pilot und praktische Abnahme

Zuerst den Kandidaten auf einer isolierten Praxis-Kopie mit repräsentativen Altdaten migrieren, Restore proben und den dokumentierten Regressionstestlauf wiederholen. Danach eine Pilotpraxis mit passendem Betriebsprofil und erreichbarer IT auswählen. Schreibende Testfälle auf der Kopie oder in der Lernversion durchführen. Am produktiven Standort vor Freigabe mit Praxisrollen einloggen, vorhandene Fälle lesend stichprobenartig prüfen und Drucker sowie die dort verwendeten Schnittstellen kontrolliert abnehmen.

| Wer prüft | Praktischer Abnahmefall |
| --- | --- |
| TFA und Lagerverantwortung | Medikament, Impfstoff und Teilabgabe bei ausreichendem, zu kleinem, null und negativem Bestand prüfen. Warnung und Link zur Bestandskorrektur kontrollieren. Speichern mit Standardwert und Ablehnung bei aktivierter optionaler Sperre prüfen. Historische Positionen und manuelle Katalogauswahl kontrollieren. [Hilfe 4.7.1](../vs/hilfe/handbuch.html#bestandswarnung) |
| Tierärztin oder Tierarzt | Gewicht anlegen, ändern, umdatieren und löschen. Messdatum, Veränderung und Link zur Kurve im Karteikartenkopf sowie Tabelle und Kurve vergleichen. Eine Behandlung kopieren und prüfen, dass keine neue Messung entsteht. [Hilfe 4.5.1](../vs/hilfe/handbuch.html#gewichtshistorie) |
| Tierärztin oder Tierarzt | Umwidmung je Position erfassen und erneut öffnen. Gespeicherte Präparat- und Wirkstoffangaben nach Stammdatenänderung sowie Messdatum, Rechnungstext, Belegtext und Stornonachvollziehbarkeit prüfen. Auf einer Demo eine Position entfernen und Zeitpunkt und Benutzer in der Datenbank kontrollieren. Bei vorhandener TAM-Zuordnung eine Tierartabweichung in der Schnelleingabe prüfen. [Hilfe 7.2](../vs/hilfe/handbuch.html#humanarzneimittel-fallbeschreibung) |
| Tierärztin oder Tierarzt | Heimtier-Rezept mit verknüpfter Position und als Freitext anlegen. Pflichtfelder, Rezeptur, Nummer, Besitzer- und Praxisexemplar, Wiederaufruf nach Vorlagenänderung sowie Storno mit Grund und anschließendes Löschen der zuvor verknüpften Position prüfen. [Hilfe 7.3](../vs/hilfe/handbuch.html#humanarzneimittel-heimtier-rezept) |
| Lagerverantwortung | Wareneingang mit Charge und Verfall erfassen. Medikament und Impfstoff aus dem Startseitenhinweis öffnen, Vorbelegung und Abbruch prüfen, Teilmenge ausbuchen und einmal verknüpft gegenbuchen. Rückdatierte Ausbuchung ohne Bestand am Buchungstag und zukünftiges Datum abweisen lassen. Deaktivierten Artikel im Journal finden. Bei einem Minusbestand eine Lieferung mit Nullkorrektur erfassen und die beiden separaten Mengen in Bestand und Journal prüfen. [Hilfe 6.1.4.1](../vs/hilfe/handbuch.html#lager-verfall-ausbuchung) |
| Tierärztin oder Tierarzt | Kliniküberweisung, Versicherungsbericht und Labor-/Diagnosebericht erzeugen. Zeitgrenzen, Laborbefunddatum und Freitextoption prüfen. Besitzerdaten, Diagnosen, Gewicht, Leistungen, Medikamente, Laborbefunde und Freitext gezielt auswählen. Eigenes Berichtsdatum setzen, Text bearbeiten und direkt als PDF ausgeben. Bericht als Behandlungsdokument speichern und später mit und ohne freigegebene Anschrift drucken. [Hilfe 4.6.1](../vs/hilfe/handbuch.html#bericht-aus-historie) |
| Abrechnung und IT | Aktuelle Rechnungsübersicht mit Suchbegriff, Zeitraum, Status, Kartenlink und 50 Einträgen pro Seite prüfen. Beide Drucklayouts in Vorschau ohne Buchung öffnen. Auf dem Testsystem Zahlung, Storno, Kassenabschluss und gegebenenfalls TSE und DSFinV-K prüfen. [Abrechnung](../vs/hilfe/handbuch.html#abrechnung) |
| IT und Praxisvertretung | Modulschalter sowie Zugriffsrechte pro Rolle prüfen. Echte Touchgeräte mit Bildschirmtastatur und je nach Ausstattung Röntgen mit systemd-Diensten, Weasis-Browserübergabe und reale scil-vIP-Freigaben abnehmen. [Petrol-Abnahme](petrol-resteliste.md#prüfkatalog-für-die-fachliche-abnahme) · [Modulhilfe](../vs/hilfe/handbuch.html#module) |

Im Abnahmeprotokoll stehen Revision, DB, Testfall, Ergebnis und offene Befunde mit Verantwortlichen. Die Pilotpraxis beobachtet mindestens einen vollständigen Arbeitstag einschließlich Tagesabschluss, falls sie die Kasse nutzt. Eingesetzte Geräte brauchen eine bestätigte Abnahme vor Freigabe der jeweiligen Praxis. Fiskaly-Nachreichungen bleiben ein eigener Vorgang. Dafür zuerst früheren LIVE-Client, DSFinV-K-Kasseneintrag und bereits übermittelte Abschlüsse im passenden Praxis-Konto abgleichen. [Fiskaly-Prüfung](tse-nachreichen.md#prüfung-eines-früheren-kassen-clients)

## Rollen, Schulung und Verteilung

- **Release-Verantwortung** pflegt Kandidat und Freigabeprotokoll, beurteilt Befunde mit IT und Praxis und gibt jede Welle frei.
- **IT und Systemadministration** verantworten Wartungsfenster, Sicherung, Restore-Probe, Deployment, Datenbankprotokoll, technische Abnahme und Rückfall.
- **Praxisleitung** koordiniert Termin und Ausweichablauf, teilt Rollen zu und bestätigt den produktiven Start. Tierärztliche Leitung nimmt Umwidmung, Rezept und Bericht fachlich ab. TFA, Lager und Abrechnung prüfen ihre Abläufe.
- **Praxisvertretung und Support** schulen mit der nummerierten Hilfe anhand von Übungsfällen. Anmeldung und Datenbankwechsel, Warnung und Lagerjournal, Rezeptstorno, Bearbeiten und Exportieren der Berichte sowie die aktuelle Rechnungsvorschau je nach Rolle üben. Support erfasst Standort, Revision und reproduzierbare Schritte mit datensparsamen Beispielen. [Anwenderhandbuch](../vs/hilfe/handbuch.html#inhalt)

Nach Pilotfreigabe folgt eine kleine Welle gleichartiger Standorte. Danach Praxen mit weiteren Geräte- und TSE-Konfigurationen in getrennten Wartungsfenstern aufnehmen. Pro Standort Sicherung, Migration und Abnahme wiederholen. Weitere Wellen erst nach Sichtung der Supportfälle und Bestätigung der vorigen Welle starten.

## Stopp und Rückfall

Rollout am Standort anhalten und weitere Wellen pausieren, wenn die Sicherung oder Restore-Probe fehlschlägt, die Ziel-DB unklar ist, eine Migration scheitert, Rechte oder Daten unerwartet abweichen oder ein benötigter Arbeitsablauf ausfällt. Dazu zählen insbesondere falsche Bestände oder Gegenbuchungen, fehlerhafte Rezept- oder Berichtsausgaben, fehlerhafte Rechnungs- oder Kassenwerte und der Ausfall einer im Alltag benötigten Geräteschnittstelle.

IT sperrt Schreibzugriffe und sichert Fehlerstand, Protokolle und zwischenzeitlich entstandene Daten. Bis zur Öffnung des Betriebs kann IT auf den gemeinsam gesicherten Stand aus Code, DB und benötigten Dateien zurückgehen. Nach produktiven Schreibvorgängen entscheidet die Praxisleitung mit IT und den Fachverantwortlichen über Wiederherstellung und Abgleich, einschließlich neuer Rezepte, Rechnungen, Kassenbewegungen sowie externer Übermittlungen. Ein Restore kann diese Vorgänge verlieren oder auseinanderlaufen lassen. Nach dem Rückfall Login, Dokumente, letzte Vorgänge und Integrationen prüfen und die Praxis erst dann wieder öffnen. [Rückweg](../integrationen/haertung/README.md#rückweg)

## Bekannte Grenzen für die Einführung

- Der Bestandswarnung liegt der geführte Bestand zugrunde. Die Sperre ist optional. Ausbuchungen werden je Artikel geführt. Verfallsangaben und Charge unterstützen die Zuordnung vor Ort.
- Der Gewichtsverlauf hat keine Gewichtsverlust- oder Übergewichtswarnung. Umwidmung wird in der Behandlung dokumentiert. Rechnungs- und Belegtexte erscheinen in der entsprechenden Ausgabe. Ein gesondertes Besitzerformular für die Umwidmung und ein separates Umwidmungsarchiv gehören nicht zum Umfang.
- Der Rezeptablauf ist für Heimtiere vorgesehen. Amtliche BtM- und weitere Sonderformulare sowie der Ablauf für lebensmittelliefernde Tiere bleiben außerhalb der Einführung. TAM-Hinweise setzen beim implementierten Abgleich eine vorhandene Packungszuordnung voraus. Allgemeine Zuordnung und zyklischer Import sind offen. Die fachliche Prüfung liegt bei der behandelnden Person. [Rezeptumfang](humanarzneimittel-rezept.md) · [TAM-Befund](../FORTSCHRITT.md)
- Berichte sind bearbeitbare Entwürfe. A4-Druckvorschau, PDF- und Text-Download verwenden den aktuellen Entwurf. Beim Schließen eines ungespeicherten Entwurfs wird er verworfen. Die Praxis prüft Inhalt und Freitext vor Weitergabe. Modulschalter steuern die Anzeige. Zugriffsrechte werden separat verwaltet. [Berichtshilfe](../vs/hilfe/handbuch.html#bericht-aus-historie) · [Modulhilfe](../vs/hilfe/handbuch.html#module)
