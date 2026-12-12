# Sicherheitslücken melden

Vetsoft Office verarbeitet Patienten- und Besitzerdaten. Wenn du eine
Sicherheitslücke findest, melde sie bitte **nicht öffentlich** (kein
öffentliches Ticket, kein Forenbeitrag), sondern vertraulich auf einem
dieser Wege:

- bei GitHub über **„Report a vulnerability“** im Reiter „Security“ des
  Projekts: <https://github.com/vetsoft-de/vetsoft/security/advisories/new>
- per E-Mail an die Kontaktadresse im Impressum von <http://www.vetsoft.de/>

Hilfreich sind:

- betroffene Datei(en) und Zeilen bzw. betroffener Aufruf (URL, Parameter)
- Stand des Codes (Commit-Hash oder Datum des Klons)
- Beschreibung der Auswirkung und – falls vorhanden – ein Nachweis.
  Bitte nur gegen eine eigene Testinstallation testen, nie gegen fremde
  Praxissysteme.

## Was du erwarten kannst

- Eingangsbestätigung in der Regel innerhalb einer Woche
- Behebung auf `main` so schnell wie möglich, bei kritischen Lücken
  vorrangig
- Nennung im Änderungsprotokoll mit Namen oder Handle, sofern gewünscht

Vetsoft Office ist ein ehrenamtlich betriebenes GPL-Projekt. Ein
Bug-Bounty- oder Prämienprogramm gibt es nicht.

## Unterstützte Versionen

Sicherheitskorrekturen gibt es nur für den aktuellen Stand von `main`.
Betreiber sollten Installationen regelmäßig aktualisieren (`git pull`;
nach Änderungen an `default.conf` bzw. den `setup-*`-Skripten auch den
Webserver neu starten).

---

## Reporting a vulnerability (English)

Please report security issues **privately**, not via public issues:
either through GitHub's private vulnerability reporting
(<https://github.com/vetsoft-de/vetsoft/security/advisories/new>) or by
e-mail to the contact address listed in the legal notice (Impressum) at
<http://www.vetsoft.de/>. Include affected
files/endpoints, the commit you analyzed and the impact. Only test
against your own installation. We fix issues on `main` and credit
reporters on request; there is no bug bounty program.
