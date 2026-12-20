# HI-Tier-Antibiotika-Meldung: Datenbank

Was die Antibiotika-Meldung (`kartei/tamg-meldungen.php`) in der Datenbank
anlegt und liest. Angelegt wird alles von der Migration
`vs/tools/sql/2026-10-01_hit_tam.sql`. Überblick über Code und Ablauf siehe
[antibiotika-meldung.md](antibiotika-meldung.md).

## Übersicht

```
vs_behposition ──faktor──▶ vs_medikament ──▶ vs_tam_zuordnung ··znr,pid··▶ vs_tam_arznei
      │                                                                    (amtliche Liste)
      └── behposition_id ◀── vs_tam_meldung (Status je Position und System)

vs_patient.tierart ··Text··▶ vs_tierart.tam_form (Nutzungsart)
vs_config: hit_bnr, hit_pin, hit_system
```

Durchgezogene Pfeile sind echte Schlüssel, gepunktete sind Abgleiche über
Werte ohne Fremdschlüssel.

## Vorhandene Tabellen, die gelesen werden

| Tabelle / Spalte | Bedeutung für die Meldung |
|---|---|
| `vs_behposition.typ` | `M` = in der Praxis angewendet (HIT: Anwendung), `A` = abgegeben (HIT: Abgabe). Nur diese beiden werden gemeldet. |
| `vs_behposition.faktor` | Enthält bei Typ `M`/`A` die `medikament_id` (historisch so belegt, siehe `insert_medikament()`). Darüber hängt die Position am Medikament. |
| `vs_behposition.ziffer` | `'1'` = Menge zählt Teilpackungen (Tabletten, ml), sonst ganze Packungen. |
| `vs_behposition.menge` | Anzahl Teilpackungen bzw. Packungen. |
| `vs_behandlung.datum` | Anwendungs-/Abgabedatum, bestimmt das Kalenderhalbjahr. |
| `vs_medikament.op_menge_tp` | Teilpackungen je Packung. Eine ganze Packung zählt als `op_menge_tp` Teilpackungen. |
| `vs_medikament.tp_einheit` | Bezeichnung der Teilpackung (`Tab`, `ml`, `Fl` …), nur für Anzeige und Vorschläge. |
| `vs_med_typ.gruppe` | Beginnt die Gruppe mit „Antibio", erscheint das Medikament auch ohne Zuordnung (mit Hinweis). |
| `vs_patient.tierart` | Freitext, wird über `vs_tierart.bezeichnung` zur Nutzungsart aufgelöst. |

## Neue Spalte

**`vs_tierart.tam_form`** (integer, leer erlaubt): HI-Tier-Nutzungsart der
Tierart, Codeset `TAMB_FORM`. Pflegbar unter Stammdaten → Tierarten.

| Code | Tierart | Code | Tierart |
|---|---|---|---|
| 111 | Hund | 124 | Kaninchen (nur Mast) |
| 112 | Katze | 131 | Gänse |
| 121 | Schaf | 132 | Enten |
| 122 | Ziege | 141–145 | Fische (Forelle, Karpfen, Lachs, Wolfsbarsch, Goldbrasse) |
| 123 | Pferd | 11–82 | Rind/Schwein/Huhn/Pute – nicht unterstützt |

Die Migration belegt nur Hund, Katze, Schaf, Ziege und Pferd/Pony vor. Ohne
Nutzungsart ist eine Position nicht meldbar.

## Neue Tabellen

### `vs_tam_arznei` – amtliche Arzneimittel- und Packungsliste

Spiegel der `TAM_ARZNX.CSV` von hi-tier.de, eine Zeile je Packung und
Gültigkeitszeitraum. Reine Nachschlagetabelle, wird per Knopf „Arzneimittelliste
von HI-Tier einlesen" gefüllt und dabei ergänzt/aktualisiert, nie geleert.

| Spalte | Inhalt (CSV-Spalte) |
|---|---|
| `znr` | Zulassungsnummer (`TAMA_ZNR`), z.B. `400602.00.00` |
| `enr` | Eingangsnummer des BVL (`TAMA_ENR`) |
| `pid` | Packungs-ID innerhalb der Zulassung (`TAMA_PID`) |
| `name`, `hersteller` | Arzneimittelname, pharmazeutischer Unternehmer |
| `einheit` | Maßeinheit des Arzneimittels (`TAMA_AME`) |
| `packungsmenge`, `packungseinheit` | Inhalt der Packung (`TAMA_PG`, `TAMA_PGE`) |
| `katalog` | 1 DE Tier, 2 DE Human, 3 EU Tier |
| `upd` | EU-weite Packungskennung |
| `packung` | Beschreibung, z.B. „(ID2) 100 Tablette: Faltschachtel …" |
| `tierarten` | Zugelassene Tierarten als Text („Hund, Katze") |
| `gueltig_von`, `gueltig_bis` | Gültigkeit der Zulassung |

Eindeutig über (`znr`, `enr`, `pid`, `gueltig_von`).

Bei der Übernahme eines Arzneimittels in eine Behandlung vergleicht Vetsoft
die am Behandlungsdatum gültige, gespeicherte Packungszuordnung mit der
Tierart des Patienten. Ist die Zuordnung vorhanden, aber das Tierart-Flag fehlt oder ist
die TAM-Zeile kein Tierarzneimittel-Katalogeintrag, erscheint ein Warnhinweis
und die fallbezogene Dokumentation wird mit TAM-Schlüsseln, gelisteten
Tierarten und einem Prüftext vorausgefüllt. Die behandelnde Person prüft und
ergänzt die fachliche Entscheidung. Die TAM-Liste ist dabei nur ein Hinweis;
Vetsoft trifft keine Zulassungs- oder Umwidmungsentscheidung. Ohne gespeicherte
TAM-Zuordnung ist keine Tierartprüfung möglich und diese Funktion löst keine
Umwidmungswarnung aus.

Einheiten-Codes (`einheit`, `packungseinheit`): 10 mg, 11 g, 12 kg, 20 ml,
21 l, 31 Stück, 32 Impfdosis.

### `vs_tam_zuordnung` – eigene Abgabeeinheit ↔ amtliche Packung

Eine Zeile je `vs_medikament`. Nur zugeordnete Medikamente können gemeldet
werden.

| Spalte | Inhalt |
|---|---|
| `medikament_id` | Primärschlüssel, verweist auf `vs_medikament` |
| `znr`, `enr`, `pid` | Die amtliche Packung. Bewusst als Werte gespeichert, nicht als Verweis auf `vs_tam_arznei` – ein erneutes Einlesen der Liste kann so keine Zuordnung verlieren. |
| `einheit` | Meldeeinheit (Code wie oben) |
| `menge_je_tp` | Wie viel der Meldeeinheit steckt in **einer Teilpackung** |
| `geaendert_am`, `user_id` | Wer zuletzt geändert hat |

Die gemeldete Menge einer Position ist:

```
Teilpackungs-Position:  menge × menge_je_tp
Packungs-Position:      menge × op_menge_tp × menge_je_tp
```

Beispiel: „Synulox 250 mg 100 Tab" mit `op_menge_tp = 100`, `menge_je_tp = 1`,
Einheit Stück → 10 abgegebene Tabletten = 10 Stück, eine ganze Packung = 100
Stück. Hat ein Alteintrag keine Teilpackung (`op_menge_tp = 1`), steht in
`menge_je_tp` der ganze Packungsinhalt (z.B. 100).

### `vs_tam_meldung` – Status je Position

Eine Zeile je Behandlungsposition **und HI-Tier-System**. Positionen ohne
Zeile gelten als „offen".

| Spalte | Inhalt |
|---|---|
| `behposition_id` | Die Position. Kein Fremdschlüssel – das Löschen einer Position soll nicht blockiert werden, die Meldung bleibt als Tatsache stehen. |
| `hit_system` | `test` oder `prod`. Ein Probelauf gegen das Testsystem markiert nichts als „in Produktion gemeldet". |
| `status` | `gemeldet`, `fehler`, `ignoriert`, `storniert` |
| `periode` | Kalenderhalbjahr im HIT-Format: zweistelliges Jahr + 1/2 (2026/II = `262`) |
| `awdat`, `znr`, `form`, `lfnr` | Zusammen mit Betriebsnummer und Periode der Schlüssel des Satzes bei HI-Tier |
| `guid` | Von HI-Tier vergebene Kennung des Satzes |
| `payload` | Der gesendete Meldesatz als JSON – Grundlage für das Storno |
| `antwort` | Fehler- oder Nachfragetext von HI-Tier |
| `gemeldet_am`, `user_id` | Wann und wer |

Eindeutig über (`behposition_id`, `hit_system`).

`lfnr` ist die laufende Nummer bei HI-Tier: Werden am selben Tag für dieselbe
Nutzungsart mehrere Positionen desselben Arzneimittels gemeldet, zählt sie
hoch. Vergeben wird sie aus den bereits gemeldeten/stornierten Zeilen dieser
Tabelle.

## Einstellungen (`vs_config`)

| Name | Bedeutung |
|---|---|
| `hit_bnr` | Betriebsnummer der Praxis bei HI-Tier |
| `hit_pin` | PIN dazu. Steht im Klartext in der Tabelle, wie alle Einstellungen. |
| `hit_system` | `0` Testsystem (Vorgabe), `1` Produktion |
| `hit_base_url` | Nicht von der Migration angelegt. Wer die Zeile anlegt, lenkt alle Aufrufe auf eine andere Adresse um (nur für Probeläufe gegen einen Nachbau). |

**Allgemeiner TAM-Testzugang laut HI-Tier-Dokumentation (Stand: 19.12.2026):**
BNR `09 000 000 0085`, PIN `Aaaa$900085` (Test-Tierarzt). In Vetsoft nur mit
`hit_system = 0` / Testsystem verwenden. Ausschließlich synthetische Testdaten
verwenden; keine echten Halter-, Tier- oder Praxisdaten an das Testsystem
senden. Testzugänge und Testdaten können von HI-Tier geändert oder gelöscht
werden. Quelle: [HI-Tier Anleitung TAM-Massenmeldungen im Testsystem](https://www1.hi-tier.de/Entwicklung/Konzept/Sonstiges/TAM002csv.htm).

## Einrichtung je Datenbank

`vetsoft` und `vetsoft_neu` sind getrennte Datenbanken – jeder Schritt ist je
Datenbank nötig:

1. Migration `2026-10-01_hit_tam.sql` im Migrationstool anwenden. **Vorher
   bricht die Tierarten-Stammdatenmaske**, weil sie die neue Spalte abfragt.
2. `hit_bnr` und `hit_pin` eintragen.
3. Arzneimittelliste einlesen (füllt `vs_tam_arznei`, rund 11.000 Zeilen).
4. Zuordnungen anlegen – über „Vorschläge" oder einzeln.
5. Nutzungsarten der Tierarten prüfen.

## Nützliche Abfragen

Was ist in Produktion je Halbjahr gemeldet?

```sql
SELECT periode, status, count(*)
FROM vs_tam_meldung WHERE hit_system = 'prod'
GROUP BY 1, 2 ORDER BY 1, 2;
```

Welche Antibiotika haben noch keine Zuordnung?

```sql
SELECT vm.medikament_id, vm.bezeichnung
FROM vs_medikament vm JOIN vs_med_typ t ON t.med_typ_id = vm.med_typ_id
WHERE t.gruppe ILIKE 'Antibio%'
  AND NOT EXISTS (SELECT 1 FROM vs_tam_zuordnung z WHERE z.medikament_id = vm.medikament_id)
ORDER BY 2;
```

Bei welchen Abgabeeinheiten passt die Teilpackung nicht zur Bezeichnung
(Teilpackung „1 Tab", aber nur 1 je Packung hinterlegt)?

```sql
SELECT medikament_id, bezeichnung, t_bezeichnung, op_menge_tp, tp_einheit
FROM vs_medikament
WHERE op_menge_tp <= 1 AND tp_einheit ~* '^(tab|ml)' AND bezeichnung ~ '[0-9]+ (Tab|ml)';
```

## Stand auf dem Entwicklungsrechner (01.10.2026)

Momentaufnahme der beiden Datenbanken im Container `postgres-praxis` – gilt
nur für diese Maschine und veraltet, sobald jemand weiterarbeitet. Vor dem
Verlassen auf diese Tabelle mit den Abfragen oben nachprüfen.

| | `vetsoft` (Demo) | `vetsoft_neu` |
|---|---|---|
| Migration `2026-10-01_hit_tam.sql` | angewendet (über das Migrationstool) | angewendet (per `psql`, im Migrationslog eingetragen) |
| Amtliche Arzneimittelliste | 10.947 Packungen | 10.947 Packungen |
| Antibiotika-Abgabeeinheiten | 37 | 73 |
| Zuordnungen | keine | 32 (die eindeutigen Vorschläge, per Skript übernommen), 41 Antibiotika noch offen |
| Meldungen | keine | keine |
| Betriebsnummer und PIN | leer | leer |
| `hit_system` | Testsystem | Testsystem |
| Tierarten mit Nutzungsart | Hund 111, Katze 112 (2 von 12) | Hund 111, Katze 112 (2 von 12) |

Was daraus folgt:

- In beiden Datenbanken kann noch nichts gemeldet werden: Es fehlt der
  Zugang, in der Demo-DB auch jede Zuordnung.
- In `vetsoft_neu` traf die Vorschlagsfunktion von den 73 Antibiotika 32
  eindeutig – diese sind übernommen, aber noch von niemandem fachlich
  gegengelesen. Von den übrigen 41 stehen 37 zur Auswahl, 4 haben keinen
  Treffer.
- In `vetsoft_neu` wurden zwei ältere Migrationen
  (`2026-07-08_add_vs_besitzer_e_rechnung.sql`,
  `2026-09-08_scilvip_mount_fstype_smb2.sql`) von Hand eingespielt; ihre
  Logeinträge sind am 01.10.2026 nachgetragen worden, ohne die Migrationen
  erneut auszuführen.
- Der Sendeweg ist am 01.10.2026 gegen das HI-Tier-Testsystem geprüft worden
  (Melden, Ablehnung, Storno); der Testsatz ist wieder storniert. Gegen die
  Produktion wurde noch nie gesendet.
