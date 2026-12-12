# Erweiterungsmodul: Antibiotika-Meldung (HI-Tier, TAMG)

Nur für Praxen, die meldepflichtige Tierarten behandeln. Übersicht aller
Module: [ARCHITEKTUR.md](../ARCHITEKTUR.md#erweiterungsmodule).

**Ein- und Ausblenden:** Schalter `modul_hit_tam` (Einstellungen → System → Module). Bei „automatisch“ erscheint
der Menüpunkt, wenn `hit_bnr` eingetragen ist oder schon gemeldet wurde.

Meldet angewendete und abgegebene Antibiotika als `TAM_XABAW` per REST an die
HI-Tier-Datenbank. Datenbank-Details (Tabellen, Mengenformel, Abfragen) in
[hit-tam-datenbank.md](hit-tam-datenbank.md).

| Datei | Aufgabe |
|---|---|
| `kartei/tamg-meldungen.php` | Seite (Extras → Antibiotika-Meldung): Reiter „Meldungen" und „Arzneimittel-Zuordnung" |
| `kartei/tamg-meldungen-api.php` | API-Module `meldung` (list, vorschau, senden, ignorieren, storno), `zuordnung` (list, vorschlaege, set, delete), `katalog` (search, import) |
| `vs_lib/hit_tam_lib.php` | Fachlogik ohne DB-Zugriff: Meldesatz, Halbjahr, Meldepflicht, HTTP-Aufruf, Auswertung der Antwort, CSV-Parser, Vorschlags-Heuristik |
| `tools/sql/2026-10-01_hit_tam.sql` | Tabellen `vs_tam_arznei`, `vs_tam_zuordnung`, `vs_tam_meldung`, Spalte `vs_tierart.tam_form`, Einstellungen `hit_bnr`/`hit_pin`/`hit_system` |
| `tests/test_tamg_meldungen_26.py` | Tests bis zum fertigen Meldesatz – **senden nie an HI-Tier** |

**Was gemeldet wird:** Positionen vom Typ `M` (Anwendung) und `A` (Abgabe),
deren Medikament einer amtlichen Packung zugeordnet ist. Die Position hängt
über `vs_behposition.faktor` (= `medikament_id`) am Medikament, nicht über den
Namen. Die Nutzungsart kommt aus `vs_tierart.tam_form`. Unterstützt sind die
TAMG-Stufen 2 und 3 (Pferd, Schaf, Ziege, Kaninchen, Geflügel, Fische bzw.
Hund, Katze); Stufe 1 (Rind, Schwein, Huhn, Pute) bräuchte die Betriebsnummer
des Halters und wird nur angezeigt.

**HI-Tier-REST, was man wissen muss:**

- Produktion `https://www.hi-tier.de/HitCom3`, Test `…/HitTest3`, umgeschaltet
  über `hit_system`. Anmeldung per Basic-Auth (Betriebsnummer:PIN).
- `POST api/hit/TAM_XABAW?aktion=I` meldet, `DELETE` storniert. Aktion `I`
  lehnt einen vorhandenen Schlüssel ab, statt ihn zu überschreiben. Einen
  Probelauf ohne Speichern gibt es nicht (Aktion `C` ist „Confirm").
- **Zwei Antwortformate:** Abfragen liefern `statistik.maxschwere` +
  `antworten[]`, Meldungen und Stornos dagegen `MaxSchwere` + `Fehlerliste[]` –
  und auch bei einer Ablehnung HTTP 200. `hit_tam_auswerten()` liest beide;
  eine Antwort, die zu keinem passt, gilt als Fehler, nie als gespeichert.
- Schwere 0/1 = gespeichert, 2 = Nachfrage (nicht gespeichert, wird mit
  `subcodes=S` bestätigt), 3 = Fehler.
- Meldungen an Test und Produktion werden in `vs_tam_meldung.hit_system`
  getrennt geführt.

**Zuordnungs-Vorschläge:** `hit_tam_vorschlag()` vergleicht die eigene
Bezeichnung mit der amtlichen Liste über Markenwort, Wirkstärke,
Darreichungsform und Packungsgröße – eine gemeinsame Kennung gibt es nicht.
Das ist eine Heuristik: Sie kreuzt nur an, was in allen Merkmalen genau eine
Packung trifft, und speichert nichts selbst (übernommen wird über
`zuordnung/set`). Wer daran dreht, sollte die Trefferliste gegen echte
Praxisdaten prüfen, nicht nur gegen die Demo-Daten.

**Probelauf ohne HI-Tier:** Legt man in `vs_config` die Zeile `hit_base_url`
an, gehen alle Aufrufe an diese Adresse (z.B. ein Nachbau im Container).
