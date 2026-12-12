# Erweiterungsmodule: Laborgeräte und Fremdlabor

Übersicht aller Module: [ARCHITEKTUR.md](../ARCHITEKTUR.md#erweiterungsmodule).

## Was zur Basis gehört

Laborwerte lassen sich in jeder Installation **von Hand** erfassen, ganz ohne Gerät:

| Datei | Aufgabe |
|---|---|
| `kartei/karteikarte-api/laborus.php`, `lib_labor.php` | Laborwerte je Behandlung (Reiter Labor der Karteikarte) |
| `kartei/karteikarte-teile/tab-labor.php`, `kartei/karteikarte-labor.js` | Oberfläche des Reiters |
| `kartei/labordruck.php`, `kartei/labormail.php`, `kartei/laborwert_verlauf.php` | Befund drucken, mailen, Verlauf eines Werts |
| Stammdaten *Laborwerte* und *Labor-Einheiten* (`stamm/stamm.php?module=laborwert` bzw. `labor_einheit`) | Katalog der Laborwerte und Einheiten |

Die Geräte unten liefern nur Werte in denselben Katalog bzw. dieselbe Tabelle. Ohne sie bleibt
alles Übrige unverändert nutzbar.

## Geräte und Fremdlabor

| Modul | Art der Anbindung | Code | Doku |
|---|---|---|---|
| **Vet-ABC, Reflovet** | keine Schnittstelle: Schnelleingabe-Formular mit den 15 bis 18 Werten des Geräts, von Hand abgetippt | `kartei/karteikarte-api/geraet_labor.php`, Kataloge `VETABC_FELDER`/`REFLOVET_FELDER` in `lib_labor.php` | hier |
| **scil vIP** | Auftrag per SOAP, Ergebnisse über eine CIFS-Freigabe, Import per Cron | `kartei/scilvip*.php`, `kartei/karteikarte-api/scilvip.php`, `tools/scilvip-*.php`, `integrationen/scilvip/` | [scilvip.md](scilvip.md), [scilvip-cifs-mount.md](scilvip-cifs-mount.md) |
| **Fremdlabor (LDT)** | LDT-Dateien des Einsendelabors hochladen und den Patienten zuordnen | `tools/readldt.php` + `-api.php` (nur Sysadmin), `kartei/ldt.php`, Verzeichnis `ldtdir` aus `vs_config` | hier |

**Vet-ABC/Reflovet:** Die Knöpfe im Reiter Labor öffnen je Gerät ein Formular, `geraet_labor/insert`
schreibt die Werte als normale Laborwerte. Ein neues Gerät dieser Art braucht nur einen weiteren
Feldkatalog in `lib_labor.php` und einen Knopf in `tab-labor.php`.

**LDT:** `readldt-api.php` lässt nur reine Dateinamen zu (`basename()`), weil die Dateien direkt im
Dateisystem liegen. `ldt_verzeichnis()` gleicht den alten `vs_config`-Wert `../../vsdata/ldt/` aus, der von
`vs/tools/` aus eine Ebene zu hoch zeigt.

## Ein- und Ausblenden

Seit 28.11.2026 über die Schalter `modul_labor_geraete`, `modul_scilvip` und `modul_ldt` (Stammdaten → Verwaltung →
Einstellungen, Gruppe System → Module, siehe [ARCHITEKTUR.md](../ARCHITEKTUR.md#erweiterungsmodule)). Vet-ABC/Reflovet und LDT haben
kein Erkennungsmerkmal: Die Migration schaltet sie an, wenn die Datenbank schon Laborwerte enthält, sonst bleiben
sie aus, bis man sie einschaltet. scil vIP erscheint automatisch, sobald `scilviphost` eingetragen ist.
