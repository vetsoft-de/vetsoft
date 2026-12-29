# Konzept: Steuern und Buchhaltung unter einem Menü

Stand 29.12.2026. Stufe 1 und die Menübereinigung sind umgesetzt.

## Ziel

Die Praxis soll auf einen Blick erkennen können, welche steuerlichen Vorgaben
gelten und welche Auswertung oder Datei sie für welchen Empfänger erzeugt. Dazu
werden die vorhandenen Seiten unter einem gemeinsamen Menü geordnet. Die
Berechnungen und Exportdaten selbst ändern sich durch diese Umordnung nicht.

Leitgedanke: Einstellungen gelten an einer Stelle und werden von den passenden
Auswertungen verwendet. Jede Auswertung nennt ausdrücklich, welche Daten ihre
Grundlage sind. Einen zweiten Schalter für dieselbe Einstellung gibt es nicht.

## Ausgangslage vor Stufe 1

Die zusammengehörigen Aufgaben lagen vor der Umstellung an drei Stellen:

1. Die Einstellungen `versteuerung` und `tse_stichtag` stehen in der Verwaltung
   in der Gruppe `System:Kasse`.
2. Das Exportformat `exp_format` und die Kontenzuordnung standen in der Gruppe
   `Firma:Fibu`. Der Wert `3` erzeugte den Export "Lexware Einzel". Das Format
   wird inzwischen direkt beim Export gewählt; der alte Wert wird nicht mehr
   gelesen und durch eine Migration aus den Einstellungsgruppen entfernt. Die
   Zeile mit dem bisherigen Wert bleibt für ein mögliches Zurückrollen erhalten.
3. Die Ergebnisse standen verteilt unter `Steuern` und `Abrechnung`.

| Ort | Inhalt | Maßgebliche Angaben |
|---|---|---|
| Steuern → Umsatzsteuervoranmeldung | Steuerliche Auswertung eines Zeitraums mit CSV-Download | `versteuerung`: Ist wertet Zahlungen aus, Soll positive Behandlungsumsätze. Das ist eine Vorbereitung und keine Übermittlung an ELSTER. |
| Steuern & Buchhaltung → Buchhaltungsjournal (ADDISON) | Soll/Haben-Buchungszeilen für das selbst konfigurierte Importprofil: Behandlungserlöse bezahlt/unbezahlt, Bar-/Kartenzahlungen und Kassenbewegungen | Liest weder `versteuerung` noch `exp_format`. "Soll/Haben" bezeichnet Buchungsseiten und nicht die Soll-Versteuerung. Kein Addison-Standardformat. |
| Abrechnung → Zahlungseingänge → Buchhaltungsexport | Tatsächliche Bar-, Karten- und Überweisungseingänge für DATEV EXTF oder Lexware ASCII/ANSI | Das Format wird beim Download gewählt. Keine unbezahlten Erlöse und keine Kassenbewegungen. `versteuerung` ist hier nicht beteiligt. |
| Abrechnung → DSFinV-K-Export | Export der TSE-Belege und Kassenabschlüsse | Die beim jeweiligen Vorgang gespeicherte Beleglogik zählt. Eine spätere Änderung der Einstellungen schreibt vorhandene Belege nicht um. `exp_format` ist nicht beteiligt. |
| Wartungsskripte für Zahlungseingänge mit TSE-Status und Verfahrensdokumentation | Nachweise für Steuerberatung und Finanzamt | Die Versteuerungsart wird dokumentiert. Die Beträge werden dadurch nicht zwischen Ist und Soll umgestellt. Die Dateien haben derzeit keinen Menüpunkt. |

## Navigation

Der bisherige Menüpunkt `Steuern` wird zum Dach **Steuern & Buchhaltung**:

```text
Steuern & Buchhaltung
  Übersicht
  Umsatzsteuer-Voranmeldung
  Buchhaltungsjournal (ADDISON, Standard)
  Buchhaltungsexport (Zahlungseingänge)
  CSV-Exportprofile
  Kasse und TSE
```

Die Übersicht ist die Einstiegsseite. Der Menüpunkt `Kasse und TSE` führt zu
einer kompakten Seite mit den vorhandenen Aufgaben:

- Kassenabrechnungen ansehen und abschließen
- DSFinV-K-Export erzeugen
- Zahlungseingänge mit TSE-Signatur als Nachweis bereitstellen
- Verfahrensdokumentation bereitstellen

Rechnungen und offene Behandlungen stehen seit der Menübereinigung unter
`Kartei`; ein eigener Menüpunkt `Abrechnung` existiert nicht mehr. Die
Tagesliste der Zahlungseingänge und die Kennzeichnung gebuchter Zeiträume sind
über die Startkachel `Umsatz / Exportlisten` sowie über den Buchhaltungsexport
erreichbar. Kassenbewegungen und Kassenabrechnungen stehen über `Kasse und TSE`
bereit; zusätzlich sind sie über die Startkacheln `Kassenbewegungen` und
`Kasse / Tagesabrechnung` erreichbar.
Der `DSFinV-K-Export` ist
ebenfalls über `Kasse und TSE` erreichbar. Die Einstellungen werden nur noch
unter `Stammdaten → Verwaltung` geführt; für Administratoren bleibt der Link
auf der Übersichtsseite erhalten. Die Seite `Buchhaltungsexport` öffnet die vorhandene
Zahlungseingangsseite mit aktivem Export-Tab. Der frühere Export-Tab der Seite
`Umsätze (Behandlungen)` wird nicht mehr im Menü geführt. Seine Aufgabe
übernimmt der eigene Menüpunkt `Buchhaltungsjournal (ADDISON)`. Die alte Seite
bleibt als direkte URL für Übersicht und Vorschau erreichbar.

## Übersichtsseite

Oben steht der aktuelle Rahmen der Praxis als klar beschriftete Statuszeile:

```text
Versteuerung: Ist          TSE-Stichtag: 22.11.2026
Buchhaltungsübergabe: Journal (ADDISON) oder Zahlungseingänge (DATEV/Lexware)
```

Daneben steht für Administratoren `Einstellungen bearbeiten`. Für alle anderen
Beschäftigten ist die Zeile eine verlässliche Orientierung, ohne dass sie die
steuerlichen Vorgaben ändern können.

Darunter erklären vier Karten die Aufgaben in der Sprache des Ergebnisses:

1. **Umsatzsteuer vorbereiten:** gewählter Zeitraum, verwendete
   Versteuerungsart, CSV-Download und Hinweis auf die Vorbereitungsfunktion.
   Ist wertet Zahlungseingänge aus; Soll wertet positive Behandlungsumsätze
   unabhängig vom Zahlungsdatum aus. Reine Kassenbewegungen sind kein
   steuerpflichtiger Praxisumsatz und bleiben außen vor.
2. **Buchhaltungsjournal (ADDISON):** vollständiges, von der Kanzlei selbst
   konfiguriertes Importprofil. Es enthält Behandlungserlöse bezahlt und
   unbezahlt, Bar- und Kartenzahlungen sowie Kassenbewegungen. Überweisungen
   stehen nicht als separate Zahlungszeile darin.
3. **Zahlungseingänge exportieren:** tatsächliche Bar-, Karten- und
   Überweisungseingänge. Zielsystem ist `DATEV EXTF` oder `Lexware
   ASCII/ANSI`. Diese Teilausgabe enthält keine offenen Forderungen und keine
   Kassenbewegungen. Zielsystem und Format werden je Download gewählt und
   nicht als Praxis-Einstellung gespeichert.
4. **Kasse und TSE prüfen:** Kassenabrechnungen, DSFinV-K-Export und
   Prüfunterlagen. Dieser Bereich berücksichtigt wie bisher den Modulschalter
   für TSE und DSFinV-K.

Jede Auswertung behält ihren eigenen Zeitraum. Ein gemeinsamer Datumsfilter auf
der Übersichtsseite wäre irreführend, weil Zahlungsdatum, Behandlungsdatum,
Steuerzeitraum und Kalenderjahr für den DSFinV-K-Export verschiedene Bedeutungen
haben.

## Einstellungen

Die Datenbanknamen bleiben aus Kompatibilitätsgründen unverändert. Die
Verwaltung zeigt sie künftig in einer gemeinsamen Seite mit zwei fachlichen
Abschnitten:

### Steuerverfahren und TSE

- **Versteuerung:** Ist-Versteuerung oder Soll-Versteuerung. Der Wert wird in
  der UStVA immer ausgewertet. Für TSE-Belege gilt er zusammen mit dem
  Forderungsmodell ab dem TSE-Stichtag.
- **TSE-Stichtag:** Datum, ab dem die korrigierten TSE-Abbildungen gelten. Er
  ändert nicht rückwirkend die UStVA und schreibt vorhandene TSE-Belege nicht
  um.

### Buchhaltung und Konten

- **Exportformat:** keine Praxis-Einstellung. Für das vollständige Journal
  existiert ein eigener Menüpunkt mit dem selbst konfigurierten ADDISON-Profil
  als Standardweg. Der Zahlungseingangsexport bietet DATEV EXTF und Lexware
  ASCII/ANSI; die Auswahl gilt nur für den jeweiligen Download. Die früheren
  Vetsoft-Sonderformate werden nicht mehr angeboten.
- **Konten und DATEV-Stammdaten:** die bisherigen Werte aus `Firma:Fibu`, etwa
  Kassen-, Bank- und Erlöskonten. Sie werden nur für den Buchhaltungsexport
  benötigt.

Ohne gewähltes oder bei einem unbekannten Exportformat verweigert die API den
Download und meldet den Fehler. Ein stiller Rückfall auf ein anderes Format
widerspricht dem Ziel, dass die erzeugte Buchhaltungsdatei eindeutig erkennbar
ist.

## Exportumfang und Abgrenzung zur UStVA

Die Exportwege unterscheiden sich bewusst im Datenumfang:

| Weg | Inhalt |
|---|---|
| Buchhaltungsjournal (ADDISON) | Erzeugte Behandlungserlöse unabhängig von der Zahlung, Bar-/Kartenzahlungen und Kassenbewegungen. Überweisungen nur über die enthaltenen Behandlungserlöse, nicht als eigene Zahlungszeile. |
| Buchhaltungsexport (DATEV, Lexware) | Nur tatsächliche Zahlungseingänge einschließlich Überweisungen. Keine offenen Forderungen und keine Kassenbewegungen. |

Die Versteuerungsart `versteuerung` steuert die UStVA und die TSE-Beleglogik,
nicht den Umfang dieser Exporte. Bei der UStVA gilt:

- **Ist-Versteuerung:** Grundlage sind tatsächliche Zahlungseingänge
  einschließlich negativer Gegenbuchungen. Offene Behandlungsumsätze bleiben
  außen vor.
- **Soll-Versteuerung:** Grundlage sind die positiven Behandlungsumsätze mit
  Positionen unabhängig vom Zahlungseingang. Zahlungen werden nicht zusätzlich
  angesetzt.
- **Kassenbewegungen** wie Privatentnahme, Privateinlage, Auszahlung und
  Geldtransit sind in dieser UStVA-Übersicht keine steuerpflichtigen
  Praxisumsätze und werden in beiden Modi nicht als Umsatz berücksichtigt.

Ein Häkchen zum wahlweisen Ergänzen von Forderungen, Zahlungen und
Kassenbewegungen in DATEV oder Lexware ist deshalb nicht vorgesehen. Ein
vollständiger DATEV- oder Lexware-Buchungsstapel verlangt ausgeglichene
Buchungen mit passenden Debitoren-/Forderungskonten und einer von der Kanzlei
bestätigten Kontierung. Diese Zuordnung lässt sich nicht aus dem
ADDISON-Profil ableiten.

### Selbstbucher ohne Steuerkanzlei

Der DATEV-/Lexware-Export ist für Praxen gedacht, die ihrer Steuerberatung
Zahlungseingänge als Teil der Buchhaltungsunterlagen übergeben. Wer seine
Buchhaltung selbst führt, muss die übrigen Buchungen im eigenen
Buchhaltungsprogramm selbst erfassen:

- unbezahlte Behandlungserlöse beziehungsweise Forderungen, insbesondere bei
  Soll-Versteuerung; dazu gehören auch Rechnungen, Gutschriften und offene
  Posten,
- Kassenbewegungen wie Privatentnahme, Privateinlage, Auszahlung und
  Geldtransit,
- Aufwendungen, Lieferantenrechnungen, Vorsteuer, Abschreibungen und
  Lohnbuchungen; diese Geschäftsvorfälle werden von Vetsoft nicht für die
  Finanzbuchhaltung exportiert,
- der Abgleich der Banküberweisungen, sofern das ADDISON-Journal verwendet
  wird, weil dort keine eigene Zahlungszeile für Überweisungen enthalten ist.

Das `Buchhaltungsjournal (ADDISON)` ist eine Hilfe für dieses Profil, aber kein
allgemeines Buchhaltungsprogramm und kein vollständiger DATEV-/Lexware-Ersatz.
Die UStVA-Seite ist ebenfalls nur eine Vorbereitung: Sie übermittelt nichts an
ELSTER und berücksichtigt keine Vorsteuer aus Aufwendungen, Abschreibungen oder
Lohnbuchungen. Selbstbucher benötigen daher ein eigenes Buchhaltungsprogramm
oder eine von ihrer Steuerberatung beziehungsweise ihrem Programm abgestimmte
Importschnittstelle.

### Frei konfigurierbare CSV-Exportprofile – umgesetzt

Unter `Steuern & Buchhaltung → CSV-Exportprofile` können benannte
**Exportprofile** gespeichert, bearbeitet, gelöscht, in einer Vorschau geprüft
und als CSV heruntergeladen werden. Vetsoft legt fest, welche Daten es ausgibt;
das Empfängerprogramm importiert sie über sein eigenes Importprofil. Die
Profile werden in `vs_buchhaltung_exportprofil` als JSONB gespeichert
(Migration `vs/tools/sql/2026-12-29_buchhaltung_exportprofile.sql`).

Ein Profil besteht aus:

- Auswahl der festen Datenbausteine `Behandlungserlöse (bezahlt und
  unbezahlt)`, `Zahlungseingänge` und `Kassenbewegungen`,
- Auswahl, Reihenfolge und Umbenennung der angebotenen Felder,
- Trennzeichen (Semikolon, Komma, Tabulator, Pipe), Zeichenkodierung (UTF-8,
  UTF-8 mit BOM, Windows-1252), Kopfzeile, Datumsformat, Dezimal- und
  Tausendertrennzeichen, Betragsdarstellung und Zeilenende,
- eine Vorschau der ersten 100 Zeilen und den CSV-Download des gespeicherten
  Profils.

Die API validiert Datenbausteine, Felder, Titel und Formatoptionen streng.
Es werden weder freie SQL-Abfragen noch Formeln oder Pfade ausgeführt. Ein
Profil ist ausdrücklich ein Datentransfer und kein automatisch ausgeglichener
DATEV-/Lexware-Buchungsstapel. Die Oberfläche warnt, wenn Behandlungserlöse
und Zahlungen gemeinsam gewählt sind oder absolute Beträge ohne
Soll/Haben-Spalte ausgegeben werden.

Anlegen, Ändern und Löschen folgen den bestehenden Rechten `can_insert`,
`can_edit` und `can_delete`; Lesen, Vorschau und Download setzen wie die
übrigen Auswertungen `can_view_umsatz` voraus. Die festen Exporte für
ADDISON, DATEV und Lexware bleiben davon getrennt und unverändert.

Gespeicherte Praxis-Einstellungen dürfen nicht in einer Auswertungsseite
verändert werden. Dort steht nur der aktuelle Wert mit einem Link zur
Verwaltung. So entsteht kein zweiter Schalter, der mit `System:Kasse` oder
`Firma:Fibu` auseinanderläuft. Die Formatwahl beim Export ist davon getrennt:
Sie ist kein gespeicherter Wert, sondern eine Eigenschaft des jeweiligen
Downloads.

## Begriffe und Abgrenzung

- **Versteuerung** ist Ist oder Soll und bestimmt die steuerliche Behandlung.
- **TSE-Stichtag** ist der Beginn einer neuen Belegabbildung für die Kasse.
- **Exportformat** ist das Zielsystem der Buchhaltungsdatei.
- **Soll/Haben** in einer Buchungsliste sind die beiden Buchungsseiten. Das ist
  keine Aussage über die Soll-Versteuerung.
- **DSFinV-K** ist ein Kassenprüfungs-Export, keine Buchhaltungsdatei.

Deshalb erhalten die beiden bisher ähnlich benannten Exporte eindeutige Namen:

- `Buchhaltungsjournal (ADDISON)` mit dem Hinweis auf das individuelle Importprofil
- `Buchhaltungsexport (Zahlungseingänge)` mit DATEV EXTF oder Lexware ASCII/ANSI

Der Name `Steuerberater-Export` allein wird nicht mehr für zwei verschiedene
Datenquellen verwendet. Die Übersicht der Zahlungseingänge mit TSE-Status heißt
als Nachweis `Zahlungseingänge und TSE-Signatur`.

## Berechtigungen und Sichtbarkeit

- Auswertungen und Nachweise bleiben an die vorhandene Berechtigung
  `can_view_umsatz` gebunden.
- Steuerliche Vorgaben und Buchhaltungskonten darf nur die Administration
  ändern. Das Exportformat wählt dagegen die berechtigte Person am Download.
- TSE- und DSFinV-K-Aufgaben bleiben ausgeblendet, wenn das TSE-Modul nicht
  aktiv ist.
- Die Übersicht zeigt nur Funktionen, die mit den Rechten der angemeldeten
  Person tatsächlich erreichbar sind.

## Umsetzung

Die Umordnung lässt sich in drei Stufen umsetzen:

1. **Orientierung – umgesetzt:** neue Übersichtsseite, Statuszeile,
   eindeutige Namen und direkte Einstiege zu den vorhandenen Seiten. Das
   vollständige ADDISON-Journal hat einen eigenen Menüpunkt; DATEV und Lexware
   bleiben als klar beschrifteter Zahlungseingangsexport erhalten. Das
   Exportformat wird am Download gewählt und nicht mehr aus `vs_config`
   gelesen. Die fachlichen Berechnungen der vorhandenen Exporte bleiben
   unverändert.
2. **Verwaltung zusammenführen:** eine Seite `Einstellungen` mit den
   Abschnitten `Steuerverfahren und TSE` sowie `Buchhaltung und Exportziel`.
   Die vorhandenen Datenbankschlüssel werden weiterverwendet.
3. **Nachweise bereitstellen:** die heute per Wartungsskript erzeugten
   Prüfunterlagen werden im Bereich `Kasse und TSE` mit Status, Erstellungsdatum
   und geschütztem Download aufgenommen. Ob die Erzeugung auch aus der
   Oberfläche angestoßen werden darf, bleibt eine getrennte Entscheidung.

Die erste Stufe beseitigt die wichtigste Unübersichtlichkeit: Das vollständige
ADDISON-Journal und der DATEV-/Lexware-Zahlungseingangsexport sind getrennte
Wege mit klar benanntem Datenumfang. Die fachliche Auswertung der vorhandenen
Daten bleibt unverändert.

Das bisherige `Bilanzierung – Buchungszeilen Soll/Haben` bleibt unverändert
erhalten und ist jetzt über `Buchhaltungsjournal (ADDISON)` erreichbar. Es ist
ein kundenspezifisches Journal und kein Addison-Standardformat. DATEV- und
Lexware-Dateien werden nicht still um Forderungen oder Kassenbewegungen
ergänzt. DSFinV-K bleibt ebenfalls bestehen: Er exportiert die TSE-Daten und
wird bei Fiskaly eingereicht; er ist keine Buchhaltungsdatei und keine
UStVA-Übermittlung.

Zusätzlich zu Stufe 1 sind die frei konfigurierbaren CSV-Exportprofile
umgesetzt. Sie stehen in einem eigenen Menüpunkt zur Verfügung und speichern
ihre Konfiguration in `vs_buchhaltung_exportprofil`. Die festen Exporte für
ADDISON, DATEV und Lexware werden dadurch weder ersetzt noch verändert.
