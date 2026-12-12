-- Nutzer-Wunsch: neu angelegte Benutzer:innen sollen mit dem 26er-Menue
-- starten, nicht mit dem Standard-Menue. Betrifft nur den DEFAULT fuer
-- kuenftige INSERTs (Benutzerverwaltung, Ersteinrichtungs-Assistent
-- setup_wizard.php - keine der vs_user-INSERT-Stellen setzt menu_modus
-- explizit, alle haengen am Spalten-Default). Bestehende Benutzer:innen
-- bleiben unangetastet - der Umschalter ist weiterhin bewusst pro Person
-- (siehe 2026-07-23_menu_umschalter.sql), kein rueckwirkendes Umschalten.

-- 2026-12-12: nur noch, wenn die Spalte existiert. 2026-08-14_drop_menu_modus.sql
-- entfernt sie wieder, und vs/beispiele.dmp hat sie schon nicht mehr, ohne dass
-- diese Migration dort im vs_migration_log steht - sonst bricht jede frische
-- Installation hier ab.

BEGIN;

DO $$
BEGIN
	IF EXISTS (SELECT 1 FROM information_schema.columns
	           WHERE table_schema = ANY (current_schemas(false))
	             AND table_name = 'vs_user' AND column_name = 'menu_modus') THEN
		ALTER TABLE vs_user ALTER COLUMN menu_modus SET DEFAULT '1';
	END IF;
END
$$;

COMMIT;
