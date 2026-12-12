-- Bestellungen: altes lieferant-Textfeld entfernen
--
-- Betrifft: vs_bestellung.lieferant (character varying(30) NOT NULL).
--
-- Die Klassik-Seite tools/bestellung.php, die dieses Textfeld anzeigte,
-- wurde am 2026-08-10 geloescht (Commit 54c018f). bestellung-26-api.php
-- hielt die Spalte seitdem nur noch zwecklos synchron (siehe
-- 2026-07-23_bestellung_lieferant_id.sql). Der Lieferantenname wird jetzt
-- per LEFT JOIN auf vs_lieferant (ueber lieferant_id) ermittelt.
--
-- Reihenfolge: erst die angepasste bestellung-26-api.php deployen (schreibt
-- nicht mehr auf lieferant), DANACH dieses Skript ausfuehren. Vorher ein
-- Backup/Dump ziehen, DROP COLUMN ist nicht umkehrbar.

BEGIN;

ALTER TABLE vs_bestellung
	DROP COLUMN IF EXISTS lieferant;

COMMIT;
