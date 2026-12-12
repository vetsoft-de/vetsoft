-- Fellfarbe (Patient): Spalte war mit varchar(20) zu kurz fuer realistische
-- Beschreibungen ("schwarz-grau-getigert" = 21 Zeichen) - Kundenmeldung
-- 2026-08-14. Auf varchar(60) erweitert.
--
-- Betrifft: vs_patient.farbe.

BEGIN;

ALTER TABLE vs_patient
	ALTER COLUMN farbe TYPE character varying(60);

COMMIT;
