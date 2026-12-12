-- Manuelle Reihenfolge fuer TA-Kuerzel-Listen (Terminkalender-Spalten,
-- Wartezimmer-Dropdowns). Bisher rein alphabetisch nach kurz/name sortiert
-- (termin-26-api.php, wartezimmer-26-api.php) - es gab keine Moeglichkeit,
-- z.B. die Chefin vor Angestellten anzuzeigen. Gleiche Konvention wie
-- vs_zahlweise.reihenfolge (smallint, aufsteigend, kleinere Werte zuerst).
--
-- Default 9 fuer alle Bestandsbenutzer, damit sich an der bisherigen
-- (alphabetischen) Reihenfolge nichts aendert. Wer zuerst erscheinen soll,
-- bekommt direkt in vs_user.reihenfolge einen kleineren Wert (eine Eingabe
-- in der Benutzerverwaltung gibt es dafuer noch nicht).

BEGIN;

ALTER TABLE vs_user ADD COLUMN IF NOT EXISTS reihenfolge smallint DEFAULT 9 NOT NULL;

COMMIT;
