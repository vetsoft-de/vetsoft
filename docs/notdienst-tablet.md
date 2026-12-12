# Erweiterungsmodul: Notdienst-Tablet-Aufnahme

Nur für Praxen mit Kiosk-Tablet für Neukund:innen. Übersicht aller Module:
[ARCHITEKTUR.md](../ARCHITEKTUR.md#erweiterungsmodule).

**Ein- und Ausblenden:** Schalter `modul_tablet` (Einstellungen → System → Module). Bei „automatisch“ erscheinen
Menüpunkt und Zähler erst, wenn ein Tablet angelegt ist. Für das erste Tablet den Schalter auf „an“ setzen, dann
unter *Karteikarte → Tablet-Aufnahmen* das Gerät anlegen.

Neukund:innen erfassen Besitzer- und Tierdaten selbst auf einem
Kiosk-Tablet, die Praxis übernimmt sie per Klick (seit 2026-10-04).

- **Tablet-Seite:** `aufnahme/index.html` (eigenständig, ohne Vue/Bootstrap)
  + `aufnahme/aufnahme-api.php` (nur `meta` und `submit`). Kein Login,
  keine PHP-Session: Das Tablet schickt einen Geräte-Token im Header
  `X-Aufnahme-Token`. Format `<demo|neu>.<64 Hex>`: Das Präfix bestimmt die
  DB, weil es ohne Session kein `vs_active_constring()` gibt. In
  `vs_aufnahme_geraet` steht nur der SHA-256-Hash, Sperren über `aktiv`.
  Die API kann ausschließlich in `vs_aufnahme` schreiben und liefert
  keinerlei Bestandsdaten.
- **Zwischentabelle `vs_aufnahme`:** Die Tablet-Eingaben gehen nie direkt
  in `vs_besitzer`/`vs_patient`. Nach Übernahme oder Verwerfen wird die
  Zeile gelöscht.
- **Praxis-Seite:** `kartei/aufnahme-eingang.php` + `-api.php`
  (Eingangskorb, Dublettensuche über Name/Telefon/Mail, Übernahme
  optional mit Wartezimmer-Eintrag; Geräteverwaltung nur für Sysadmins).
  Badge im Navbar-Menü „Karteikarte“ (`aufnahme/count`, Polling alle
  60 s).
- **Gemeinsame Anlage-Logik:** `kartei/kartei-anlage.php`
  (`kartei_besitzer_anlegen()`/`kartei_patient_anlegen()`), genutzt von
  `kartei-api.php` und der Übernahme.
- **Netz:** Eigener nginx-`server` auf `listen 82` (Host-Port 8082, siehe
  `my_nginx.conf`/`docker-compose.yml`), der nur `aufnahme/` ausliefert.
  Bei nativen Installationen muss dieser Block in die dortige
  nginx-Konfiguration übernommen werden (`fastcgi_pass` anpassen).
- Tests: `tests/test_aufnahme.py`.
