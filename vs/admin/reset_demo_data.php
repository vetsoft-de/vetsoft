<?php
/*
 *      reset_demo_data.php
 *
 *      Setzt die aktuell aktive Datenbank auf den kuratierten
 *      5-Besitzer-Demodatensatz zurueck (siehe vs_office_inc/
 *      reset-demo-data.sql, gleiche Datei wie das Kommandozeilen-
 *      Tool docker-compose/postgres/reset-demo.sh). Nur ueber
 *      admin.php (Button "Beispieldaten zuruecksetzen"), nur fuer
 *      Sysadmins, und nur nutzbar, waehrend die Browser-Session
 *      explizit in der Lernversion/Demo-Datenbank eingeloggt ist
 *      (vs_active_constring() aktiv und $_SESSION['vs_active_db']
 *      === 'demo') - so kann dieser Button strukturell nie die
 *      echte Praxis-Datenbank treffen, auch nicht versehentlich.
 */

include_once "../vs_lib/vs_db_objects.php";
include_once "../home/login_function.php";
include_once "../vs_office_inc/config.inc.php";

if (session_status() === PHP_SESSION_NONE) {
    vs_session_start();
}

$db = new vs_db();
$db->connect();

global $is_sysadmin;
office_login($db);

if (!$is_sysadmin) {
    echo "Diese Funktion ist nur fuer Administratoren.";
    exit();
}

if (!function_exists('vs_active_constring') || ($_SESSION['vs_active_db'] ?? '') !== 'demo') {
    echo "Diese Funktion ist nur in der Lernversion/Demo-Datenbank verfuegbar " .
         "(Logout-Men&uuml; &rarr; \"Lernversion aufrufen\", dann erneut versuchen). " .
         "Die echte Praxis-Datenbank wird dadurch nie angefasst.";
    exit();
}

$sql_path = __DIR__ . "/../vs_office_inc/reset-demo-data.sql";
$sql = file_exists($sql_path) ? file_get_contents($sql_path) : false;
if ($sql === false) {
    echo "Demodaten-Datei ($sql_path) nicht gefunden.";
    exit();
}

$result = @pg_query($db->link, $sql);
if ($result === false) {
    echo "Zuruecksetzen fehlgeschlagen: " . htmlspecialchars(pg_last_error($db->link));
    exit();
}

// letztes Ergebnis der mehrteiligen Anweisung ist die Kontroll-SELECT-
// Ausgabe aus reset-demo-data.sql (Zeilen pro Tabelle)
$zeilen = array();
while (($row = pg_fetch_row($result)) !== false) {
    $zeilen[] = htmlspecialchars($row[0]) . ": " . htmlspecialchars($row[1]);
}

echo "Beispieldaten zurueckgesetzt.<br>" . implode("<br>", $zeilen);
?>
