<?php
/*
 *      switch_db.php
 *
 *      Schaltet die aktive Datenbank fuer die aktuelle Browser-Session
 *      um: "demo" (kuratierte Beispieldaten/Lernversion) oder "neu"
 *      (leere Datenbank fuer eine neue Praxis). Wird ueber
 *      vs_active_constring() (vs_lib/vs_db_objects_inc.php) von jeder
 *      neuen vs_db-Verbindung ausgewertet.
 */

require_once "../vs_lib/session_init.php";
vs_session_start();

$vso_db = $_GET['db'] ?? '';
if ($vso_db === 'neu') {
    $_SESSION['vs_active_db'] = 'neu';
} else {
    $_SESSION['vs_active_db'] = 'demo';
}

// eine evtl. laufende Session der jeweils anderen DB darf nicht mit
// hinueberwandern (Login gilt pro Datenbank)
unset($_SESSION['user'], $_SESSION['pw'], $_SESSION['pwh']);

header("Location: ../home/login_form.php");
exit();
?>
