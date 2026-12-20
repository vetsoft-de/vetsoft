# Tierärztliche Rezepte für Heimtiere

## Geltungsbereich

Der erste Umsetzungsschritt gilt für Heimtiere, die nicht der Gewinnung von
Lebensmitteln dienen. Lebensmittel liefernde Tiere, deren besondere
Verschreibungs- und Aushändigungsregeln sowie der frühere AuA-Beleg sind nicht
Teil dieses Ablaufs.

## Manuell starten und Medikamente auswählen

Über **„Rezept erstellen“** in der Behandlungsleiste lässt sich ein Rezept
unabhängig von einer Medikamentenposition und vom Praxisbestand beginnen.
Erfasste Medikamentenpositionen der Behandlung können per Checkbox in eine
Rezeptliste übernommen werden. Zusätzlich lassen sich weitere Arzneimittel
als Freitext hinzufügen, etwa wenn sie nicht im Bestand geführt werden. Für
jeden Listeneintrag wird ein separates Rezept mit eigener Stärke, Menge und
Dosierung angelegt. Eine Positionsauswahl wird mit der Behandlungsposition
verknüpft; ein Freitextrezept bleibt direkt der Behandlung zugeordnet.

Bei einer ausgewählten Medikamentenposition prüft Vetsoft, ob sie als
Betäubungsmittel markiert ist. Freitexteinträge können nicht automatisch
gegen diese Stammdaten geprüft werden; dafür verlangt die Eingabe eine
Bestätigung und weist auf das amtliche Sonderformular hin.

## Rechtsgrundlage und Feldzuordnung

Für ein verschreibungspflichtiges Humanarzneimittel verlangt § 2 AMVV unter
anderem Angaben zur verschreibenden tierärztlichen Person und Praxis, Datum,
Tierhalter, Arzneimittel und Stärke, Menge, Dosierung, Gültigkeitsdauer sowie
bei tierärztlichen Verschreibungen Dosierung pro Tier und Tag und
Anwendungsdauer. Hinzu kommen die eigenhändige Unterschrift oder bei
elektronischer Verschreibung die qualifizierte elektronische Signatur.
Apothekenrezepturen benötigen zusätzlich Zusammensetzung und
Gebrauchsanweisung. Sonderregeln, etwa für Betäubungsmittel, gelten zusätzlich
und werden durch diesen allgemeinen Rezeptablauf nicht ersetzt.

Die Praxisakte speichert die Angaben und einen unveränderlichen Snapshot des
ausgegebenen Rezeptdokuments. Ein nachträglicher Korrekturbedarf wird als
neues, auf das ursprüngliche Rezept bezogenes Dokument abgelegt; das frühere
Exemplar bleibt nachvollziehbar. Papierausdrucke für Besitzer und Praxis
werden als getrennte Exemplare gekennzeichnet. Die Praxis prüft vor Ausgabe
die tatsächliche Unterschrift und die jeweils einschlägigen Sonderregeln.

Nach § 16 TÄHAV müssen tierärztliche Verschreibungen und Nachweise
übersichtlich, allgemein verständlich und zeitlich geordnet geführt werden.
Elektronische Aufbewahrung ist zulässig, wenn Lesbarkeit während der
Aufbewahrungszeit und Unveränderlichkeit gewährleistet sind. Das LGL Bayern
weist darauf hin, dass bei verschreibungspflichtigen Arzneimitteln für nicht
lebensmittelliefernde Tiere die Verschreibung angefertigt werden muss; ihre
Aushändigung ist nicht in jedem Fall vorgeschrieben. Bei einer Abgabe ist die
schriftliche oder elektronische Behandlungsanweisung auszuhändigen.

Ein allgemein verpflichtender bayerischer Zusatztext war in den geprüften
amtlichen Quellen nicht ausgewiesen. Ein praxiseigener Ergänzungstext wird
deshalb als optionale Vorlage geführt und nicht automatisch in jedes Rezept
übernommen.

## Technischer Umsetzungsplan

Vor der ersten Nutzung die Migrationen
`vs/tools/sql/2026-12-19_humanarzneimittel_rezept.sql` und
`vs/tools/sql/2026-12-19_humanrezept_unabhaengig.sql` über das Migrationstool
einspielen.

1. Rezeptakte mit Fall-, Besitzer-, Patienten- und Medikamentenbezug sowie
   Rezeptnummer, Ausstellungsdatum, Apotheke/Empfänger und Status anlegen.
2. Pflichtfelder für Tierhalter, Arzneimittel, Stärke, Darreichungsform,
   Menge, Dosierung pro Tier und Tag, Anwendungsdauer und Gültigkeit erfassen.
   Rezepturfelder nur bei Rezepturen verlangen.
3. Druckausgabe mit getrennten Besitzer- und Praxisexemplaren erstellen und
   jede ausgegebene Fassung als unveränderlichen Snapshot archivieren.
4. Ein optionaler Zusatztext kann je Praxis konfiguriert werden; bestehende
   Rezepte bleiben bei Änderung der Vorlage unverändert.
5. Tests prüfen Pflichtfeldvalidierung, Fallzuordnung, beide Exemplare,
   Unveränderlichkeit, Wiederauffinden und Vorlagentrennung.

## Quellen

### Versehentlich archiviertes Rezept stornieren

In der Behandlung **Rezept erstellen** öffnen. Unter **Archivierte Rezepte**
beim betreffenden Rezept **Rezept stornieren** wählen, den Grund eingeben
und den Storno bestätigen. Vetsoft speichert Zeitpunkt, Benutzer und Grund
und kennzeichnet die Archivansicht als storniert. Das ursprüngliche
Rezeptdokument bleibt gespeichert. Die Verknüpfung zur Position wird gelöst.
Die Position lässt sich anschließend löschen, sofern kein weiteres aktives
Rezept darauf verweist und die Behandlung Änderungen zulässt.

Voraussetzung ist die Migration `2026-12-19_humanrezept_storno.sql`.

- [AMVV § 2 – Inhalt der Verschreibung](https://www.gesetze-im-internet.de/amvv/__2.html)
- [TÄHAV § 16 – Aufzeichnungen und Nachweise](https://www.gesetze-im-internet.de/t_hav_2025/__16.html)
- [TÄHAV § 18 – Bezug über die Apotheke](https://www.gesetze-im-internet.de/t_hav_2025/__18.html)
- [LGL Bayern – FAQ zum Tierarzneimittelrecht, Kapitel 6](https://www.lgl.bayern.de/tiergesundheit/tierarzneimittel/faq_tierarzneimittelrecht.htm)
- [LGL Bayern – Übersicht zu Nachweisen bei Abgabe und Anwendung](https://www.lgl.bayern.de/tiergesundheit/tierarzneimittel/doc/tieraerztliche_doku-pflichten_abgabe_anwendung.pdf)

Die Dokumentation beschreibt die technische Unterstützung und ersetzt keine
Prüfung der konkreten Verschreibung durch die behandelnde Tierärztin oder den
behandelnden Tierarzt.

## Abgrenzung Betäubungsmittel

BtM dürfen nur mit einem amtlichen dreiteiligen BtM-Rezept verschrieben
werden; dieses Rezept wird personenbezogen für den Tierarzt ausgegeben. Der
allgemeine Vetsoft-Ausdruck ist dafür nicht zugelassen. Als BtM markierte
Medikamente aus Vetsoft-Positionen werden deshalb vom allgemeinen Rezeptablauf
abgewiesen. Bei manuellem Freitext kann Vetsoft den Arzneimittelnamen nicht
gegen die BtM-Kennzeichnung im Praxisstamm prüfen; hierfür ist vor dem
Fortfahren eine ausdrückliche Bestätigung erforderlich. Diese Bestätigung
ersetzt nicht die Prüfung durch die verschreibende Person. Ob Vetsoft
amtliche Formularnummern und archivierte Praxisexemplare zusätzlich
referenzieren soll, bleibt eine Praxisentscheidung.

- [BfArM – BtM-Rezepte und Verschreibung](https://www.bfarm.de/DE/Bundesopiumstelle/Betaeubungsmittel/BtM-Rezepte-Verschreibung/_artikel.html)
- [BtMVV § 8 – Amtliches Formblatt](https://www.gesetze-im-internet.de/btmvv_1998/__8.html)
- [BtMVV § 9 – Pflichtangaben](https://www.gesetze-im-internet.de/btmvv_1998/__9.html)
