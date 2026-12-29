# Erweiterungsmodul: TSE und DSFinV-K (Fiskaly)

Nur für Praxen mit elektronischer Kasse und Cloud-TSE bei Fiskaly. Ohne dieses
Modul läuft die Kasse der Basisversion unverändert, es wird nur nichts signiert
(`tse_id` leer, siehe Konfiguration). Übersicht aller Module:
[ARCHITEKTUR.md](../ARCHITEKTUR.md#erweiterungsmodule).

**Ein- und Ausblenden:** Schalter `modul_tse` (Einstellungen → System → Module) für den
DSFinV-K-Export in *Kasse und TSE*. Bei „automatisch“ erscheint er, wenn eine `tse_id` eingetragen ist.

Weitere Doku zu diesem Modul:

- [tse-nachreichen.md](tse-nachreichen.md): Altlasten nachreichen, für die Praxis erklärt, mit Ablauf für den Techniker
- [steuerberater-uebersicht.md](steuerberater-uebersicht.md): Excel-Übersicht der TSE-Belege für die Steuerberatung
- [verfahrensdokumentation.md](verfahrensdokumentation.md): Verfahrensdokumentation der Kasse für Steuerberatung und Finanzamt erzeugen

Wartungsskripte laufen im PHP-Container und werden im Repo-Ordner aufgerufen:
`docker compose exec php-fpm-praxis php /var/www/html/vs/fisk_cli_v2/<skript>.php …`

## Aufbau

Jeder Kassenvorgang wird über eine Fiskaly-TSE signiert (KassenSichV,
§ 146a AO), die Tagesabschlüsse gehen als DSFinV-K-Kassenabschluss an
Fiskaly. Die Fachlogik liegt in Klassen unter `vs/vs_lib/` (eigener
Autoloader `vs_lib/Tse/autoload.php`, ohne Composer, damit die Kasse auch
ohne frisches `vendor/` läuft); die `*-api.php`-Dateien rufen nur noch
diese Klassen auf.

| Namespace / Datei | Inhalt |
|---|---|
| `Vetsoft\Tse` (`vs_lib/Tse/`) | Infrastruktur: `TseClient` (start → finish, bei Fehler cancel), `OffeneTransaktionen` (im Journal nur gestartete Transaktionen mit Fiskaly abgleichen: nachziehen oder abbrechen), `CurlHttpClient` (Timeout, Wiederholung nur bei idempotenten Aufrufen), `TokenProvider`, `Receipt` (Beleginhalt, Fabriken je Belegart), `Money` (Cent), `PaymentType`, `VatRate`, `TransactionJournal` (`vs_transaction`), `TseRegeln` (Stichtag/Versteuerung), `TseConfig` |
| `Vetsoft\Kasse` (`vs_lib/Kasse/`) | Fachlogik: `ZahlungService` (Rechnungszahlung, Storno, Ausbuchung, Zahlart-Umschaltung), `KassenbuchungService` (Kassenbewegung, Kassenabschluss, jeweils mit Storno), `SammelzahlungService` (Karteikarte), `TseBuchung` (signieren + Journal), `KasseFehler` (fachliche Ablehnung mit HTTP-Status) |
| `Vetsoft\Dsfinvk` (`vs_lib/Dsfinvk/`) | `DsfinvkClient` (Auth, Abschluss einreichen/löschen, Export), `ClosingBuilder` (Zeitfenster, Belegauswahl, Aggregation), `Nachreichung` (Abschlüsse ab Datum neu einreichen, mit Vorschau), `DsfinvkCurl` (ein Versuch, kein Retry) |
| `vs_lib/tse_lib.php` | nur die je Request gemeinsamen Objekte: `tse_client()`, `tse_regeln()`, `tse_journal_db()`, `tse_buchung($db)` |
| `vs_lib/dsfinvk_lib.php` | `dsfinvk_client()`, `dsfinvk_closing_builder($db)` |

| API | Service |
|---|---|
| `rechnung/rechnung-api.php` `bezahlung/create`, `bezahlung/switch_typ`, `rechnung/storno`, `rechnung/ausbuchen`, Status in `rechnung/get` | `ZahlungService` |
| `tools/kassenbewegung-api.php` `bewegung/create`, `bewegung/storno` | `KassenbuchungService` |
| `tools/kasse-api.php` `kasse/update` (mit `tse`), `kasse/storno`, `kasse/soll`, `kasse/dsfinvk_retry` | `KassenbuchungService`, `Vetsoft\Dsfinvk` |
| `kartei/karteikarte-api.php` `sammelzahlung/summen`, `sammelzahlung/insert` | `SammelzahlungService` |
| `tools/dsfinvk-api.php` `export/*`, `export/bulk_recorrect` (Massenkorrektur), `journal/waisen` | `Vetsoft\Dsfinvk` |

**Konfiguration** (`vs_config`, Admin > System:Kasse; Zugangsdaten aus der Umgebung):

- `tse_id`, `client_id`: TSS und Kassen-Client bei Fiskaly. Leer = die Kasse
  läuft ohne TSE (frische Installation), es wird nichts signiert.
  `FISKALY_API_KEY`/`FISKALY_API_SECRET` kommen aus `.env`. Neue
  Sandbox-TSS: `fisk_cli_v2/setup_new_tss.php` (CLI, per nginx gesperrt).
- `tse_stichtag` (JJJJ-MM-TT): Ab diesem Tag gilt die korrigierte
  Belegabbildung (Karte unbar, neues Forderungsmodell, Anfangsbestand im
  Folgeabschluss, Signatur der Karteikarten-Zahlungen,
  Zahlart-Korrekturbeleg, gespiegeltes Storno). **Leer = altes Verhalten.**
  Wird je Installation bewusst gesetzt (Tag nach einem Kassenabschluss) und
  in der Verfahrensdokumentation vermerkt (Abschnitt 2.5, siehe
  [verfahrensdokumentation.md](verfahrensdokumentation.md)).
- `versteuerung`: Auswahl Ist (Standard) oder Soll (§ 20 UStG), gespeichert
  als `0`/`1`. Bestimmt, wo bei Teilzahlungen die USt steht. Vor dem
  Stichtag festlegen und danach nicht mehr ändern. Jeder Entstehungsbeleg
  speichert seine Variante (`metadata.versteuerung`), alle weiteren
  Zahlungen derselben Behandlung folgen ihr.

Alles hinter dem Stichtag wirkt nur auf neue Belege; signierte Altbelege
werden nie umgeschrieben (`TseRegeln::korrigiert()`/`neuesForderungsmodell()`).

**Signatur und Journal.** `TseBuchung::signieren()` startet die
Transaktion (Journal `gv_typ = 'Init'`), schließt sie mit dem Beleg ab
und bricht sie bei Fehlern bei Fiskaly ab (Journal `'Abbruch'`, `state =
CANCELLED`). Fiskaly verlangt auch beim Abbruch einen Beleginhalt (sonst
HTTP 409); `TseClient::cancel()` schickt einen leeren Beleg vom Typ `ABORT`
(DSFinV-K „Belegabbruch“). Vor dem 20.11.2026 fehlte er, Abbrüche sind bis
dahin also nie bei Fiskaly angekommen. Das Journal `vs_transaction` schreibt über eine **eigene
DB-Verbindung** (`tse_journal_db()`): Ein signierter Beleg bleibt erhalten,
auch wenn die fachliche Buchung danach zurückgerollt wird. Bezug je Beleg:
`ref_typ`/`ref_id`/`behandlung_id`/`state`. `tse_rnr` ist historisch
mehrdeutig (Rechnungsnummer, Stornonummer `…S`, `kasseb_id`,
`BEH-<behandlung_id>` bei der Sammelzahlung) – für neue Auswertungen
`ref_typ`/`ref_id` benutzen.

**Belegarten (gv_typ).**

| Vorgang | Beleg |
|---|---|
| Zahlung deckt den offenen Rest einer Behandlung ganz (Sofortzahlung) | `Umsatz` mit USt-Aufteilung (19 %/7 %) und Zahlart |
| Teilzahlung, neues Modell (ab Stichtag) | je Behandlung **einmal** `Forderungsentstehung` **ohne Zahlung**, dann je Zahlung `Forderungsaufloesung` mit Verweis `metadata.Basistransaktion`. **Ist:** Entstehung Betrag 0 (Höhe in den Metadaten), USt in der Auflösung. **Soll:** USt in der Entstehung (dagegen die Forderung nicht steuerbar, Summe 0), Auflösung nicht steuerbar. Verknüpfung über `vs_bezahlt.transaction_id_forderung` |
| Teilzahlung, altes Modell (vor Stichtag; Rechnungen mit Alt-Forderung bleiben ganz darin) | negative Entstehung mit Zahlart + Auflösung, Verknüpfung über `tse_rnr` |
| Zahlart | `B` = `CASH`; `K` ab Stichtag `NON_CASH` (vorher `CASH`); Überweisung u. a. `NON_CASH` |
| Bar ↔ Karte umgeschaltet (ab Stichtag) | `Zahlartkorrektur`: Tausch der Zahlungsmittel ohne Umsatz, als Kassenbewegung mit Betrag 0. Abgelehnt, wenn die Zahlung schon in einem Kassenabschluss steckt (dann Storno) |
| Kassenbewegung (Privateinlage/-entnahme, Geldtransit, Auszahlung), Kassenabschluss (`DifferenzSollIst`, `Anfangsbestand`) | nicht steuerbar (`VatRate::NULL`), Zahlung = Betrag; Storno = invertierter Beleg |
| Karteikarten-Sammelzahlung (ab Stichtag) | je Behandlung `Umsatz`, `tse_rnr = BEH-<id>`, `ref_typ = behandlung` |

**Storno einer Rechnung** (`ZahlungService::stornieren()`): ohne Zahlung
nur `storno_aktiv` setzen (die Nummer bleibt, die Behandlungen werden
frei). Mit Zahlungen eine Stornorechnung `<Nummer>S` ohne eigene
fortlaufende Nummer. Vor dem Stichtag nur bei genau einer Vollzahlung
(Gegenbuchung `Umsatz`). Ab dem Stichtag wird jede Zahlung und jeder
signierte Beleg (Entstehung, Auflösungen, Umsatz) mit umgekehrtem
Vorzeichen und der Original-Zahlart gespiegelt, auch bei mehreren
Teilzahlungen und bei noch offenem Rest. Dann wird das Gezahlte erstattet,
und die Restforderung entfällt.

**Ausbuchung der Restforderung** (`rechnung/ausbuchen`, Pflichtfeld Grund):
eigene Tabelle `vs_ausbuchung`, **kein Geldeingang**. `vs_bezahlt` wird
überall als Geldeingang gelesen, Ausbuchungen gehören nie hinein;
`behandlung_summe()` zieht sie von „offen“ ab. TSE: Bei Ist kein Beleg,
bei Soll ein Gegenbeleg zur Entstehung über den Rest (USt-Korrektur nach
§ 17 UStG, nur für Behandlungen mit Entstehung). Danach sind weder
Zahlung noch Storno möglich. **Eine Ausbuchung wird nicht
zurückgenommen.** Zahlt der Kunde doch noch, wird neu abgerechnet.

**Fehler und Sperren.** Jeder Vorgang läuft in einer DB-Transaktion mit
`SELECT … FOR UPDATE` auf Rechnung, Kassenbewegung bzw. Kassenabschluss
(gegen Doppelklick und doppelte Signatur). TSE-Fehler → `ROLLBACK` und
HTTP 502 mit Fiskaly-Fehlertext. Mit `tse_ignorieren` (Checkbox „Trotz
TSE-Fehler buchen“) wird gebucht und der Fehler an `vs_bezahlt.tse_error`
vermerkt. Belege, die signiert, aber nicht gebucht sind (zurückgerollt),
zeigt die DSFinV-K-Seite unter „Signiert, aber nicht gebucht“
(`journal/waisen`, nur mit Umsatz-Recht).

**Kassenabschluss und DSFinV-K.** `kasse/update` mit `tse` bucht und
signiert `DifferenzSollIst` (Ist − Soll; nicht beim ersten Abschluss)
und den `Anfangsbestand` des nächsten Tages (time_id + 1). Soll = Ist des
letzten Abschlusses + Bareingänge (`vs_bezahlt.typ = 'B'`) +
Kassenbewegungen seit dessen time_id. Storno nur für den jeweils letzten
Abschluss. Danach wird **best-effort** und außerhalb der Transaktion der
DSFinV-K-Abschluss eingereicht und der Export für den Tag ausgelöst.
Schlägt das fehl, bleibt `dsfinvk_closing_id` leer → `kasse/dsfinvk_retry`
bzw. Nachreichen (unten).
`ClosingBuilder` sammelt die Belege des Fensters (**vorheriger
Kassenabschluss**, dieser Abschluss] über die Buchungen (`vs_bezahlt` inkl.
`transaction_id_forderung`, `vs_ausbuchung`, `vs_kasseb` inkl. Storno),
nimmt davon nur Belege des eigenen Kassen-Clients (`nachClient()`; Belege
einer früheren TSS gehören nicht hinein). `BelegBuilder` baut daraus je
Beleg die Einzelaufzeichnung (Kopf, Käufer, Benutzer, Zahlart, USt,
Positionen, TSE-Verweis), das `cash_statement` ist die Summe dieser Belege
(`vat_definition_export_id` 1 = 19 %, 2 = 7 %, 5 = nicht steuerbar,
7 = Forderung). Regeln nach DSFinV-K 2.4: Kassenbewegungen sind Zahlart Bar
mit Netto = Brutto (Baranteil = gezählter Bestand); Storno = eigener Beleg
mit `BON_STORNO`, negativer Menge und Referenz aufs Original, nie `P_STORNO`;
Forderungsauflösung referenziert die Entstehung (`InterneTransaktion`);
Zahlartkorrektur hat keine Position. Zahlart vor dem Stichtag aus
`vs_bezahlt`, ab dem Stichtag aus der Signatur.
Bis 20.11.2026 begann das Fenster beim vorherigen *eingereichten*
Abschluss. Dadurch enthielt der erste je eingereichte Abschluss alle
Belege seit Beginn, und ein fehlgeschlagener Tag wäre im Folgetag
mitgezählt worden.
Jeder Abschluss enthält genau seinen Anfangsbestand (Fenster bis `time_id`
des Abschlusses, der neue Anfangsbestand zählt zum Folgeabschluss).
Korrekturen werden nie editiert: `export/bulk_recorrect` löscht die
Abschlüsse eines Zeitraums bei Fiskaly (neuester zuerst) und reicht sie mit
dem Original-Geschäftsdatum neu ein.

**Regeln für Änderungen**

- Neue Belegart = neue Fabrik in `Receipt` + Aufruf über `TseBuchung`;
  Beträge immer als `Money` (Cent), nie Float-Arithmetik im Beleg.
- Fachliche Ablehnungen im Service als `KasseFehler` werfen, Texte stabil
  halten (das Frontend und die Tests prüfen sie).
- Verhaltensänderungen an Belegen nur hinter `tse_stichtag`
  (`TseRegeln`); Altbelege und alte Abschlüsse nie umschreiben.
- Neue Spalten erst nach der Migration benutzen
  (`TseBuchung::spalteVorhanden()`/`ClosingBuilder::spalteVorhanden()`).
- Tests: `tests/php/tse_klassen_test.php` (Klassen und Services mit
  Fake-Fiskaly und Fake-DB, ohne Netz; läuft über `test_tse_klassen.py`),
  `test_tse_phase3.py` (Sandbox, prüft die eingestellte Versteuerung),
  `test_rechnung_bezahlung.py`, `test_rechnung_storno.py`,
  `test_kasse_abrechnung.py`, `test_kassenbewegung.py`, `test_dsfinvk_*.py`.

**Rollout:** Code einspielen, `composer install` im PHP-Container,
Web-Container neu erzeugen, die fünf Migrationen vom 20.11.2026 über das
Migrationstool (`2026-11-20_vs_transaction_bezug.sql`,
`2026-11-20_tse_versteuerung_stichtag.sql`,
`2026-11-20_vs_bezahlt_forderung.sql`, `2026-11-20_vs_ausbuchung.sql`,
`2026-11-20_tse_versteuerung_schalter.sql`), dann die Versteuerung wählen,
zuletzt `tse_stichtag` setzen, danach bei Bedarf nachreichen
([tse-nachreichen.md](tse-nachreichen.md)).

**Nachreichen und Altlasten (Wartungsskripte, nur per Kommandozeile)**

Für die Praxis verständlich erklärt in
[tse-nachreichen.md](tse-nachreichen.md). Beide Skripte zeigen ohne
`--ausfuehren` nur eine Vorschau und ändern nichts; `--db=neu|demo` ist
Pflicht.

- `fisk_cli_v2/dsfinvk_nachreichen.php --db=neu --ab=JJJJ-MM-TT
  [--details] [--ausfuehren]` (`Nachreichung`): löscht alle ab dem Datum
  schon eingereichten Abschlüsse bei Fiskaly (neuester zuerst) und reicht
  alle Abschlüsse ab dem Datum neu ein (ältester zuerst, Original-
  Geschäftsdatum). Der Zeitraum reicht immer bis heute; ein abgebrochener
  Lauf kann einfach wiederholt werden. Tage ohne eigene signierte Belege
  werden übersprungen. Vor dem ersten Löschen prüft es alle betroffenen
  Abschlüsse bei Fiskaly: Stammt einer von der Klassik-Oberfläche
  (`metadata {"a":"b"}`, `DsfinvkClient::istAltAbschluss()`), bricht es
  ohne Änderung ab - diese Abschlüsse (bis August 2026) enthalten die
  Einzelaufzeichnungen und werden nie ersetzt.
  Eingereichte Meldungen stornierter oder
  unvollständiger Kassenabschlüsse werden nur gelöscht
  (`Nachreichung::zurueckzuziehen()`), ihre Belege stecken im nächsten
  Abschluss. Danach die Exporte auf der DSFinV-K-Seite neu
  erzeugen. In der Sandbox geprüft (`tests/test_dsfinvk_nachreichen.py`).
- `fisk_cli_v2/dsfinvk_jahresexport.php --db=neu [--jahre=JJJJ-JJJJ]
  [--ausfuehren] [--herunterladen]`: löst je Kalenderjahr einen
  DSFinV-K-Export aus (Standard: alle Jahre mit eingereichten Abschlüssen),
  trägt ihn in `vs_dsfinvk_export` ein, wartet auf Fiskaly und legt die
  Dateien optional unter `vs/vsdata/dsfinvk-export/` ab.
- `fisk_cli_v2/tse_offene_abbrechen.php --db=neu [--pruefen] [--ausfuehren]`
  (`OffeneTransaktionen`): gleicht Transaktionen, die im Journal nur als
  gestartet stehen und älter als 24 Stunden sind, mit Fiskaly ab. Vorher
  wird der Stand per GET abgefragt (`TseClient::abfragen()`): bei Fiskaly
  `FINISHED`/`CANCELLED` → Antwort unverändert ins Journal nachziehen
  (gv_typ wie beim Start); `ACTIVE` → abbrechen (`CANCELLED`, Beleg
  `ABORT`, Journal `Abbruch`, Revision laut Fiskaly + 1). Offene werden
  bewusst **nicht** nachträglich abgeschlossen: das ergäbe Belege mit
  heutigem Zeitpunkt für alte Vorgänge. Danach verknüpft
  `kassenbuchVerknuepfen()` Kassenbuchungen ohne `transaction_id` mit ihrem
  Beleg (tse_rnr = kasseb_id, gleicher gv_typ und Betrag, nur eindeutige
  Paare) - die DSFinV-K-Abschlüsse finden Belege nur über diesen Verweis.
  `--pruefen` zeigt den Fiskaly-Stand, ohne etwas zu ändern. Bei einer
  gelöschten TSS ist kein Abbruch mehr möglich (HTTP 423), das Skript sagt
  das. Immer **vor** `dsfinvk_nachreichen.php` laufen lassen.

**Entscheidungen (20.11.2026)**

- Die Forderungsentstehung wird erst bei der ersten Teilzahlung signiert,
  nicht beim Rechnungsabschluss; eine Rechnung ganz ohne Zahlung hat keinen
  Kassenbeleg.
- Die Klassik-Oberfläche hat Kassenbewegungen (Geldtransit, Auszahlung,
  Privatentnahme/-einlage) bei Fiskaly signiert, im Journal aber nur den
  Start gespeichert und bei vielen Buchungen den Verweis in `vs_kasseb`
  weggelassen (anfangs als „nie signiert“ eingeschätzt; eine Abfrage bei
  Fiskaly zeigte, dass sie abgeschlossen sind, `FINISHED`). Die signierten
  Belege werden von Fiskaly nachgezogen und verknüpft; nur bei Fiskaly
  wirklich offene Vorgänge werden abgebrochen. Vermerk in der
  Verfahrensdokumentation.
- Forderungsentstehungen nach dem alten Modell (negative Zahlung) kommen
  nicht in die Abschlüsse, weil sie Barbestand und Umsatz verfälschen
  würden. Im TSE-Export bleiben sie enthalten.
- Nie eingereichte Abschlüsse werden nachgereicht, der falsch gebildete
  erste eingereichte Abschluss wird dabei ersetzt.

**Frühere Kassen-Clients**

- Abschlüsse aus der Zeit einer früheren TSS (anderer Kassen-Client)
  werden beim Nachreichen übersprungen. Sie bräuchten bei Fiskaly einen
  eigenen DSFinV-K-Kasseneintrag für den alten Client. Ob der alte Client
  dort noch existiert, lässt sich mit dem nur lesenden Werkzeug
  [client_pruefen.php](tse-nachreichen.md#prüfung-eines-früheren-kassen-clients)
  im zugehörigen Konto prüfen. Vor einer Korrektur werden Abschluss-ID
  und Kassen-Client geprüft.
