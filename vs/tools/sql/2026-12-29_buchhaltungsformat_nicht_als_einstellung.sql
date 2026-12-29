-- Das Format des Buchhaltungsexports wird je Download in der Oberflaeche
-- gewaehlt und als Parameter an zahlung-abgabe-api.php uebergeben. Der alte
-- globale Wert konnte nicht verschiedenen Empfaenger- bzw. Buchhaltungs-
-- formaten fuer dieselben Zahlungen gerecht werden.
--
-- Die Zeile bleibt absichtlich mit ihrem bisherigen Wert erhalten, aber aus
-- den Einstellungsgruppen entfernt. Der neue Code liest sie nicht. Beim
-- Zurueckrollen auf einen aelteren Stand steht der bisherige Wert damit
-- weiterhin zur Verfuegung.
--
-- Die frueheren Formatkennungen werden nicht mehr gelesen. Aktuell gibt es
-- die Formate datev-extf und lexware-ascii.
-- Idempotent.

UPDATE vs_config SET
    menu_class = NULL,
    protected = true,
    description = 'Veraltet. Das Buchhaltungsformat wird seit 29.12.2026 beim Export gewaehlt.'
WHERE var_name = 'exp_format';
