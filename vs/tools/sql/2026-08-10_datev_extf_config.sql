-- Konfigurationswerte fuer den neuen echten DATEV-EXTF-Exportformat
-- (Buchungsstapel, Formatkategorie 21) in zahlung-abgabe-26-api.php,
-- exp_format=5. Das bisherige exp_format=2 ist KEIN echtes DATEV-Format,
-- sondern ein selbstgestricktes vereinfachtes Semikolon-Format ohne
-- Kopf-/Spaltenkopfzeile - das neue exp_format=5 folgt der offiziellen
-- DATEV-Schnittstellenbeschreibung (EXTF, Version 700).
--
-- ACHTUNG: Die eingefuegten Werte sind DUMMY-Platzhalter (erkennbar an
-- "unten korrigieren!!!" in der description). Vor echtem Einsatz muessen
-- sie mit dem Steuerberater/der Kanzlei abgestimmt und im Admin-Bereich
-- (Firma:Fibu) korrigiert werden. Der Export selbst warnt zusaetzlich
-- darauf hin, solange datev_berater_nr auf dem Dummy-Wert steht.

BEGIN;

INSERT INTO vs_config (var_name, var_value, var_default_value, description, var_type, allowed_values, delimiter, protected, menu_class, var_title)
SELECT 'datev_berater_nr', '1001', '1001',
	'DATEV-Beraternummer (von der Steuerkanzlei) - DUMMY-WERT, vor echtem DATEV-Export unbedingt korrigieren!!!',
	0, NULL, NULL, false, 'Firma:Fibu', 'DATEV Berater-Nr.:'
WHERE NOT EXISTS (SELECT 1 FROM vs_config WHERE var_name = 'datev_berater_nr');

INSERT INTO vs_config (var_name, var_value, var_default_value, description, var_type, allowed_values, delimiter, protected, menu_class, var_title)
SELECT 'datev_mandant_nr', '1', '1',
	'DATEV-Mandantennummer (von der Steuerkanzlei) - DUMMY-WERT, vor echtem DATEV-Export unbedingt korrigieren!!!',
	0, NULL, NULL, false, 'Firma:Fibu', 'DATEV Mandant-Nr.:'
WHERE NOT EXISTS (SELECT 1 FROM vs_config WHERE var_name = 'datev_mandant_nr');

INSERT INTO vs_config (var_name, var_value, var_default_value, description, var_type, allowed_values, delimiter, protected, menu_class, var_title)
SELECT 'datev_kontenrahmen', 'SKR03', 'SKR03',
	'DATEV-Kontenrahmen (z.B. SKR03 oder SKR04, von der Steuerkanzlei) - DUMMY-WERT, vor echtem DATEV-Export mit der Kanzlei abstimmen!!!',
	2, NULL, NULL, false, 'Firma:Fibu', 'DATEV Kontenrahmen:'
WHERE NOT EXISTS (SELECT 1 FROM vs_config WHERE var_name = 'datev_kontenrahmen');

INSERT INTO vs_config (var_name, var_value, var_default_value, description, var_type, allowed_values, delimiter, protected, menu_class, var_title)
SELECT 'datev_sachkontenlaenge', '4', '4',
	'Laenge der DATEV-Sachkonten in Stellen (ueblich: 4 bei SKR03/SKR04, ggf. laenger) - DUMMY-WERT, vor echtem DATEV-Export mit der Kanzlei abstimmen!!!',
	0, NULL, NULL, false, 'Firma:Fibu', 'DATEV Sachkontenlaenge:'
WHERE NOT EXISTS (SELECT 1 FROM vs_config WHERE var_name = 'datev_sachkontenlaenge');

INSERT INTO vs_config (var_name, var_value, var_default_value, description, var_type, allowed_values, delimiter, protected, menu_class, var_title)
SELECT 'datev_wj_beginn', '0101', '0101',
	'Beginn des Wirtschaftsjahres als TTMM (z.B. 0101 fuer 1. Januar bei Kalenderjahr) - DUMMY-WERT, vor echtem DATEV-Export mit der Kanzlei abstimmen!!!',
	0, NULL, NULL, false, 'Firma:Fibu', 'DATEV WJ-Beginn (TTMM):'
WHERE NOT EXISTS (SELECT 1 FROM vs_config WHERE var_name = 'datev_wj_beginn');

COMMIT;
