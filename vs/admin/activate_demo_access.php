<?php
/*
 *      activate_demo_access.php
 *
 *      Aktiviert die Zwei-DB-Funktion (Lernversion/Beispieldaten, siehe
 *      home/welcome.php, home/switch_db.php) nachtraeglich fuer eine
 *      bestehende Einzel-DB-Installation: legt eine neue Datenbank an,
 *      importiert die mitgelieferten Beispieldaten (vs_office_inc/demo-
 *      data.sql) hinein, und migriert vs_db_objects_inc.php sicher (mit
 *      Backup) auf die Zwei-DB-Variante. Die echte Praxis-Datenbank
 *      bleibt dabei unveraendert - vs_constring_neu zeigt danach exakt
 *      auf dieselbe Verbindung wie vorher die einzelne vs_constring.
 *
 *      Aufruf ueber admin.php (Button "Beispieldaten-Zugang aktivieren"),
 *      nur fuer Sysadmins, nur relevant/sichtbar solange die Zwei-DB-
 *      Funktion noch nicht existiert (function_exists-Guard).
 */

include_once "../vs_lib/vs_db_objects.php";
include_once "../home/login_function.php";
include_once "../vs_office_inc/config.inc.php";

$db = new vs_db();
$db->connect();

global $is_sysadmin;
office_login($db);

if (!$is_sysadmin) {
    echo "Diese Funktion ist nur fuer Administratoren.";
    exit();
}

if (function_exists('vs_active_constring')) {
    echo "Die Zwei-DB-Funktion ist bereits aktiv - nichts zu tun.";
    exit();
}

if (vs_dbtyp !== "1") {
    echo "Diese Funktion unterstuetzt aktuell nur PostgreSQL-Installationen.";
    exit();
}

// libpq-konforme Quotierung fuer Connection-String-Werte (Space/Quote/
// Backslash-sicher), da vs_password u.ae. potenziell Sonderzeichen
// enthalten kann.
function vs_conninfo_escape($value)
{
    $value = str_replace('\\', '\\\\', (string)$value);
    $value = str_replace("'", "\\'", $value);
    return "'" . $value . "'";
}

function vs_build_constring($dbname)
{
    return "host=" . vs_conninfo_escape(vs_host) .
        " port=" . vs_conninfo_escape(vs_port) .
        " dbname=" . vs_conninfo_escape($dbname) .
        " user=" . vs_conninfo_escape(vs_user) .
        " password=" . vs_conninfo_escape(vs_password);
}

$demo_dbname = vs_dbname . "_demo";
$real_constring = vs_build_constring(vs_dbname);
$demo_constring = vs_build_constring($demo_dbname);

$admin_link = pg_connect($real_constring);
if (!$admin_link) {
    echo "Verbindung zur Datenbank fehlgeschlagen.";
    exit();
}

// Zielname schon vergeben (z.B. Rest eines abgebrochenen frueheren
// Versuchs)? Dann nichts anlegen/ueberschreiben, sondern klar abbrechen.
$exists_check = pg_query_params($admin_link, "SELECT 1 FROM pg_database WHERE datname = $1", array($demo_dbname));
if ($exists_check !== false && pg_num_rows($exists_check) > 0) {
    echo "Eine Datenbank namens \"$demo_dbname\" existiert bereits - Abbruch, um nichts zu ueberschreiben. " .
         "Bitte manuell pruefen (evtl. Rest eines frueheren Versuchs).";
    pg_close($admin_link);
    exit();
}

// CREATE DATABASE kann nicht parametrisiert werden. $demo_dbname kommt aus
// der vertrauenswuerdigen vs_dbname-Konstante (kein Nutzereingabe-Wert),
// zusaetzlich per pg_escape_identifier abgesichert.
$demo_dbname_ident = pg_escape_identifier($admin_link, $demo_dbname);
$create_result = @pg_query($admin_link, "CREATE DATABASE $demo_dbname_ident");
if ($create_result === false) {
    echo "Anlegen der Demo-Datenbank fehlgeschlagen: " . htmlspecialchars(pg_last_error($admin_link)) .
         "<br>Vermutlich fehlen dem Datenbank-Benutzer die noetigen Rechte (CREATEDB). " .
         "Bitte eine leere Datenbank \"$demo_dbname\" durch den Datenbank-Administrator anlegen lassen und erneut versuchen.";
    pg_close($admin_link);
    exit();
}
pg_close($admin_link);

// Beispieldaten importieren (reines pg_query, kein Shell-Exec - der
// mitgelieferte Dump nutzt bewusst INSERT statt COPY, damit das in einem
// einzigen Aufruf funktioniert).
$demo_link = pg_connect($demo_constring);
if (!$demo_link) {
    echo "Verbindung zur neu angelegten Demo-Datenbank fehlgeschlagen.";
    exit();
}
$dump_path = __DIR__ . "/../vs_office_inc/demo-data.sql";
$dump_sql = file_exists($dump_path) ? file_get_contents($dump_path) : false;
if ($dump_sql === false) {
    echo "Beispieldaten-Datei ($dump_path) nicht gefunden. Abbruch - die leere Demo-Datenbank \"$demo_dbname\" bleibt bestehen.";
    pg_close($demo_link);
    exit();
}
$import_result = @pg_query($demo_link, $dump_sql);
if ($import_result === false) {
    echo "Import der Beispieldaten fehlgeschlagen: " . htmlspecialchars(pg_last_error($demo_link)) .
         "<br>Die (unvollstaendig befuellte) Demo-Datenbank \"$demo_dbname\" bleibt bestehen - bitte manuell pruefen oder loeschen und erneut versuchen.";
    pg_close($demo_link);
    exit();
}
pg_close($demo_link);

// vs_db_objects_inc.php sichern und neu schreiben
$IncFile = __DIR__ . "/../vs_lib/vs_db_objects_inc.php";

if (!is_writable(dirname($IncFile)) || (file_exists($IncFile) && !is_writable($IncFile))) {
    echo "Kein Schreibrecht auf $IncFile. Die Demo-Datenbank \"$demo_dbname\" wurde angelegt und befuellt, " .
         "aber die Konfigurationsdatei konnte nicht aktualisiert werden - bitte manuell nachtragen.";
    exit();
}

$datum = date('Y.m.d-H:i:s', time());
$BckFile = $IncFile . "-" . $datum;
if (file_exists($IncFile) && !copy($IncFile, $BckFile)) {
    echo "Sicherungsdatei " . basename($BckFile) . " konnte nicht erstellt werden. Abbruch, " .
         "um die bestehende Konfiguration nicht ohne Backup zu ueberschreiben. " .
         "Die Demo-Datenbank \"$demo_dbname\" wurde bereits angelegt und befuellt.";
    exit();
}

$newContent = "<?php\n" .
    "// VETSOFT_DEMO_ACCESS_V1 - automatisch erzeugt von admin/activate_demo_access.php am $datum\n" .
    "// Zwei-DB-Funktion nachtraeglich aktiviert: \"demo\" = mitgelieferte Beispieldaten\n" .
    "// (neu angelegte Datenbank \"$demo_dbname\"), \"neu\" = die unveraenderte, echte\n" .
    "// Praxis-Datenbank dieser Installation (identische Zugangsdaten wie zuvor).\n" .
    "// Vorherige Version gesichert als " . basename($BckFile) . ".\n\n" .
    "define(\"vs_host\", " . var_export(vs_host, true) . ");\n" .
    "define(\"vs_port\", " . var_export(vs_port, true) . ");\n" .
    "define(\"vs_dbname\", " . var_export(vs_dbname, true) . ");\n" .
    "define(\"vs_user\", " . var_export(vs_user, true) . ");\n" .
    "define(\"vs_password\", " . var_export(vs_password, true) . ");\n" .
    "define(\"vs_dbtyp\", " . var_export(vs_dbtyp, true) . ");\n\n" .
    "define(\"vs_constring_demo\", " . var_export($demo_constring, true) . ");\n" .
    "define(\"vs_constring_neu\", " . var_export($real_constring, true) . ");\n" .
    "define(\"vs_constring\", vs_constring_neu); // Fallback/Kompatibilitaet - zeigt bewusst auf die\n" .
    "// echte Praxis-DB, nicht auf Demo (anders als im Template fuer die oeffentliche\n" .
    "// Lernversion-Sandbox): diese Installation ist eine bestehende Einzelpraxis, kein\n" .
    "// oeffentlicher Testzugang - jeder Code-Pfad, der aus irgendeinem Grund direkt die\n" .
    "// blanke vs_constring-Konstante liest statt vs_active_constring(), soll im Zweifel\n" .
    "// die echten Daten treffen, nie versehentlich die Demo-Daten.\n\n" .
    "function vs_active_constring()\n" .
    "{\n" .
    "    if (session_status() === PHP_SESSION_NONE) {\n" .
    "        @session_start();\n" .
    "    }\n" .
    "    // Default bewusst umgekehrt zur oeffentlichen Lernversion-Sandbox: eine neue\n" .
    "    // Session (kein Cookie, Deep-Link, abgelaufene Session) verbindet sich mit der\n" .
    "    // echten Praxis-DB, nicht mit Demo. Nur ein EXPLIZITER Wechsel (Logout-Menue\n" .
    "    // \"Lernversion aufrufen\", switch_db.php?db=demo) zeigt die Beispieldaten.\n" .
    "    if (isset(\$_SESSION['vs_active_db']) && \$_SESSION['vs_active_db'] === 'demo') {\n" .
    "        return vs_constring_demo;\n" .
    "    }\n" .
    "    return vs_constring_neu;\n" .
    "}\n" .
    "?>\n";

file_put_contents($IncFile, $newContent);

echo "Beispieldaten-Zugang aktiviert. Neue Demo-Datenbank \"$demo_dbname\" wurde angelegt und mit den " .
     "mitgelieferten Beispieldaten befuellt. Die bisherige Konfiguration wurde gesichert als " .
     basename($BckFile) . ". Die echte Praxis-Datenbank ist unveraendert und bleibt die Standard-" .
     "Ansicht. Ab sofort ist im Logout-Menue der Schalter \"&#127891; Lernversion aufrufen\" verfuegbar.";
?>
