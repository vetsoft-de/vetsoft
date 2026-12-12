-- Telefax (Besitzerkarte) entfernen
--
-- Betrifft: vs_besitzer.telefax
--
-- Bereinigte Code-Stellen:
--   - kartei/besitzer_functions.php (bes_area, besitzer_aendern, make_neuer_besitzer)
--   - kartei/kartei.php (a_post_ins_besitzer, a_post_edit_besitzer)
--   - kartei/besitzer_info.php, kartei/besitzer_event.php
--   - kartei/handle_kk_search.php (telefax-Treffer aus der Telefon-Suche entfernt)
--   - kartei/tassomail.php (telefax stand unbenutzt in der TASSO-Mail-Selektion,
--     ebenfalls entfernt)
--
-- Nicht betroffen (andere Tabelle, kein vs_besitzer):
--   - stamm/lieferant.php verwendet ein eigenes telefax-Feld auf vs_lieferant.
--
-- Reihenfolge: erst den angepassten PHP-Code deployen, DANACH dieses Skript
-- ausfuehren. Vorher ein Backup/Dump ziehen, DROP COLUMN ist nicht umkehrbar.

BEGIN;

ALTER TABLE vs_besitzer
	DROP COLUMN IF EXISTS telefax;

COMMIT;
