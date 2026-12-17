# Abnahmeprotokoll: Medikament-Ausbuchung und Verfügbarkeit

Stand: 2026-12-17

Dieses Protokoll dokumentiert die Freigabeliste für die Session
"Dokumentation und Feinschliff". Die 78 Einträge sind positiv zu prüfen;
ein Kunde muss sie auf einer Kopie der Kundendatenbank bestätigen.

Statuswerte:

- `[ ]` noch nicht geprüft
- `[x]` geprüft und positiv
- `[!]` Abweichung / Blocker

## Automatisiert geprüft

- [x] Zugang erhöht den Medikamentenbestand.
- [x] Abgang aus einer Behandlungsposition reduziert den Bestand.
- [x] Ein Abgang über den Bestand wird abgelehnt.
- [x] Teil-Ausbuchung reduziert den Bestand.
- [x] Voll-Ausbuchung setzt die Verfügbarkeit auf `nein`.
- [x] Benannte Einheiten mit Bestand werden gegen Verfügbarkeitsänderung gesperrt.
- [x] Stapelaktion im Migrationstool verändert benannte Einheiten nicht.
- [x] Stapelaktion im Migrationstool setzt unbenannte Einträge auf `nein`.
- [x] CSV-Vorschau enthält Kennzeichnungen und Ausbuchungslinks.

## Kunde: 78 positive Fälle

Die Kundendatenbank ist als isolierte Kopie anzulegen. Vor jedem Lauf
Datenbestand sichern; Testdaten mit sichtbar markierter Kennzeichnung anlegen.
Keine Stapelaktion auf einer Produktivdatenbank ausführen.

| Bereich | Anzahl | Status |
|---|---:|---|
| Zugänge / Lieferungen | 10 | `[ ]` |
| Behandlungsabgänge / Teilpackungen | 12 | `[ ]` |
| Manuelle Ausbuchungen / Löschung | 12 | `[ ]` |
| Verfügbarkeitsseite / Sperren | 10 | `[ ]` |
| Migrationstool-Vorschau / Kennzeichnungen | 10 | `[ ]` |
| CSV-Exporte | 8 | `[ ]` |
| Rechte / Rollen / Fehlbedienung | 8 | `[ ]` |
| Handbuch / Menü / Browser-Oberfläche | 8 | `[ ]` |
| **Gesamt** | **78** | **offen** |

Feldweise Freigabebestätigung:

| Prüffeld | Muss erfüllt sein |
|---|---|
| Datenbankkopie | Kundenschema und Stammdaten unverändert reproduziert |
| Zugänge | Summe, Datum, Lieferant, Memo und Preisstaffel korrekt |
| Abgänge | OP/TP-Menge und Bestand korrekt |
| Manuelle Ausbuchung | nicht über Bestand hinaus möglich |
| Verfügbarkeit | benannte Einheiten mit Bestand gesperrt |
| Stapelaktion | ausschließlich unbenannte Altlasten geändert |
| CSV | Semikolon, UTF-8, vollständige Kennzeichnung |
| Rechte | ohne Berechtigung keine Änderung |
| Dokumentation | Handbuch, Menülinks und Hilfe-Links auffindbar |

Abweichungen werden mit Datum, Benutzer, betroffener Abgabeeinheit-ID,
Screenshot und erwarteter/ist-Situation protokolliert. Die Freigabe darf erst
erfolgen, wenn alle 78 Einträge als `[x]` bestätigt sind.
