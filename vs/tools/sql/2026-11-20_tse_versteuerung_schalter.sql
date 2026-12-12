-- TSE: Versteuerungsart als Auswahlschalter in der Konfiguration
-- (Admin > System:Kasse), Standardwert Ist-Versteuerung.
--
-- Bisher war vs_config.versteuerung ein Freitextfeld ('ist'/'soll', siehe
-- 2026-11-20_tse_versteuerung_stichtag.sql). Jetzt ist es eine Auswahl
-- (var_type 8, gespeichert wird der Index):
--   0 = Ist-Versteuerung  (USt bei Zahlung, § 20 UStG)  - Standard
--   1 = Soll-Versteuerung (USt bei Rechnung/Forderung)
-- Ein bereits eingetragener Wert bleibt erhalten ('soll' -> 1, sonst 0).
-- Die Versteuerungsart jeder Rechnung steht ausserdem im Entstehungsbeleg;
-- ein spaeteres Umschalten aendert offene Rechnungen nicht.
--
-- Voraussetzung: 2026-11-20_tse_versteuerung_stichtag.sql. Idempotent.

UPDATE vs_config SET
	var_type = 8,
	allowed_values = 'Ist-Versteuerung:Soll-Versteuerung',
	delimiter = ':',
	var_default_value = '0',
	var_value = CASE WHEN lower(trim(var_value)) IN ('soll', '1') THEN '1' ELSE '0' END,
	var_title = 'Versteuerung:',
	description = 'Umsatzsteuer nach vereinnahmten (Ist) oder vereinbarten (Soll) Entgelten, § 20 UStG. Steuert die TSE-Belege bei Teilzahlungen und Ausbuchungen. Vor dem TSE-Stichtag festlegen und danach nicht mehr ändern.'
WHERE var_name = 'versteuerung' AND var_type <> 8;
