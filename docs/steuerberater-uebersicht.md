# Übersicht für die Steuerberatung: Zahlungseingänge und TSE-Signatur

Für die Verfahrensdokumentation (TSE-Aufarbeitung, siehe
[tse-nachreichen.md](tse-nachreichen.md)) braucht die Steuerberatung je Jahr die
Netto-Erlöse, aufgeteilt in Zahlvorgänge mit und ohne TSE-Signatur. Das Skript
`vs/fisk_cli_v2/steuerberater_uebersicht.php` erzeugt dafür eine Excel-Datei.
Es liest nur und ändert nichts, weder in der Datenbank noch bei Fiskaly.

## Aufruf

Im Repo-Ordner aufrufen, also dort, wo `docker-compose.yml` liegt:

```bash
docker compose exec php-fpm-praxis php /var/www/html/vs/fisk_cli_v2/steuerberater_uebersicht.php --db=neu
```

| Option | Bedeutung |
|---|---|
| `--db=neu` / `--db=demo` | Praxis- bzw. Lerndatenbank (Pflicht) |
| `--pgdb=NAME` | andere Datenbank auf demselben PostgreSQL-Server, z. B. eine Kopie |
| `--einzeln=2026,2025` | Jahre mit Einzelaufstellung (Standard) |
| `--summen=2021-2024` | Jahre nur als Summe (Standard) |
| `--ausgabe=VERZ` | Zielverzeichnis, Standard `vs/vsdata/steuerberater/` (per Web gesperrt) |

Die Datei heißt `tse-uebersicht_<datenbank>_<datum>.xlsx`. Auf dem Host liegt
sie unter `vs/vsdata/steuerberater/`; sonst holt man sie mit `docker cp` ab.
Die Konsole zeigt zusätzlich die Jahressummen.

## Inhalt der Datei

- **Erläuterung:** Praxis, Datenbank, TSE-Stichtag, Versteuerung, alle Begriffe.
- **Jahressummen:** je Jahr Anzahl, Brutto, Netto, USt, Netto je Zahlart
  (Bar, Karte, Überweisung, Sonstige), signiert/ohne Signatur sowie die
  unsignierten Netto-Beträge nach Sammelrechnung, Teilzahlung und „weder noch“.
- **Monate JJJJ:** dieselben Spalten je Monat.
- **Einzeln JJJJ:** jeder Zahlvorgang mit Datum, Uhrzeit, Rechnungs-Nr.,
  Zahlungs-Nr., Zahlart, Brutto/Netto je Steuersatz, TSE-Status,
  TSE-Belegnummer, signierter Zahlart, Kennzeichen und Hinweis. Nach jedem Tag
  und jedem Monat steht eine Summenzeile; Tage und Monate lassen sich über die
  Excel-Gliederung auf- und zuklappen. Unsignierte Zahlvorgänge sind rot.
  Kundennamen sind nicht enthalten.

## Regeln der Auswertung

- Grundlage ist `vs_bezahlt` (Zahlungseingang je Behandlung), Datum = Zahlungsdatum.
  Kassenbewegungen, Kassenabschlüsse, Ausbuchungen und offene Forderungen
  gehören nicht dazu.
- Netto = 19-%-Anteil / 1,19 + 7-%-Anteil / 1,07 (07–12/2020: 16 %/5 %),
  je Zahlvorgang auf den Cent gerundet.
- **Signiert** heißt: Es gibt einen abgeschlossenen Beleg (`FINISHED`) im
  TSE-Journal `vs_transaction`. Eine begonnene, nicht abgeschlossene
  Transaktion zählt als unsigniert (mit Hinweis).
- **Überweisungen** (`U`, `Ü`) sind nicht TSE-pflichtig. Sie zählen zu den
  Erlösen, aber nicht zu „ohne Signatur“.
- **Sammelrechnung:** Dieselbe Zahlung (`vs_rech_bez`) verteilt sich auf
  mehrere Behandlungen. Die Oberfläche vor dem 06.08.2026 hat dann oft nur eine
  Behandlung signiert; der Beleg deckt nur deren Teilbetrag. Solche Zeilen
  tragen „ja, andere Teile signiert“.
- **Teilzahlung:** Die Rechnung wurde in mehreren Zahlungen beglichen, die
  Behandlung mehrfach bezahlt, oder der Beleg ist eine
  Forderungsentstehung/-auflösung.
- Vor dem TSE-Stichtag wurden Kartenzahlungen als Bar (`CASH`) signiert; diese
  Zeilen haben einen Hinweis.

Keine Praxiszahlen in dieses Dokument oder ins Repository schreiben; die
Excel-Dateien bleiben auf dem Kundenserver.
