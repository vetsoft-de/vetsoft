# Praxis-Erweiterungen im Testkundenstand

Dieses Dokument beschreibt den Stand des Integrationsbranchs
`codex/testkunden-nach-22c7e63`. Die Veröffentlichung auf `main` bleibt ein
eigener Freigabeschritt. Verbindlich für Installation und Abnahme ist die
[Kunden-Rollout-Anleitung](kunden-rollout-wunschliste.md).

## Installationsumfang

Vor einem Update eine Sicherung erstellen und die Änderungen auf einer Kopie
prüfen. Die SQL-Dateien werden über das Migrationstool oder mit der jeweiligen
Eigentümerrolle in jeder verwendeten Datenbank in der Reihenfolge der
Rollout-Anleitung ausgeführt. Die dort aufgeführten 13 Schritte umfassen
Modulschalter, Umwidmung, Heimtier-Rezepte, Lagerausbuchungen, Bestandssperre,
Minusbestandskorrektur, Berichtsdatum und die Umwidmungshistorie. Der
Gewichtsverlauf benötigt keine eigene Migration.

Nach einem Code-Update die PHP-Abhängigkeiten im Verzeichnis `vs/` aus
`composer.lock` installieren. Bei aktivem OPcache ohne Zeitstempelprüfung
PHP-FPM neu laden. Vor einem Neueinstieg offene Browser-Tabs schließen oder
neu laden.

## Fachlicher Umfang

- Die Karteikarte zeigt Gewichtshistorie mit Messdatum und Veränderung.
  Kopien einer Behandlung erzeugen keine neue Gewichtsmessung.
- Umwidmungen werden an der tatsächlichen Behandlungsposition dokumentiert.
  Präparat, Wirkstoff, Tierarzt, Begründung und Messdatum bleiben nachvollziehbar;
  Rechnung und Beleg verwenden getrennte Texte. Eine entfernte Position bleibt
  mit Zeitpunkt und Benutzer in der Historie erkennbar.
- Heimtier-Rezepte können aus einer Medikamentenposition oder frei erstellt,
  gespeichert, gedruckt und mit Begründung storniert werden.
- Die drei Berichtsvorlagen übernehmen nur die ausgewählten Daten aus dem
  Behandlungszeitraum. Der bearbeitete Entwurf kann als PDF, Text oder
  strukturiertes DOCX ausgegeben und als Behandlungsdokument gespeichert
  werden. Das DOCX lässt sich in LibreOffice Writer oder Microsoft Word
  überarbeiten und anschließend als PDF exportieren. Die Anschrift bildet einen
  abgesetzten Adressblock. Gespeicherte Berichte verwenden das eigene
  Berichtsdatum und können mit oder ohne freigegebene Anschrift gedruckt werden.
- Das Lager führt Buchungen und Gegenbuchungen, Chargen, Verfallsdaten und
  Teilpackungen. Ausbuchungen prüfen Bestand und Buchungstag; die optionale
  Eingabesperre wird in den Einstellungen aktiviert.
- Die Rechnungsübersicht filtert nach Suche, Status und Zeitraum und zeigt
  50 Einträge pro Seite. Beide Drucklayouts lassen sich als Vorschau ohne
  Buchung öffnen.
- Die Umsatzsteuerübersicht wertet den gewählten Zeitraum nach der unter
  `System:Kasse` hinterlegten Ist- oder Soll-Versteuerung und den Steuersätzen
  A/B aus. Der CSV-Export enthält die Versteuerungsart. Die Seite übermittelt
  nichts an ELSTER und ersetzt keine steuerliche Prüfung.
- Die HI-Tier-Unterstützung umfasst Testzugang, Zuordnung der Abgabeeinheiten
  und getrennte Test- und Produktivmeldungen. Eine Listen-Zuordnung ist keine
  automatische Umwidmungsentscheidung.

## Abnahme

1. Einen Patienten mit mehreren Gewichtsmessungen öffnen und Tabelle, Kurve
   sowie den Patientenkopf vergleichen. Eine Behandlung kopieren und prüfen,
   dass keine zusätzliche Messung entsteht.
2. Eine Humanarzneimittelposition mit fallbezogener Dokumentation anlegen,
   erneut öffnen, auf Rechnung und Beleg prüfen und anschließend entfernen.
   Zeitpunkt und Benutzer müssen in der Historie erhalten bleiben.
3. Eine Kliniküberweisung mit Besitzerdaten und Anschrift erstellen. Im
   Entwurf Text ergänzen, DOCX herunterladen, in LibreOffice Writer öffnen,
   bearbeiten und als PDF exportieren. Zusätzlich die direkte PDF-Ausgabe und
   das Speichern als Behandlungsdokument prüfen.
4. Eine Teilmenge ausbuchen, mit Charge und Verfall dokumentieren und über
   die verknüpfte Gegenbuchung stornieren. Rückdatierte unzulässige und
   zukünftige Buchungen müssen abgewiesen werden.
5. In der Rechnungsübersicht Suche, Status, Zeitraum und beide Vorschauen
   prüfen. Die Umsatzsteuerübersicht mit einem bekannten Zeitraum für Ist und
   Soll vergleichen und den CSV-Export kontrollieren.

Die automatisierten Prüfungen liegen unter [tests](../tests/README.md). Vor
einer Freigabe sind die vollständige Testsuite und die Prüfungen auf einer
isolierten Praxis-Kopie auszuführen. Schreibende Tests gehören nicht in die
Produktivdatenbank.

## Grenzen

- Die Umsatzsteuerübersicht ist eine Vorbereitung und kein ELSTER-Versand.
- Die Lagerbuchung rekonstruiert keine zwischenzeitlichen negativen
  Tagessalden und verteilt den Bestand nicht automatisch auf einzelne Chargen.
- Die Umwidmungshistorie ist kein unveränderliches Archiv.
- Die Rezeptfunktion ersetzt weder besondere amtliche Formulare noch die
  fachliche Prüfung durch die behandelnde Person.
- Das DOCX enthält den aktuellen Entwurf. Änderungen, die später in Word oder
  LibreOffice Writer vorgenommen werden, werden nicht in die Karteikarte
  zurückgeschrieben.

Die offenen Grenzen der Geräte-, TSE- und Praxisprüfung werden im
[Projektfortschritt](../FORTSCHRITT.md) und in der
[Petrol-Resteliste](petrol-resteliste.md) geführt.
