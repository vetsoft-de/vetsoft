-- Pro-Nutzer Umschalter zwischen "Standard" (klassische Oberflaeche) und
-- "26" (bevorzugt die neuen *-26.php-Module) fuer den Praxis-Rollout
-- an Mitarbeiter/Tieraerztinnen. Siehe bs_navbar.php fuer die Anwendung.
--
-- '0' = Standard (Default, wie bisher), '1' = 26.

BEGIN;

ALTER TABLE vs_user
	ADD COLUMN IF NOT EXISTS menu_modus character(1) NOT NULL DEFAULT '0';

COMMIT;
