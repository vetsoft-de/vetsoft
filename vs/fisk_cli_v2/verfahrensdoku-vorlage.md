# Verfahrensdokumentation Kassensystem

**{{praxis_name}}**

{{praxis_absender}}

| | |
|---|---|
| Steuernummer | {{steuernummer}} |
| Inhaber/in | {{inhaber}} |
| Stand dieser Dokumentation | {{erstellt_am}} |
| Erstellt aus | Datenbank `{{datenbank}}`, Vetsoft-Stand {{codestand}} |

Diese Dokumentation beschreibt, wie die Praxis ihre Kasseneinnahmen mit der
Praxisverwaltung Vetsoft erfasst, mit einer technischen Sicherheitseinrichtung
(TSE) absichert und für eine Prüfung bereitstellt (§ 146a AO, KassenSichV,
GoBD). Die Abschnitte mit Zahlen sind aus dem System erzeugt und spiegeln den
Stand am Erstellungstag. Die übrigen Angaben stammen von der Praxis.

## 1. Allgemeine Beschreibung

### 1.1 Einsatz des Systems

Vetsoft ist die Praxisverwaltung der Tierarztpraxis. Sie erfasst Behandlungen
und Leistungen, erstellt Rechnungen und nimmt Zahlungen entgegen. Die Kasse ist
kein eigenes Gerät, sondern Teil von Vetsoft: Jede Bar- und Kartenzahlung wird
an einem Arbeitsplatz in Vetsoft gebucht und dabei von der TSE signiert.

| | |
|---|---|
| Inbetriebnahme Vetsoft | {{inbetriebnahme_vetsoft}} |
| Inbetriebnahme TSE | {{inbetriebnahme_tse}} |
| Arbeitsplätze mit Kassenfunktion | {{arbeitsplaetze}} |
| Kartenterminal | {{kartenterminal}} |
| Server (Standort, Gerät) | {{server}} |
| Betreuung Technik | {{zustaendig_technik}} |
| Verantwortlich Kasse in der Praxis | {{zustaendig_kasse}} |
| Steuerberatung | {{steuerberatung}} |

### 1.2 Mitteilung an das Finanzamt (§ 146a Abs. 4 AO)

{{kassenmeldung}}

### 1.3 Chronik

| Datum | Ereignis |
|---|---|
{{tabelle_chronik}}

## 2. Technische Sicherheitseinrichtung (TSE)

### 2.1 Eingesetzte TSE

Die Praxis nutzt die Cloud-TSE des Anbieters fiskaly GmbH (Produkt „SIGN DE“).
Vetsoft ist als Kassen-Client an einer TSS (Technical Security System)
angemeldet.

| | |
|---|---|
| TSS-ID | {{tse_id}} |
| Seriennummer der TSS | {{tss_seriennummer}} |
| BSI-Zertifizierungs-ID | {{tss_bsi_id}} |
| Zustand der TSS | {{tss_status}} |
| Umgebung bei fiskaly | {{tss_umgebung}} |
| TSS angelegt / initialisiert | {{tss_angelegt}} |
| Zertifikat der TSS gültig bis | {{tss_zertifikat_bis}} |
| Kassen-Client-ID | {{client_id}} |
| Seriennummer des Kassen-Clients (steht auf dem Beleg) | {{client_seriennummer}} |
| Zustand des Kassen-Clients | {{client_status}} |
| Kasse für DSFinV-K bei fiskaly registriert | {{dsfinvk_kasse}} |

{{fiskaly_hinweis}}

### 2.2 Bisher verwendete TSS

Aus dem TSE-Journal von Vetsoft (jede signierte oder begonnene Transaktion):

| TSS-ID | Seriennummer Kassen-Client | Umgebung | erste Transaktion | letzte Transaktion | Transaktionen |
|---|---|---|---|---|---|
{{tabelle_tss_historie}}

### 2.3 Ablauf einer Signatur

1. Beim Buchen einer Zahlung startet Vetsoft eine Transaktion bei der TSE.
2. Vetsoft schließt die Transaktion mit dem Beleginhalt ab (Beträge je
   Steuersatz, Zahlart). Die TSE vergibt Transaktionsnummer, Zeitpunkte und
   Signatur.
3. Vetsoft speichert die vollständige Antwort der TSE in seinem TSE-Journal
   (Tabelle `vs_transaction`) und verknüpft sie mit der Zahlung bzw.
   Kassenbuchung.
4. Auf der Rechnung werden Seriennummer, Transaktionsnummer, Zeitpunkte,
   Signaturzähler, Signatur und QR-Code der TSE gedruckt (Belegausgabe,
   § 146a Abs. 2 AO).

Das Journal schreibt über eine eigene Datenbankverbindung. Ein signierter Beleg
bleibt deshalb erhalten, auch wenn die Buchung danach scheitert. Solche Belege
zeigt Vetsoft auf der Seite *DSFinV-K-Export* unter „Signiert, aber nicht
gebucht“.

### 2.4 Signierte Vorgänge

| Vorgang | Beleg bei der TSE |
|---|---|
| Zahlung, die eine Behandlung ganz begleicht | Umsatz mit Aufteilung nach Steuersatz und Zahlart |
| Teilzahlung | einmal Forderungsentstehung je Behandlung, je Zahlung eine Forderungsauflösung |
| Storno einer bezahlten Rechnung | gespiegelter Beleg mit umgekehrtem Vorzeichen (Stornorechnung mit Nummer `…S`) |
| Umschalten Bar ↔ Karte | Zahlartkorrektur ohne Umsatz |
| Kassenbewegung (Geldtransit, Privateinlage/-entnahme, Auszahlung) | nicht steuerbarer Beleg |
| Kassenabschluss | Differenz Soll/Ist und Anfangsbestand des Folgetags |

Überweisungen sind keine Kassenvorgänge und werden nicht signiert. Rechnungen
ohne Zahlung erzeugen keinen Kassenbeleg.

Belegarten im Journal (abgeschlossene Transaktionen):

| Belegart | Anzahl |
|---|---|
{{tabelle_belegarten}}

### 2.5 Einstellungen mit steuerlicher Wirkung

| | |
|---|---|
| Versteuerung | {{versteuerung}} |
| TSE-Stichtag (ab hier korrigierte Belegabbildung) | {{tse_stichtag}} |
| Rechnungsnummernkreis (Präfix) | {{rechnungskreis}} |

Bei **Ist-Versteuerung** steht die Umsatzsteuer einer Teilzahlung in der
Forderungsauflösung, bei **Soll-Versteuerung** in der Forderungsentstehung.
Die Einstellung wird vor dem Stichtag festgelegt und danach nicht geändert.
Jeder Beleg speichert, nach welcher Variante er gebildet wurde.

Ab dem **TSE-Stichtag** gilt die korrigierte Belegabbildung: Kartenzahlungen
werden als unbar signiert (vorher als bar), Teilzahlungen nach dem neuen
Forderungsmodell, Zahlungen aus der Karteikarte werden je Behandlung signiert,
Stornos werden vollständig gespiegelt. Belege vor dem Stichtag bleiben
unverändert, signierte Belege werden nie umgeschrieben.

### 2.6 Ausfall der TSE

Ist die TSE nicht erreichbar, lehnt Vetsoft die Buchung zunächst ab und zeigt
den Fehler an. Muss trotzdem kassiert werden, bucht die Mitarbeiterin mit
„Trotz TSE-Fehler buchen“. Die Zahlung wird dann ohne Signatur gespeichert und
mit dem Fehlertext gekennzeichnet. Solche Zahlungen erscheinen in der
Übersicht für die Steuerberatung als „ohne Signatur“.

Vorgehen der Praxis bei längerem Ausfall: {{tse_ausfall_vorgehen}}

## 3. Kassenabschluss und DSFinV-K

### 3.1 Tagesabschluss

Am Ende eines Kassentags zählt die Praxis den Bargeldbestand und erfasst ihn in
Vetsoft (*Kasse*). Vetsoft berechnet den Soll-Bestand (Ist des letzten
Abschlusses + Bareinnahmen + Kassenbewegungen), signiert die Differenz und den
Anfangsbestand des Folgetags und reicht den Abschluss im Format DSFinV-K bei
fiskaly ein. Ein Abschluss kann nur als letzter storniert und neu erstellt
werden. Gelingt die Einreichung nicht, kann sie nachgeholt werden; der
Abschluss in Vetsoft bleibt davon unberührt.

Gewohnter Rhythmus der Praxis: {{abschluss_rhythmus}}

| Jahr | Abschlüsse | davon storniert | bei fiskaly eingereicht | erster | letzter |
|---|---|---|---|---|---|
{{tabelle_kassenabschluesse}}

### 3.2 Daten für eine Prüfung

- **DSFinV-K-Export:** Auf der Seite *DSFinV-K-Export* in Vetsoft wird ein
  Zeitraum gewählt; fiskaly erzeugt daraus die Exportdatei (ZIP) für das
  Finanzamt. Für ganze Kalenderjahre gibt es zusätzlich das Wartungsskript
  `dsfinvk_jahresexport.php`. Bisher angeforderte Exporte: {{dsfinvk_exporte}}.
- **TSE-Export (TAR):** {{tar_export}}
- **Rechnungen und Zahlungen** liegen vollständig in der Vetsoft-Datenbank und
  können als Rechnungskopie gedruckt werden.
- **Übersicht für die Steuerberatung:** Excel-Datei je Jahr mit allen
  Zahlungseingängen, Netto-Erlösen und TSE-Status
  (`steuerberater_uebersicht.php`).

## 4. Zahlungen und Signatur je Jahr

Grundlage sind alle Zahlungseingänge in Vetsoft (`vs_bezahlt`). „Pflichtig“ sind
Bar-, Karten- und sonstige Zahlungen am Tresen, nicht Überweisungen. „Signiert“
heißt: Zu der Zahlung gibt es einen abgeschlossenen TSE-Beleg. Die Einzelheiten
stehen in der Excel-Übersicht für die Steuerberatung. Die Aufstellung beginnt
mit dem Jahr {{zahlungen_ab}}.

| Jahr | Zahlungen | Überweisungen | pflichtig | signiert | ohne Signatur | Brutto ohne Signatur |
|---|---|---|---|---|---|---|
{{tabelle_zahlungen}}

TSE-Transaktionen je Jahr laut Journal:

| Jahr | abgeschlossen | abgebrochen | nur begonnen |
|---|---|---|---|
{{tabelle_journal_jahre}}

<!-- wenn:altlasten -->
### 4.1 Erläuterung zu Zahlungen ohne Signatur und Altlasten

Bei der Überprüfung der Kasse im November 2026 sind in der früheren Oberfläche
von Vetsoft (bis August 2026) folgende Fehler aufgefallen. Rechnungen, Zahlungen
und Kassenbuch sind davon nicht betroffen, es fehlt bzw. stimmt nur etwas in der
Übermittlung an die TSE bzw. an fiskaly.

- **Sammelzahlungen:** Wurde eine Zahlung auf mehrere Behandlungen verteilt,
  hat die frühere Oberfläche oft nur eine Behandlung signiert. Der Beleg deckt
  dann nur deren Teilbetrag.
- **Kartenzahlungen** wurden bis zum TSE-Stichtag als Barzahlung signiert.
- **Kassenbewegungen** wurden signiert, die Antwort der TSE aber nicht
  vollständig gespeichert.
- **Tagesabschlüsse** wurden teils nicht bei fiskaly eingereicht oder nicht
  als eingereicht vermerkt.

Vorgehen zur Aufarbeitung:

- Die Belege offener Kassenbewegungen werden bei fiskaly abgefragt und
  unverändert ins Journal übernommen. Nur bei der TSE wirklich offene Vorgänge
  werden abgebrochen, nicht nachträglich signiert, weil sie sonst ein falsches
  (heutiges) Datum trügen.
- Nicht eingereichte Abschlüsse werden mit ihrem ursprünglichen Datum
  nachgereicht. Abschlüsse der früheren Oberfläche bleiben bestehen. Ersetzte
  Einreichungen bleiben bei fiskaly als „gelöscht“ nachvollziehbar.
- Zahlungen ohne Signatur werden nicht nachträglich signiert. Sie sind in der
  Übersicht für die Steuerberatung einzeln aufgeführt.

Stand der Aufarbeitung in dieser Praxis: {{altlasten_stand}}
<!-- ende:altlasten -->

## 5. Ordnungsmäßigkeit und internes Kontrollsystem

### 5.1 Zugriff und Berechtigungen

Jede Person meldet sich mit eigenem Benutzernamen und Passwort an; nach
mehreren Fehlversuchen wird die Anmeldung gesperrt. Rechte werden je Benutzer
vergeben, unter anderem für das Löschen und Ändern von Behandlungen, Positionen
und Zahlungen sowie für die Umsatzauswertungen.

| | |
|---|---|
| Aktive Benutzer | {{benutzer_aktiv}} |
| davon mit Umsatz-Recht | {{benutzer_umsatz}} |
| Regelung in der Praxis | {{berechtigungen_regelung}} |

### 5.2 Unveränderbarkeit

- Rechnungen werden nicht gelöscht, sondern storniert. Die Rechnungsnummer
  bleibt bestehen, bezahlte Rechnungen erhalten eine Stornorechnung.
- Eine Restforderung kann mit Grund ausgebucht werden. Die Ausbuchung wird
  getrennt von den Zahlungen gespeichert und nicht zurückgenommen.
- Signierte TSE-Belege und eingereichte Abschlüsse werden nie geändert.
  Korrekturen erfolgen über neue Belege bzw. durch Löschen und Neueinreichen
  bei fiskaly, das die alte Einreichung als gelöscht aufbewahrt.
- Änderungen an der Datenbankstruktur laufen nur über das Migrationstool und
  werden protokolliert ({{migrationen}}).

### 5.3 Kontrollen der Praxis

{{kontrollen}}

## 6. Betrieb, Datensicherung und Aufbewahrung

| | |
|---|---|
| Datenbank | PostgreSQL auf dem Praxisserver; die Anwendung greift mit einer eigenen Rolle ohne Administratorrechte zu |
| Nächtliche Sicherung | {{backup}} |
| Zweite Kopie außerhalb des Servers | {{zweitkopie}} |
| Aufbewahrung | {{aufbewahrung}} |

Die Daten der TSE (Signaturen, Transaktionsprotokolle) liegen zusätzlich bei
fiskaly. Die eingereichten DSFinV-K-Abschlüsse und Exporte stellt fiskaly zum
Abruf bereit.

## 7. Anmerkungen für Steuerberatung und Finanzamt

{{anmerkungen}}

---

{{unterschrift}}
