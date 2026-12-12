-- Shutdown/Reboot-Feature (admin/shutdown.php, admin/reboot.php,
-- admin-26-api.php Modul "power") komplett entfernt - zu riskant fuer
-- einen Web-Button. enable_shutdown_reboot-Konfigurationszeile ist damit
-- verwaist.

BEGIN;

DELETE FROM vs_config WHERE var_name = 'enable_shutdown_reboot';

COMMIT;
