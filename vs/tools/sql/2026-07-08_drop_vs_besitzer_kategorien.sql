-- Kategorien (Besitzerkarte) entfernen
--
-- Betrifft: vs_besitzer.gruppe1 .. gruppe5
-- Der Code-Pfad ist bereits bereinigt: kartei/besitzer_functions.php
-- (besitzer_aendern, make_neuer_besitzer), kartei/kartei.php
-- (a_post_ins_besitzer, a_post_edit_besitzer), kartei/besitzer_info.php
-- und kartei/besitzer_event.php lesen/schreiben diese Spalten nicht mehr.
--
-- Noch NICHT bereinigt (vor dem Ausfuehren pruefen, ob noch benoetigt):
--   - vs_office_inc/bs_navbar.php verlinkt weiterhin auf die Stammdaten-Seiten
--     stamm/db_tabelle_gruppe1.php .. gruppe5.php, die die Nachschlagetabellen
--     vs_gruppe1 .. vs_gruppe5 pflegen. Diese Tabellen und die Navbar-Eintraege
--     sind von diesem Skript NICHT betroffen und muessten separat aufgeraeumt
--     werden, falls die Kategorien komplett verschwinden sollen.
--
-- Reihenfolge: erst den angepassten PHP-Code deployen, DANACH dieses Skript
-- ausfuehren. Vorher ein Backup/Dump ziehen, DROP COLUMN ist nicht umkehrbar.

BEGIN;

ALTER TABLE vs_besitzer
	DROP COLUMN IF EXISTS gruppe1,
	DROP COLUMN IF EXISTS gruppe2,
	DROP COLUMN IF EXISTS gruppe3,
	DROP COLUMN IF EXISTS gruppe4,
	DROP COLUMN IF EXISTS gruppe5;

COMMIT;
