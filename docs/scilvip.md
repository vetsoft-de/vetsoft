# Erweiterungsmodul: Laborgeräte scil vIP

Beispiel für eine Geräteanbindung, nur für Praxen mit scil-vIP-Laborgeräten.
Übersicht aller Module: [ARCHITEKTUR.md](../ARCHITEKTUR.md#erweiterungsmodule).

Anbindung an scil-vIP-Laborgeräte: Aufträge werden aus der Karteikarte heraus
per SOAP (`kartei/scilvip_soap_client.php`) übermittelt, Ergebnisse per
Cron-Job automatisiert eingelesen (`tools/scilvip-cron-import.php`). Der
Datenaustausch läuft über eine CIFS-Freigabe des scilvip-Windows-Systems,
serverseitiges Mount-Setup siehe
[scilvip-cifs-mount.md](scilvip-cifs-mount.md) - nur relevant für
Server, die diese Anbindung nutzen.

| Datei | Aufgabe |
|---|---|
| `kartei/scilvip_soap_client.php`, `kartei/scilvip.php`, `kartei/scilvip_search_patient.php` | Auftrag senden, Ergebnis-Dateien verarbeiten, Patient zuordnen |
| `kartei/karteikarte-api/scilvip.php`, `kartei/karteikarte-teile/tab-labor.php`, `kartei/karteikarte-labor.js` | Einbindung in die Karteikarte (Reiter Labor) |
| `tools/scilvip-import.php` + `-api.php` | Extras → scil vIP – Ergebnisse einlesen (von Hand) |
| `tools/scilvip-cron-import.php` | automatischer Import per Cron |
| `integrationen/scilvip/remount.sh` | Freigabe neu einhängen |

**Ein- und Ausblenden:** Schalter `modul_scilvip` (Einstellungen → System → Module). Bei „automatisch“ erscheinen
der Knopf im Reiter Labor, der Menüpunkt unter Extras und die Startkachel, sobald `scilviphost` eingetragen ist.
