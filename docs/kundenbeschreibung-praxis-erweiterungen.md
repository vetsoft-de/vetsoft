# Neue Funktionen für die Praxis

Falls beim Einsatz Probleme auftreten, kann die Praxis kurzfristig auf den zuvor gesicherten Stand zurückgestellt werden. Neu erfasste Vorgänge werden beim Rückwechsel berücksichtigt.

## Präparate konsolidieren

**Menü:** Stammdaten → Verwaltung → Migrationstool → Präparate bereinigen  
**Handbuch:** Kapitel 9.3

Mehrfach angelegte Präparate werden zur Zusammenführung vorgeschlagen. Jede Zusammenführung wird einzeln geprüft und bestätigt. Die vorhandenen Abgabeeinheiten sowie bisherige Behandlungen, Zugänge und Rechnungen bleiben erhalten.

## Patientenkarte: Kennzeichen und Gewichtsverlauf

**Menü:** Kartei → Karteikarte suchen → Patient<br>
**Handbuch:** Kapitel 4.4 und 4.5

Im Patientenkopf sind wichtige Angaben schneller zu erkennen: **Freigänger** kennzeichnet ein Tier mit Auslauf im Freien. **Chip/Transponder** zeigt die Kennnummer zur Identifikation des Tieres. Ein Klick auf das Gewicht öffnet den Verlauf mit Messdatum und Veränderung gegenüber der vorherigen Messung.

## Humanarzneimittel und Umwidmung

**Menü:** Stammdaten → Medikamente → Präparat; Kartei → Behandlung → Leistungen<br>
**Handbuch:** Kapitel 6.1.2 sowie 7.1 und 7.2

Im Präparat wird **Humanarzneimittel = ja** gesetzt. Zu prüfen sind außerdem Art, Tierarten/Zulassung, Wirkstoff sowie die getrennten Vorlagen für den Rechnungshinweis, den Beleghinweis und den Standardtext der Apothekenliste. Der allgemeine **Hinweis** an der Abgabeeinheit ist ein interner Warntext.

Beim Einfügen eines Humanarzneimittels öffnet sich die fallbezogene Umwidmungsdokumentation. Indikation, tierärztliche Begründung, Grundlage und Prüfdatum werden für den konkreten Fall erfasst. Die am Präparat gepflegten Standardtexte sind bereits vorbelegt. Nach Prüfung und Ergänzung der Pflichtangaben übernimmt **„Umwidmung dokumentieren und übernehmen“** die Medikamentenposition mit ihrer Dokumentation in einem Schritt. Ein allgemeiner Hinweis am Medikament ersetzt die individuelle Begründung nicht.

Die Dokumentation bleibt an der Behandlungsposition wieder auffindbar. Auf der Rechnung erscheint der dafür vorgesehene Rechnungstext, auf einem Beleg der gesonderte Beleghinweis. Die interne Begründung wird nicht pauschal auf die Rechnung übernommen.

## TAM-Arzneimittelliste und Antibiotika-Meldung

**Menü:** Extras → HI-Tier-Testzugang einrichten (Sysadmin); Extras → Antibiotika-Meldung (HI-Tier) → Arzneimittel-Zuordnung / Meldungen; Stammdaten → Tierarten  
**Handbuch:** Kapitel 6.3.7 und 9.1

Für einen Testversand werden die Test-Betriebsnummer und die zugehörige PIN eingetragen; **HI-Tier System** wird auf **Testsystem** gestellt. Der neue Einrichtungspunkt führt direkt zu diesen Einstellungen und anschließend zur Antibiotika-Meldung. Die amtliche TAM-Arzneimittelliste kann dort auch ohne Zugangsdaten eingelesen werden.

Im Reiter **Arzneimittel-Zuordnung** ordnet die Praxis ihre Antibiotika-Abgabeeinheiten den passenden amtlichen Packungen zu. **Vorschläge** unterstützen die Suche; Packung und Meldeeinheit werden vor dem Übernehmen geprüft. Für die betroffene Tierart muss unter **Stammdaten → Tierarten** die passende HI-Tier-Nutzungsart hinterlegt sein.

Die Zuordnung zur HI-Tier-Meldung ist keine Umwidmung. Ob ein Arzneimittel im konkreten Fall umgewidmet wird, entscheidet die behandelnde Tierärztin oder der behandelnde Tierarzt und dokumentiert dies an der Behandlungsposition. Eine fehlende oder abweichende Listen-Zuordnung trifft diese Entscheidung nicht automatisch.

Unter **Meldungen** werden die betroffenen Behandlungspositionen für das gewählte Halbjahr angezeigt. Die Meldesätze können vor dem Versand in der **Vorschau** geprüft und zunächst an das Testsystem gesendet werden. Testmeldungen und produktive Meldungen werden getrennt geführt.

## Abrechnung und Umsatzsteuer

**Menü:** Kartei → Rechnungen; Steuern & Buchhaltung → Umsatzsteuervoranmeldung<br>
**Handbuch:** Kapitel 10.11.1

Die Rechnungsübersicht lässt sich nach Suchbegriff, Status und Zeitraum filtern. Beide Drucklayouts können vor der Buchung als Vorschau geöffnet werden.

Unter **Steuern & Buchhaltung → Umsatzsteuervoranmeldung** kann die Praxis einen Monat oder einen anderen Zeitraum auswerten. Die Übersicht folgt der eingestellten Ist- oder Soll-Versteuerung und zeigt die steuerpflichtigen Beträge nach den Praxissteuersätzen A und B. Der CSV-Export eignet sich zur Weitergabe an die Steuerberatung. Die Ansicht übermittelt nichts an ELSTER und ersetzt keine Prüfung durch die Steuerberatung.

## Berichte, Rezepte und Lager

**Menü:** Kartei → Behandlung → Dokumente → Bericht oder Beleg erstellen; Extras → Bilanzierung/Lagerbestand<br>
**Handbuch:** Kapitel 4.8.1 sowie 6.1.4 und 6.1.5

**Rezepte ausstellen:** Für eine Medikamentenposition der aktuellen Behandlung kann die Praxis einen Rezeptentwurf erstellen. Datum, Rezeptnummer, Apotheke und Anwendung lassen sich ergänzen. Nach fachlicher Prüfung wird das Rezept gespeichert und als PDF ausgedruckt. So können Rezepte direkt aus der Karteikarte heraus für den Tierhalter ausgestellt werden. Auch ein Abgabebeleg lässt sich auf diesem Weg erstellen. Die Praxis verantwortet die Vollständigkeit und Eignung des fertigen Rezepts.

Für Kliniküberweisungen sowie Versicherungs-, Labor- und Diagnoseberichte wählt die Praxis einen Behandlungszeitraum. Vetsoft stellt die ausgewählten Informationen als bearbeitbaren Entwurf zusammen. Die Praxis prüft und ergänzt ihn vor der Ausgabe. Der Bericht kann direkt als PDF oder als bearbeitbares Word-Dokument (`.docx`) heruntergeladen werden. Die DOCX-Datei lässt sich in LibreOffice Writer oder Microsoft Word überarbeiten und anschließend als PDF exportieren. Der Adressblock ist dabei deutlich vom übrigen Patientenblock abgesetzt.

Die Lageransicht zeigt Bestände und Bewegungen einschließlich Teilpackungen. Abgelaufene, beschädigte oder entsorgte Artikel können mit Menge und Grund ausgebucht werden. Eine Korrektur bleibt als Gegenbuchung im Journal nachvollziehbar. Nicht verfügbare Artikel werden aus der regulären Auswahl herausgehalten; frühere Behandlungen bleiben lesbar.
