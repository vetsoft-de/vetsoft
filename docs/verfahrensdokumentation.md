# Verfahrensdokumentation Kassensystem erzeugen

Für Steuerberatung und Finanzamt braucht jede Praxis mit TSE eine
Verfahrensdokumentation der Kasse (§ 146a AO, KassenSichV, GoBD). Das Skript
`vs/fisk_cli_v2/verfahrensdoku.php` erzeugt sie auf dem Praxisserver aus drei
Quellen:

- **Vorlage** `vs/fisk_cli_v2/verfahrensdoku-vorlage.md` (im Repository, für alle
  Praxen gleich): Beschreibung von Kasse, TSE, Belegarten, Kassenabschluss,
  DSFinV-K, Ausfall, Berechtigungen, Unveränderbarkeit, Datensicherung.
- **Stand aus Datenbank und Fiskaly**: Einstellungen (Versteuerung,
  TSE-Stichtag, Nummernkreis), TSS- und Client-Kennungen, Seriennummern,
  BSI-Zertifizierungs-ID, Zertifikatslaufzeit, bisher verwendete TSS,
  Belegarten, Kassenabschlüsse, Exporte und Zahlungen mit/ohne Signatur je
  Jahr, Benutzerzahl, Migrationen.
- **Angaben der Praxis** in `vs/vsdata/steuerberater/verfahrensdoku-angaben.ini`:
  Steuernummer, Zuständigkeiten, Kassenmeldung ans Finanzamt, Chronik,
  Kartenterminal, Datensicherung usw.

Das Skript liest nur, ändert weder die Datenbank noch etwas bei Fiskaly und
gibt keine Kunden- oder Patientendaten aus, nur Einstellungen, Kennungen und
Summen. Angaben-Datei und Ergebnis bleiben auf dem Praxisserver
(`vs/vsdata/` ist per Web gesperrt und nicht im Repository).

## Ablauf

Im Repo-Ordner aufrufen, also dort, wo `docker-compose.yml` liegt:

```bash
docker compose exec php-fpm-praxis php /var/www/html/vs/fisk_cli_v2/verfahrensdoku.php --db=neu --stand=$(git rev-parse --short HEAD)
```

1. Beim ersten Lauf legt das Skript eine leere Angaben-Datei an und erzeugt
   die Dokumentation mit gelb markierten Lücken „[bitte ergänzen]“. Die
   Konsole listet die fehlenden Angaben auf.
2. Angaben-Datei ausfüllen (`sudo nano vs/vsdata/steuerberater/verfahrensdoku-angaben.ini`,
   die Datei gehört dem Container-Benutzer). Texte in doppelte
   Anführungszeichen, mehrzeilig erlaubt, `"` im Text als `\"`. Chronik je
   Ereignis eine Zeile `chronik[] = "JJJJ-MM-TT: Text"`.
3. Skript erneut aufrufen. Nach jeder Änderung an Kasse oder TSE (neue TSS,
   Stichtag, Serverumzug, Aufarbeitung der Altlasten) wieder laufen lassen
   und einen Chronik-Eintrag ergänzen.
4. Ergebnis: `vs/vsdata/steuerberater/verfahrensdoku_<datenbank>_<datum>.md`
   und `.html`. Das HTML im Browser öffnen und als PDF drucken; mit der
   [Excel-Übersicht](steuerberater-uebersicht.md) an die Steuerberatung geben.

| Option | Bedeutung |
|---|---|
| `--db=neu` / `--db=demo` | Praxis- bzw. Lerndatenbank (Pflicht) |
| `--stand=TEXT` | Vetsoft-Codestand fürs Deckblatt; im Container ist kein Git, deshalb vom Host übergeben |
| `--angaben=DATEI` | andere Angaben-Datei (muss existieren) |
| `--ausgabe=VERZ` | Zielverzeichnis, Standard `vs/vsdata/steuerberater/` |
| `--ohne-fiskaly` | Fiskaly nicht abfragen; Seriennummern dann nur aus dem TSE-Journal |

## Regeln

- **Altlasten-Abschnitt** (4.1, Erläuterung der früheren Oberfläche, siehe
  [tse-nachreichen.md](tse-nachreichen.md)): erscheint automatisch, wenn es
  Zahlungen ohne Signatur, nur begonnene Transaktionen, nicht eingereichte
  Abschlüsse oder mehr als eine TSS im Journal gibt. `altlasten = ja|nein` in
  der Angaben-Datei erzwingt es. Der Stand der Aufarbeitung in dieser Praxis
  gehört in `altlasten_stand`.
- „Zahlungen ohne Signatur“ zählt wie die
  [Excel-Übersicht](steuerberater-uebersicht.md): Grundlage `vs_bezahlt`,
  signiert = abgeschlossener Beleg im Journal, Überweisungen nicht pflichtig.
  Die Tabelle in Abschnitt 4 beginnt mit 2021 (`ZAHLUNGEN_AB` im Skript);
  frühere Zahlungen zählen auch nicht für den Altlasten-Abschnitt.
- Eine Angabe der Praxis mit gleichem Namen wie ein erzeugter Platzhalter
  (z. B. `praxis_absender`) ersetzt den erzeugten Wert.
- Die Vorlage nur allgemein formulieren; keine Praxisdaten ins Repository.
  Neue Platzhalter `{{name}}` entweder im Skript füllen oder in
  `ANGABEN_VORLAGE` (Skript) aufnehmen. Bedingte Abschnitte:
  `<!-- wenn:name -->` … `<!-- ende:name -->`.
- Der Markdown-Umsetzer im Skript kennt nur, was die Vorlage nutzt:
  Überschriften, Absätze, Listen, Tabellen, `**fett**`, `*kursiv*`, `` `code` ``,
  `---`.
- Test: `tests/test_verfahrensdoku.py` (im PHP-Container, ohne Fiskaly).

## Klärung mit der Steuerberatung

- Ob ein Serverumzug bei unveränderter TSS und unverändertem Kassen-Client
  dem Finanzamt gemeldet werden muss (§ 146a Abs. 4 AO). Aus Sicht der Kasse
  ist es keine neue Kasse; die Entscheidung trifft die Steuerberatung.
- Wer die Kassenmeldung über „Mein ELSTER“ abgegeben hat und wann; dafür
  braucht es Seriennummer und BSI-Zertifizierungs-ID der TSE (stehen in
  Abschnitt 2.1).
