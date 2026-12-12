-- Wartezimmer: die beiden Status-Werte "wartet auf Frau Walter" und
-- "wartet auf Frau Schroeder" waren fest in vs_status eingetragen (zwei
-- Namen, statisch seit Ersteinrichtung) - bei Personalwechsel muesste das
-- jedes Mal manuell nachgepflegt werden. wartezimmer-26-api.php generiert
-- diese Eintraege jetzt dynamisch aus den aktuell aktiven Tieraerzten
-- (is_tierarzt gesetzt, Austrittsdatum noch nicht erreicht) inkl. der
-- neuen vs_user.anrede-Spalte (siehe 2026-08-04_user_anrede.sql, muss
-- vorher gelaufen sein). Die beiden alten, jetzt redundanten Zeilen werden
-- hier entfernt, damit sie nicht doppelt/veraltet neben den dynamischen
-- Eintraegen auftauchen. Die drei personalunabhaengigen Statuswerte
-- ("zur Abrechnung geschickt", "neuer Termin", "im OP") bleiben
-- unveraendert in vs_status.

BEGIN;

DELETE FROM vs_status WHERE bezeichnung IN ('wartet auf Frau Walter', 'wartet auf Frau Schröder');

COMMIT;
