# Plan: offene Punkte aus der Vetsoft-Wunschliste

Dieser Plan zerlegt die noch offenen Wünsche in einzeln abschließbare Schritte.
Pro Schritt werden Bestand, Umsetzung und Abnahme festgehalten, bevor der
nächste Schritt beginnt.

## Vorgehen

- Jeweils nur den nächsten offenen Schritt bearbeiten und separat abschließen.
- Zu Beginn des Schritts den aktuellen Code und die vorhandenen Tests prüfen;
  vorhandene Funktionen nicht doppelt bauen.
- Fachliche oder gesetzliche Fragen als offene Entscheidung dokumentieren;
  keine Rechts- oder Dosierungsentscheidung automatisieren.
- Für jede Änderung passende Regressionstests und Anwenderdokumentation ergänzen.
- Schrittabschluss in `FORTSCHRITT.md` festhalten.

## Schritte

### 1. Medikamenten- und Impfbestandswarnung statt pauschaler Eingabesperre

**Ausgangslage:** `verfuegbar = '0'` wird derzeit beim Erstellen einer Position
serverseitig abgewiesen. Die Lagerausbuchung kann den Wert außerdem bei
Nullbestand automatisch auf „nein“ setzen. Praxen halten ihre Inventarlisten
teilweise nicht aktuell; deshalb darf eine veraltete Bestandsangabe nicht
automatisch die Eingabe verhindern.

**Ziel:** Medikamente, Impfungen und Teilabgaben bleiben bei Bedarf erfassbar,
auch wenn der geführte Bestand null oder negativ ist. Die Anwendung weist
verlässlich auf den niedrigen/fehlenden Bestand hin. Die Warnung ist immer
aktiv und erfordert keine Bestätigung. Eine optionale Blockade ist je Praxis
konfigurierbar und standardmäßig deaktiviert. `verfuegbar` steuert die Eingabe
nicht; Lagerbuchungen ändern dieses Stammdatenfeld nicht automatisch.

**Schritt 1a – Verhalten und Konfiguration festlegen:** Prüfen, welche
Artikeltypen eine verlässliche Bestandsberechnung haben und wann `verfuegbar`
bewusst manuell gepflegt wird. Entscheidung umgesetzt: Warnung immer aktiv,
Blockade optional pro Praxis, Standard nicht blockiert. Eine automatische
Eingabesperre ist kein Abnahmekriterium.

**Schritt 1b – Eingabe ermöglichen:** Serverseitige Blockade für neu angelegte
Positionen auf die explizit konfigurierbare Sperre begrenzen. Historische
Behandlungen bleiben lesbar; manuelle Katalogsperren bleiben wirksam.

**Schritt 1c – Warnung bei Bestand ≤ 0:** Beim Hinzufügen/Verwenden eines
Medikaments, Impfstoffs oder einer Teilabgabe mit berechnetem Bestand ≤ 0 einen
klaren Warnhinweis anzeigen. Die Eingabe muss danach fortsetzbar sein. Prüfen,
dass Lagerbewegung bzw. Bestandsberechnung zeitnah ist und nicht nur das
Stammdatenflag verwendet wird. Die optionale Blockade steht in
`vs_config.lagerbestand_eingabe_sperren`, Standard `0` (nicht blockiert).

**Abnahme:** Gezielte Tests für Medikamente, Impfungen und Teilabgaben prüfen:
Bestand
größer null ohne Warnung; Bestand null und negativ mit Warnung; Eingabe kann
fortgesetzt werden; historische Positionen bleiben sichtbar; manuelle
Konfiguration (falls gewählt) wirkt wie dokumentiert. Keine Suche oder
Seitennavigation der ausgeschlossenen alten Rechnungslisten testen.

### 2. Gewichtsverlauf fachlich vervollständigen

**Ziel:** Bestehende Gewichtshistorie und Kurve mit dem erfassten
Behandlungsgewicht abgleichen und die Lücke bei optionalen Warnhinweisen klären.

**Arbeit:** Prüfen, ob Tagesdatum, Verlauf, Änderungen/Löschungen und Anzeige
bereits vollständig funktionieren. Danach mit der Praxis Grenzwerte und
Anwendungsfälle für deutlichen Gewichtsverlust oder Übergewicht festlegen;
Warnung nur bei belastbarer fachlicher Vorgabe umsetzen.

**Prüfergebnis 19.12.2026:** Die Karteikarten-API liefert positive
Behandlungsgewichte nach Datum und Behandlungs-ID aufsteigend. Das
Stammgewicht wird nach Änderung oder Löschung aus der zeitlich letzten
Behandlung mit positivem Gewicht berechnet; eine Behandlung ohne Gewicht
ändert es nicht. Die Patientenkarte zeigt dieselbe Historie als Kurve und
Tabelle, jeweils mit Tagesdatum. Der API-Regressionstest
`tests/test_kartei_gewicht.py` deckt Anlage, Stammwert-Schutz, Änderung des
Gewichts, Verschiebung des Behandlungsdatums und Löschen ab. Es ist keine
technische Lücke im Verlauf ersichtlich.

Eine Gewichtsverlust-/Übergewichtswarnung wird bewusst nicht umgesetzt:
Es liegen keine mit der Praxis abgestimmten Grenzwerte oder Anwendungsfälle
vor. Dafür ist eine fachliche Produktentscheidung erforderlich.

**Abnahme:** Behandlung erfasst Gewicht, Patientenhistorie und Kurve zeigen
konsistente Werte; Korrektur und Löschen aktualisieren den Verlauf. Eine
Warnung ist entweder anhand vereinbarter Kriterien getestet oder als bewusst
nicht umgesetzt dokumentiert.

### 3. Umwidmungsdokumentation vervollständigen — abgeschlossen

**Ziel:** Die bereits vorhandene fallbezogene Umwidmung um noch fehlende
Dokumentations- und Ausgabeabläufe ergänzen.

**Arbeit:** Vorhandene Felder und Drucktexte mit der Wunschliste abgleichen
(Medikament, Indikation, Begründung, Tierart/Gewicht, Grundlage, Prüfdatum,
Apothekenlistentext, Rechnung/Beleg). Fehlstellen festlegen; optionalen
Besitzerausdruck und Praxisarchiv als eigene Teilanforderungen präzisieren.

**Ergebnis:** Am 19.12.2026 abgeglichen und als umgesetzt bestätigt. Die
Umwidmung wird pro Behandlungsposition dokumentiert; die allgemeine
Apothekenlisteninformation bleibt Standardtext. Interne Falldaten sowie
Rechnungs- und Belegtexte sind getrennt und erscheinen in den jeweiligen
Ausgaben. Die Dokumentation bleibt nach Storno nachvollziehbar. Ein gesonderter
Besitzerausdruck und Praxisarchiv sind nicht Teil dieses Wunsches; Belegtext
kann auf dem vorhandenen Beleg ausgegeben werden.

Gezielte Regressionstests: `tests/test_stamm_module.py`, insbesondere
`test_umwidmung_pro_position_ohne_lagerzugang` und
`test_umwidmung_ausgaben_und_storno`.

**Abnahme:** Fallbezogene Daten bleiben pro Position korrekt zugeordnet,
erscheinen nur in den vorgesehenen Ausgaben und bleiben nach Änderung,
Storno und erneutem Öffnen nachvollziehbar. Kein pauschales Stammdatenfeld
ersetzt die Falldokumentation.

### 4. Humanarzneimittel-Rezept- und Abgabenachweis – erledigt

Punkt 4 ist für den vereinbarten Heimtierumfang abgeschlossen. Die Praxis
hat den Rezeptstorno und das anschließende Löschen der verknüpften
Medikamentenposition bestätigt. Weiterführende TAM-Arbeiten sind als
separate Erweiterungen zu verstehen.

**Ziel:** Den separaten Rezept- und Archivprozess für Humanarzneimittel
definieren und umsetzen.

**Arbeit:** Praxisablauf und nötige Pflichtfelder konkretisieren: Rezept,
Besitzerausdruck, Praxisexemplar/Archiv, Apotheke, Rezeptnummer, Datum,
Sonderrezepte/Rezepturen. Einen früheren AuA-Nachweis nicht separat nachbauen,
da er bei lebensmittelliefernden Tieren durch die Verschreibung ersetzt wurde.
Den bayerischen Zusatztext als konfigurierbare Praxisvorlage behandeln.

**Rechts- und Bestandsabgleich 19.12.2026:** Die bisherige Umsetzung in
`vs_umwidmung` dokumentiert fallbezogene Kaskadenangaben und kann einen
ergänzenden Rezept-/Belegtext drucken. Sie erzeugt und archiviert aber keine
Verschreibung. Die gesetzlichen Pflichtangaben für tierärztliche
Verschreibungen ergeben sich aus AMVV § 2 Abs. 1; elektronisch geführte
Verschreibungen und Nachweise müssen nach TÄHAV § 16 übersichtlich,
zeitlich geordnet, lesbar und unveränderlich aufbewahrt werden. Für den
Bezug über eine Apotheke verlangt TÄHAV § 18 die dort genannten Ausfertigungen
und Kennzeichnungen. In Bayern beschreibt das LGL die fallbezogenen Nachweise
und Aufbewahrung ebenfalls nach diesen Bundesvorgaben; ein zusätzlicher
allgemein verpflichtender bayerischer Rezeptzusatz wurde in den amtlichen
Quellen nicht gefunden. Der AuA-Beleg ist kein eigenes Pflichtdokument mehr:
bei lebensmittelliefernden Tieren ersetzt ihn die Verschreibung.
Quellen und Feldzuordnung: [docs/humanarzneimittel-rezept.md](docs/humanarzneimittel-rezept.md).

**Umsetzung 19.12.2026:** Fallbezogene Rezeptakte mit automatisch vergebener
Nummer, getrennten Besitzer-/Praxisexemplaren, Druck-Snapshot und SHA-256-
Prüfung ergänzt. Pflichtangaben werden serverseitig geprüft; Rezepturen
verlangen Zusammensetzung und Gebrauchsanweisung. Ein optionaler Zusatztext
ist je Praxis in der Rezeptvorlage speicherbar und wird beim Erstellen
eingefroren. Der Eintrag ist aus der fallbezogenen Umwidmung erreichbar und
später wieder druckbar. Migration: `vs/tools/sql/2026-12-19_humanarzneimittel_rezept.sql`.

**Grenze / offene Entscheidung:** BtM-Rezepte benötigen amtliche dreiteilige
Formblätter und einen eigenen gesetzlichen Ablauf. Die Anwendung verweigert
für als BtM markierte Präparate das allgemeine Formular; diese Rezepte müssen
weiterhin auf dem amtlichen Formular ausgestellt werden. Ob und wie BtM-
Formularnummern oder Praxisexemplare zusätzlich in Vetsoft referenziert werden
sollen, ist mit der Praxis zu entscheiden. Die allgemeine Rezeptausgabe wurde
nicht als BtM-Formular freigegeben. Siehe [Fachquellen und Abgrenzung](docs/humanarzneimittel-rezept.md).

**Noch offen:** Ergänzende Erfassung amtlicher BtM-Formularnummern und des
Praxisexemplars bei Bedarf; Abnahme der Ausdrucke und Pflichtfelder durch die
Praxis; Regressionstests für Pflichtfeldvalidierung, Zuordnung,
Unveränderlichkeit, Wiederauffinden und Vorlagentrennung. Andere gesetzliche
Sonderformulare werden nicht durch den allgemeinen Rezeptdruck ersetzt.

**Umfangsentscheidung:** Im ersten Schritt nur Heimtiere, die nicht der
Gewinnung von Lebensmitteln dienen. Lebensmittel liefernde Tiere und deren
besondere Ausfertigungen bleiben ausdrücklich außerhalb dieses Umfangs.

**Zusätzlicher TAM-Abgleich nach Recherche in den Projektunterlagen:** Die
Wunschliste unter `/home/dirk/Dokumente/VS/Vetsoft-Wunschliste-und-Ableitungen.md`
enthält den Wunsch nach Rezept- und Abgabenachweisen, aber noch keinen HI-Tier-
Tierartabgleich. Im Code und in [docs/hit-tam-datenbank.md](docs/hit-tam-datenbank.md)
ist die technische Grundlage vorhanden: `TAM_ARZNX.CSV` führt je Packung
Zulassungsnummer, Katalogtyp, Gültigkeitszeitraum und Tierart-Flags. Der Parser
speichert die Tierarten derzeit als Text in `vs_tam_arznei.tierarten`; die
Zuordnungsvorschläge berücksichtigen sie noch nicht. Der Importzeitpunkt wird
ebenfalls nicht gespeichert.

Erweiterung des Arbeitsschritts: (1) beim Rezept die passende amtliche
Produkt-/Zulassungszeile der importierten TAM-Liste auswählen; (2) deren
Katalogtyp, Gültigkeit und Tierart mit dem Patienten abgleichen; (3) Treffer,
Abweichung, abgelaufenen oder fehlenden Datensatz sichtbar machen und die
Quelle samt Prüfstand am Rezept-Snapshot festhalten; (4) bei Abweichung den
Tierarzt zur Prüfung der Zulassung und Kaskade führen und die geprüfte
Entscheidung fallbezogen dokumentieren. Eine Abweichung allein beweist weder
eine fehlende Zulassung noch eine zulässige Umwidmung. Vetsoft darf daraus
keine Zulassungs-, Abgabe- oder Umwidmungsentscheidung ableiten und darf
Stammdaten oder Falldokumentation nicht automatisch ändern. Der TAM-Katalog
ist ein Abgleichhinweis; fachliche Freigabe und Dokumentation bestätigt die
behandelnde Tierärztin oder der behandelnde Tierarzt.

**Bestandsbefund:** `hit_tam_vorschlag()` vergleicht derzeit Marke, Stärke,
Darreichungsform und Packungsgröße; `tierarten` und `katalog` dienen dort
nicht als Filter. Die Vorschläge werden nur für Antibiotika erzeugt. Eine
allgemeine Arzneimittelsuche oder belastbare Verknüpfung eines eigenen
Präparats mit der amtlichen Zulassungszeile fehlt noch. Vor der Abweichungs-
Prüfung sind deshalb eine nachvollziehbare Produktzuordnung und ein
Importzeitpunkt für den TAM-Katalog zu ergänzen.

**Vorgehensweise für Produktzuordnung und Tierartprüfung:**

1. **Zuordnungseinheit:** Ein Vetsoft-Abgabeartikel (`vs_medikament`) wird
   einer TAM-Packungszeile zugeordnet, identifiziert durch `znr + enr + pid`
   (und, sofern vorhanden, `upd`). Die TAM-Liste ist packungsbezogen; deshalb
   werden nicht nur Präparatnamen oder Wirkstoffe miteinander verknüpft.
   Die vorhandene `vs_tam_zuordnung` bleibt ausschließlich für HI-Tier-
   Meldung, TAM-Einheit und Teilpackungsumrechnung zuständig. Für den
   Rezeptabgleich wird eine getrennte Zuordnung mit Quelle, Match-Methode,
   bestätigendem Benutzer und Bestätigungszeitpunkt angelegt.
2. **Kandidaten in dieser Reihenfolge ermitteln:** (a) bereits bestätigte
   Verknüpfung; (b) exakte bekannte TAM-Schlüssel oder identische
   GTIN/Barcode, falls der Vetsoft-Wert tatsächlich eine GTIN ist; (c)
   normalisierter Marken-/Präparatname; (d) Kandidaten mit passender Stärke,
   Darreichungsform, Packungsgröße und Hersteller bevorzugen. Schreibweisen
   werden für den Suchvergleich vereinheitlicht (Groß-/Kleinschreibung,
   Leerzeichen, Satzzeichen, Einheiten), Originalwerte bleiben sichtbar.
   Wirkstoffähnlichkeit darf Kandidaten ergänzen, aber niemals allein eine
   Produktidentität bestätigen. Tierart und Katalogklasse sind keine
   Suchfilter: Sonst würden gerade die abweichenden Zulassungszeilen
   verschwinden.
3. **Vorschläge prüfen lassen:** Die Trefferliste zeigt Vetsoft- und
   TAM-Originalbezeichnung, Hersteller, Stärke/Form/Packungsangaben,
   `znr/enr/pid/upd`, Katalogklasse, Gültigkeit und Tierart-Flags nebeneinander.
   Eine Rangfolge hilft bei der Prüfung; auch ein eindeutiger Treffer wird
   erst nach expliziter Auswahl durch eine berechtigte Person gespeichert.
   Mehrere plausible Treffer bleiben mehrdeutig. Kein oder mehrdeutiger
   Treffer bedeutet „ungeklärt“, nicht „nicht zugelassen“.
4. **Prüfung für den konkreten Heimtierfall:** Nach bestätigter Zuordnung
   werden Tierart des Patienten und TAM-Eintrag zum Rezeptdatum verglichen.
   Das Ergebnis wird als `passend gelistet`, `Tierartabweichung`,
   `Humanarzneimittel`, `am Rezeptdatum abgelaufen`, `nicht zugeordnet`,
   `mehrdeutig` oder `Datenstand fehlt/veraltet` angezeigt. Die Prüfung
   berücksichtigt Katalogklasse und Gültigkeitsintervall ebenso wie das
   Tierart-Flag. Hund und Katze werden auf die HI-Tier-Felder `TAMA_HUND` und
   `TAMA_KATZE` abgebildet; nicht unterstützte oder nicht eindeutig
   abbildbare Tierarten erhalten keinen stillschweigenden Treffer.
5. **Abweichung bearbeiten:** Bei einer Abweichung öffnet Vetsoft die
   fallbezogene Prüfung. Tierärztin/Tierarzt prüft Produktinformation bzw.
   aktuelle Zulassungsquelle und dokumentiert die fachliche Entscheidung
   sowie gegebenenfalls die Umwidmung in `vs_umwidmung`. Der TAM-Befund kann
   mit den Schlüsseln, Flags, Gültigkeitsdaten und dem verwendeten
   Listenstand in den unveränderlichen Rezept-Snapshot übernommen werden.
   Vetsoft ändert dabei weder `vs_med_typ.zulassung` noch die Umwidmung
   automatisch. Auch „passend gelistet“ ist ein Listenabgleich, keine
   automatische Verordnungsfreigabe.
6. **Listenstand sichern:** Der TAM-Import erhält Importzeitpunkt,
   Quelldatei-Prüfsumme und Zeilenzahl. Die Rezeptprüfung speichert den
   Importstand und die geprüfte TAM-Zeile, damit spätere Listenimporte die
   damalige Anzeige nicht rückwirkend verändern. Veraltete oder fehlende
   Importmetadaten werden deutlich als nicht verlässlich aktuell markiert.

**Automatisierung und Datenpflege:** Eine teilweise Automatisierung ist
machbar. Schon der heutige TAM-Import übernimmt exakt passende Schlüssel aus
`vs_medikament.barcode` (Zulassungsnummer) und `delta` (Packungs-ID), sofern
diese Werte dort gepflegt sind. Laut Bestandsbefund sind solche Felder in der
Praxis jedoch meist leer. Für die übrigen Artikel kann Vetsoft automatisch
Kandidaten nach Name, Stärke, Form, Packungsgröße und Hersteller sortieren;
das ist wegen uneinheitlicher Bezeichnungen keine sichere Identifikation.
Darum dürfen auch eindeutige Namensvorschläge nicht ohne Bestätigung als
Zuordnung gespeichert werden. Die Datenpflege besteht im Alltag zunächst
darin, Vorschläge zu prüfen und bestätigte TAM-Schlüssel zu hinterlegen.
Bei neuen Artikeln oder geänderten TAM-Packungszeilen wird die Zuordnung
erneut als prüfbedürftig angezeigt; bei unverändertem Schlüssel bleibt die
Bestätigung bestehen. Eine automatische Übernahme ist nur für eine exakte,
eindeutige Schlüsselübereinstimmung vertretbar und soll als maschinell
ermittelt gekennzeichnet sowie nachvollziehbar protokolliert werden.

**Zyklische TAM-Aktualisierung:** Der bestehende Import lädt
`TAM_ARZNX.CSV` derzeit auf Knopfdruck von HI-Tier oder nimmt die Datei als
Upload entgegen. Er ist wiederholbar und ergänzt/aktualisiert Zeilen, löscht
aber keine Datensätze; ein geplanter Zeitlauf oder Importprotokoll fehlt.
Vorgesehen ist ein täglicher automatischer Abruf außerhalb der Praxiszeiten
mit folgenden Schutzschritten: Download in eine temporäre Datei, SHA-256 und
Zeitpunkt erfassen, CSV-Kopf und Pflichtfelder prüfen, Mindestumfang und
Schlüssel-Duplikate validieren, dann den vollständigen Import in einer
Transaktion anwenden. Bei Netzwerk-, Format- oder Plausibilitätsfehlern
bleibt der letzte gültige Katalog aktiv und die Administration erhält einen
sichtbaren Fehlerhinweis. Erfolgreiche Läufe protokollieren Dateiprüfsumme,
Zeilenzahl, neue/geänderte Datensätze und Laufzeit; unveränderte Prüfsumme
überspringt den Datenimport, aktualisiert aber den letzten erfolgreichen
Prüfzeitpunkt. Ein täglicher Lauf hält den Datenstand frisch, ohne
HI-Tier-Verfügbarkeit für jeden Rezeptdruck vorauszusetzen; eine manuelle
„jetzt aktualisieren“-Funktion samt Upload bleibt als Ausweichweg bestehen.
Ist der letzte erfolgreiche Abruf älter als sieben Tage, wird der
Tierartabgleich als veraltet markiert. Geplante Abrufe benötigen
Netzwerkzugriff auf HI-Tier und einen verfügbaren Scheduler (Cron oder
Systemdienst); in Installationen ohne diese Voraussetzungen bleibt der
manuelle Import nutzbar und sein Datenalter sichtbar.

**Umsetzung in zwei Schritten:** Zuerst eine allgemeine Prüfansicht für
Heimtier-Abgabeartikel mit ungeklärten Zuordnungen und expliziter
Bestätigung und einen sichtbaren Status zur Aktualität des TAM-Katalogs;
danach denselben bestätigten Link beim Rezeptdruck für Fallstatus und
Snapshot nutzen. Der zyklische Import wird als eigener Infrastrukturbaustein
mit Importprotokoll umgesetzt und darf den Rezeptablauf bei einem
vorübergehenden HI-Tier-Ausfall nicht blockieren. So kann der Bestand
systematisch abgearbeitet werden, während Vorschläge und Katalogstand
prüfbar bleiben.

**Erster Umsetzungsschritt:** In der Karteikarten-Schnelleingabe wird bei
einer bereits gespeicherten TAM-Packungszuordnung zum Behandlungsdatum
geprüft, ob das Tierarzneimittel-Katalogkennzeichen und das Tierart-Flag zum
Patienten passen. Bei einer Abweichung erscheint die Warnung und die vorhandene
fallbezogene Umwidmungsdokumentation öffnet mit TAM-Befund als editierbarem
Vorschlag. Die Prüfung wird serverseitig wiederholt und die Bestätigung mit
der Position gespeichert. Unzugeordnete Medikamente bleiben ungeklärt; der
automatische Such-/Bestätigungsablauf für den gesamten Bestand und der
zyklische Import sind weitere Umsetzungsschritte.

**Datenquelle und Aussagegrenze:** Der TAM-Katalog wurde für den Kontext des
TAMG bereitgestellt und ersetzt keine vollständige Prüfung der aktuellen
Zulassung eines Arzneimittels. Ein Treffer, fehlender Treffer oder eine
Tierartabweichung ist deshalb ein Prüfhinweis; die rechtliche und
therapeutische Beurteilung bleibt bei der behandelnden Tierärztin bzw. dem
behandelnden Tierarzt.

**Abnahme:** Rezept und Praxisexemplar lassen sich dem Fall zuordnen und
wiederfinden; notwendige Angaben werden vollständig erfasst; optionale
Vorlagentexte sind je Praxis konfigurierbar und nicht global erzwungen.

### 5. Nachvollziehbare Lagerausbuchung für Verlust und Entsorgung — umgesetzt

**Ziel:** Abgelaufene, entsorgte, beschädigte und zurückgerufene Bestände mit
einer nachvollziehbaren Lagerbewegung ausbuchen.

**Arbeit:** Bestehende manuelle Ausbuchung und Impfstoff-Verfallüberwachung
prüfen. Bewegung um Grund, Menge, Zeitpunkt, Benutzer und sofern vorhanden
Charge/Verfalldatum ergänzen. Verfallhinweis mit passender Ausbuchungsaktion
verbinden, ohne Bestände stillschweigend zu verändern.

**Abnahme:** Ausbuchung erzeugt eine unveränderlich nachvollziehbare Bewegung;
Bestand und Bewegungsprotokoll stimmen; Grund und Benutzer sind sichtbar;
Abbruch oder ungültige Menge verändert den Bestand nicht.

**Umsetzung:** Verfallhinweise für Impfstoffe und für Medikamentenzugänge
mit erfasstem Verfalldatum öffnen eine Ausbuchung mit vorbelegtem Artikel,
Datum, Grund, Charge und Verfalldatum. Im manuellen Formular sind nur Menge
und Grund erforderlich. Eine Gegenbuchung stellt den Bestand wieder her.
Ursprung und Korrektur bleiben im Protokoll verknüpft.

### 6. Berichtsvorlagen aus der Patientenhistorie

**Ziel:** Kliniküberweisung, Versicherungsbericht sowie Labor-/Diagnosebericht
mit eindeutiger Zeitraumwahl aus der Historie erstellen.

**Arbeit:** Benötigte Vorlagen und Berichtsinhalte mit der Praxis festlegen.
Einheitlichen Einstieg „Bericht aus Historie erzeugen“ und Zeitraumwahl
konzipieren; Stammdaten und relevante Behandlungen gezielt zusammenführen.

**Abnahme:** Jede Vorlage erzeugt einen bearbeitbaren Bericht für den gewählten
Patienten und Zeitraum; enthaltene Daten sind nachvollziehbar und fehlende
Angaben werden nicht erfunden.

**Umsetzung:** In der Karteikarte stehen alle drei Vorlagen als bearbeitbare
Entwürfe mit A4-Druckvorschau sowie PDF-, DOCX- und Text-Download bereit. Das
DOCX enthält Titel, Abschnitts- und Behandlungsüberschriften sowie
Feldbezeichnungen als Formatvorlagen und lässt sich in LibreOffice Writer oder
Microsoft Word weiterbearbeiten. Die Anschrift ist als eigener Adressblock
abgesetzt. Der
Zeitraum gilt einschließlich beider
Grenzen, für Behandlungen nach Behandlungstag und für Labor nach Befunddatum.
Behandlungs- und Labor-IDs verweisen auf die Herkunft. Freitextübernahme
kann vor dem Erstellen angepasst werden. Angaben zu Empfängern, Versicherung
und fachlicher Beurteilung bleiben zur Ergänzung im Entwurf.

### 7. KI-Leitplanke für spätere Assistenz dokumentieren

**Ziel:** Festhalten, welche Assistenzfunktionen vertretbar wären und welche
Entscheidungen bei Tierärzt:innen und maßgeblichen Fachquellen bleiben.

**Arbeit:** Ohne eine konkrete KI-Funktion einzuführen, eine kurze
Produktanforderung dokumentieren: mögliche Strukturierung, Quellenzusammen-
stellung, Berichtsentwurf und Plausibilitätsprüfung; Ausschluss automatischer
verbindlicher Aussagen zu Zulassung, Abgabeverbot, Dosierung, Umwidmung und
Pflichtdokumentation.

**Abnahme:** Dokumentation benennt Zweck, Grenzen und fachliche Quellen
(Vetidata, amtliche Daten, zuständige Fachbehörde). Eine spätere Umsetzung
braucht einen eigenen Plan und fachliche Freigabe.

## Reihenfolge

Empfohlene Reihenfolge: **1 → 2 → 3 → 4 → 5 → 6 → 7**. Schritt 1 reduziert
Risiken bei Medikamentenauswahl; Schritte 3 und 4 hängen fachlich zusammen,
bleiben aber getrennt abnehmbar. Schritt 7 ist eine Dokumentationsaufgabe und
kann nach Bedarf vorgezogen werden.

## Nicht Teil dieser Liste

- Bereits erledigte Installations- und Dokumentationsarbeit 3.6.
- Offene Abnahmen aus anderen Arbeitspaketen (Touchgeräte, Praxis-LIVE-TSE,
  Gerätehardware); diese bleiben in `FORTSCHRITT.md`.
