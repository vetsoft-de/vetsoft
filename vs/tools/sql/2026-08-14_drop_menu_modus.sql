-- Standard/26-Menue-Umschalter entfernt (war als temporaere Rollout-Hilfe
-- gedacht, siehe vs_user.menu_modus - inzwischen ist auf diesem Branch fast
-- die gesamte Klassik-Oberflaeche geloescht, ein Umschalter zwischen zwei
-- Modi ergibt keinen Sinn mehr).
--
-- Betrifft: vs_user.menu_modus.

BEGIN;

ALTER TABLE vs_user
	DROP COLUMN IF EXISTS menu_modus;

COMMIT;
