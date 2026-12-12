<?php
/*
 *      config_loader.php
 *
 *      Liest die Praxis-Konfiguration bei jedem Seitenaufruf aus vs_config
 *      und setzt jede Zeile per define() als Konstante, damit alle
 *      Aufrufstellen (zeile1, wz_refresh_time, ...) unveraendert
 *      weiterlaufen. Jede Datenbank (Demo- oder Praxis-DB) bringt so ihre
 *      eigenen Werte mit.
 *
 *      Eingebunden von vs_office_inc/config.inc.php. Die Datei ist nicht
 *      versioniert und wird nur einmal aus config.inc.php.default kopiert,
 *      deshalb liegt die Logik hier: Aenderungen kommen per git pull an.
 */

include_once __DIR__ . "/vs_db_objects.php";
include_once __DIR__ . "/config_wert.php";

$vs_config_db = new vs_db();
$vs_config_db->connect();
$vs_config_db->query("SELECT var_name, var_value FROM vs_config");
while ($vs_config_row = $vs_config_db->fetch_row()) {
    $vs_config_name = $vs_config_row[0];
    if ($vs_config_name !== null && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $vs_config_name) && !defined($vs_config_name)) {
        define($vs_config_name, vs_config_wert_dekodieren($vs_config_row[1]));
    }
}
$vs_config_db->free_result();
$vs_config_db->close();
unset($vs_config_db, $vs_config_row, $vs_config_name);
