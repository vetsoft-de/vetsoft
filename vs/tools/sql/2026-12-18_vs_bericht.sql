-- Generierte Berichte haben bereits einen individuell geprüften Adressblock im Text.
-- NULL bewahrt den bisherigen Briefdruck für bestehende Dokumente.
ALTER TABLE vs_behdoc ADD COLUMN IF NOT EXISTS bericht_datum date;
