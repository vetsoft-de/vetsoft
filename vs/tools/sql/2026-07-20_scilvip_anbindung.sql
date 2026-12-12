-- Anbindung der Labormiddleware "scil vIP" (Element HT5, Element DC,
-- Eurolyser Cube vet, Coag+)
--
-- Betrifft:
--   - vs_tierart.scil_species_id   (Mapping Tierart -> scil-Species-ID)
--   - vs_laborus.scil_order_no     (Matching-Schluessel fuer Ergebnis-Import
--                                    der beiden bidirektionalen Geraete)
--   - vs_laborus.scil_result_id    (scil vIP <lab-result id>, praxisweit
--                                    eindeutig; verhindert doppeltes
--                                    Verteilen bei erneutem Einlesen
--                                    derselben Datei)
--   - vs_laborus.scil_device       (Internal Device Name aus scil vIP)
--   - vs_config: scilresultsdir, scilrequestsdir, scilviphost
--
-- Reihenfolge: erst den passenden PHP-Code deployen, DANACH dieses Skript
-- ausfuehren.
--
-- vs_tierart.scil_species_id wird nur fuer eindeutige Standardfaelle
-- vorbefuellt (Species-ID-Tabelle aus scil vIP Interface Doku, Kap. 3).
-- Alle anderen Tierarten bleiben NULL und muessen von Hand ergaenzt werden
-- (stamm/db_tabelle_tierart.php).

BEGIN;

ALTER TABLE vs_tierart
	ADD COLUMN IF NOT EXISTS scil_species_id integer;

UPDATE vs_tierart SET scil_species_id = 2 WHERE bezeichnung = 'Hund' AND scil_species_id IS NULL;
UPDATE vs_tierart SET scil_species_id = 3 WHERE bezeichnung = 'Katze' AND scil_species_id IS NULL;
UPDATE vs_tierart SET scil_species_id = 8 WHERE bezeichnung = 'Kaninchen' AND scil_species_id IS NULL;
UPDATE vs_tierart SET scil_species_id = 15 WHERE bezeichnung = 'Meerschweinchen' AND scil_species_id IS NULL;
UPDATE vs_tierart SET scil_species_id = 16 WHERE bezeichnung = 'Goldhamster' AND scil_species_id IS NULL;
UPDATE vs_tierart SET scil_species_id = 17 WHERE bezeichnung = 'Gerbil' AND scil_species_id IS NULL;
UPDATE vs_tierart SET scil_species_id = 10 WHERE bezeichnung = 'Maus' AND scil_species_id IS NULL;
UPDATE vs_tierart SET scil_species_id = 11 WHERE bezeichnung = 'Ratte' AND scil_species_id IS NULL;
UPDATE vs_tierart SET scil_species_id = 5 WHERE bezeichnung = 'Chinchilla' AND scil_species_id IS NULL;
UPDATE vs_tierart SET scil_species_id = 65 WHERE bezeichnung = 'Wellensittich' AND scil_species_id IS NULL;
UPDATE vs_tierart SET scil_species_id = 19 WHERE bezeichnung = 'Nymphensittich' AND scil_species_id IS NULL;
UPDATE vs_tierart SET scil_species_id = 22 WHERE bezeichnung = 'Schildkröte' AND scil_species_id IS NULL;

ALTER TABLE vs_laborus
	ADD COLUMN IF NOT EXISTS scil_order_no character varying(40),
	ADD COLUMN IF NOT EXISTS scil_result_id character varying(40),
	ADD COLUMN IF NOT EXISTS scil_device character varying(40);

CREATE INDEX IF NOT EXISTS si_vs_laborus_scil_order_no ON vs_laborus (scil_order_no);
CREATE INDEX IF NOT EXISTS si_vs_laborus_scil_result_id ON vs_laborus (scil_result_id);

INSERT INTO vs_config (var_name, var_value, var_default_value, description, var_type, allowed_values, delimiter, protected, menu_class, var_title)
SELECT 'scilresultsdir', '../vsdata/scilvip/results/', '../vsdata/scilvip/results/',
	'Verzeichnis der scil vIP Ergebnis-XML-Dateien (muss Schreib-/Leserechte für den Webserver besitzen!!!)',
	6, NULL, NULL, false, 'System:Verzeichnisse', 'scil vIP Ergebnisse-Dir:'
WHERE NOT EXISTS (SELECT 1 FROM vs_config WHERE var_name = 'scilresultsdir');

INSERT INTO vs_config (var_name, var_value, var_default_value, description, var_type, allowed_values, delimiter, protected, menu_class, var_title)
SELECT 'scilrequestsdir', '../vsdata/scilvip/requests/', '../vsdata/scilvip/requests/',
	'Verzeichnis für ausgehende scil vIP Auftrags-XML-Dateien (muss Schreibrechte für den Webserver besitzen!!!)',
	6, NULL, NULL, false, 'System:Verzeichnisse', 'scil vIP Aufträge-Dir:'
WHERE NOT EXISTS (SELECT 1 FROM vs_config WHERE var_name = 'scilrequestsdir');

INSERT INTO vs_config (var_name, var_value, var_default_value, description, var_type, allowed_values, delimiter, protected, menu_class, var_title)
SELECT 'scilviphost', '', '',
	'Basis-URL des scil vIP REST-API (z.B. http://scilvip-rechner:port), fuer die Geraete-/Profil-/Parameterabfrage beim Auftragsversand',
	2, NULL, NULL, false, 'System:Sonstiges', 'scil vIP REST-Host:'
WHERE NOT EXISTS (SELECT 1 FROM vs_config WHERE var_name = 'scilviphost');

COMMIT;
