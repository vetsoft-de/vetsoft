-- Erwarteter Dateisystemtyp der scilrequestsdir/scilresultsdir-Mounts
-- (scilvip_mount_ok() in vs/kartei/scilvip.php).
--
-- Hintergrund: Faellt der CIFS-Mount /mnt/scilvip weg (z.B. scil-vIP-Notebook
-- nicht erreichbar/ausgeschaltet) und ist der php-fpm-praxis-Container zu dem
-- Zeitpunkt (neu) gestartet worden, legt Docker fuer den Bind-Mount
-- automatisch einen leeren lokalen Ersatzordner an (siehe
-- "Reihenfolge-Abhaengigkeit" in docs/scilvip-cifs-mount.md). is_dir()/
-- file_put_contents() liefern dann klaglos "Erfolg" - ein gesendeter
-- Laborauftrag verschwindet spurlos, ohne beim scil-vIP-Rechner anzukommen.
--
-- Leer (Standard) = Pruefung deaktiviert, unveraendertes Verhalten fuer
-- Installationen ohne die CIFS-Freigabe aus docs/scilvip-cifs-mount.md (z.B.
-- lokale Entwicklung/Tests). Auf Servern mit echter CIFS-Freigabe hier
-- 'cifs' eintragen (Einstellungen -> System:Sonstiges -> "scil vIP
-- erwarteter Mount-Dateisystemtyp"), damit scilvip_mount_ok() einen nicht
-- eingehaengten Mount erkennt und meldet statt ihn stillschweigend zu
-- ignorieren.

BEGIN;

INSERT INTO vs_config (var_name, var_value, var_default_value, description, var_type, allowed_values, delimiter, protected, menu_class, var_title)
SELECT 'scilvip_mount_fstype', '', '',
	'Erwarteter Dateisystemtyp von scilrequestsdir/scilresultsdir (z.B. "cifs"). Leer = keine Pruefung. Bei Installationen mit CIFS-Freigabe (siehe docs/scilvip-cifs-mount.md) auf "cifs" setzen, damit ein nicht eingehaengter Mount (Docker legt sonst automatisch einen leeren lokalen Ersatzordner an) beim Auftragsversand erkannt und gemeldet wird, statt den Auftrag klaglos ins Leere zu schreiben.',
	2, NULL, NULL, false, 'System:Sonstiges', 'scil vIP Mount-Dateisystemtyp:'
WHERE NOT EXISTS (SELECT 1 FROM vs_config WHERE var_name = 'scilvip_mount_fstype');

COMMIT;
