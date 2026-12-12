<?php
/*
 *      scilvip-cron-import.php
 *      Cron-Job: verteilt neu angekommene scil vIP Ergebnis-XML-Dateien
 *      automatisch, ohne dass jemand tools/scilvip-import.php oeffnen
 *      und "Alle einlesen" klicken muss. Nutzt dafuer unveraendert
 *      scilvip_result_verteilen() aus kartei/scilvip.php (gleiches
 *      Matching wie im interaktiven Import: erst offener Auftrag ueber
 *      order-no, sonst patient-no).
 *
 *      Nur per CLI aufrufbar (siehe Sicherheitshinweis unten) - kein
 *      Login/is_sysadmin wie bei den Web-Werkzeugen, weil hier gar keine
 *      HTTP-Anfrage vorgesehen ist.
 *
 *      Verhalten:
 *      - scannt scilresultsdir flach (keine Unterordner) nach *.xml
 *      - erfolgreich verteilte Dateien (auch bereits als Dublette erkannte,
 *        z.B. nach einem fehlgeschlagenen Verschieben im letzten Lauf)
 *        wandern nach scilresultsdir/importiert/JJJJ-MM/ - dadurch bleibt
 *        scilresultsdir dauerhaft klein und jeder Lauf scannt nur noch
 *        echte Neuzugaenge plus die Faelle, die noch Aufmerksamkeit
 *        brauchen. Bewusst KEIN "nur letzte X Wochen"-Zeitfenster: sonst
 *        wuerden nach einer laengeren Ausfallzeit (Urlaub, Server down)
 *        liegen gebliebene Alt-Dateien endgueltig uebersehen statt beim
 *        naechsten Lauf einfach nachgeholt zu werden.
 *      - Dateien, die eine manuelle Zuordnung brauchen (kein Auftrag,
 *        keine aufloesbare patient-no) oder einen echten Fehler liefern,
 *        bleiben unveraendert liegen - sichtbar/bearbeitbar wie bisher
 *        ueber tools/scilvip-import.php, werden beim naechsten Lauf
 *        einfach folgenlos erneut versucht.
 *
 *      Cron-Beispiel (Host-Crontab, per docker exec im Container
 *      ausgefuehrt) siehe Abschnitt "Automatischer Import per Cron" in
 *      docs/scilvip-cifs-mount.md.
 */

if (php_sapi_name() !== 'cli') {
    // siehe Kopfkommentar - dieses Skript verteilt Laborergebnisse ungeprueft
    // in die Patientenkartei, jede .php unter vs/ ist aber laut default.conf
    // direkt per HTTP erreichbar (Auth passiert sonst immer im Skript
    // selbst); ohne diese Sperre waere das ein unauthentifizierter Trigger.
    http_response_code(403);
    exit("Nur per CLI aufrufbar.\n");
}

// unter CLI ist das Arbeitsverzeichnis nicht wie bei php-fpm automatisch das
// Skriptverzeichnis - wird aber sowohl von den relativen includes weiter
// unten als auch vom (aus vs_config geladenen, ebenfalls relativen)
// scilresultsdir vorausgesetzt.
chdir(__DIR__);

// vs_db() verbindet ohne explizit uebergebenen Constring ueber
// vs_active_constring() zur per Session gewaehlten DB (Demo-/Lernversion
// vs. echte Praxis, siehe vs_db_objects_inc.php) - unter CLI gibt es aber
// keine Browser-Session, der Fallback waere sonst immer die Demo-DB.
// Deshalb hier fest auf "neu" (die echte Praxis-DB) gesetzt, bevor
// config.inc.php (das intern selbst einen vs_db() aufbaut) und
// scilvip.php geladen werden.
session_start();
$_SESSION['vs_active_db'] = 'neu';

include_once "../vs_office_inc/config.inc.php";
include_once "../kartei/scilvip.php";

function scilvip_cron_log($text)
{
    echo date("c") . " " . $text . "\n";
}

function scilvip_cron_archive_dir()
{
    $dir = scilresultsdir . "importiert/" . date("Y-m") . "/";
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return null;
    }
    return $dir;
}

// verhindert ueberlappende Laeufe, falls ein Durchlauf laenger als das
// Cron-Intervall dauert (z.B. grosser Nachholbedarf nach einer Ausfallzeit).
// Lockdatei bewusst lokal (nicht in scilresultsdir, das ist die per CIFS
// eingebundene Freigabe - flock() ist auf Netzwerk-Dateisystemen unzuverlaessig).
$lock = fopen(sys_get_temp_dir() . "/scilvip-cron-import.lock", "c");
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, date("c") . " vorheriger Lauf noch aktiv, ueberspringe.\n");
    exit(0);
}

$db = new vs_db();
$db->connect();

$verzeichnis = @dir(scilresultsdir);
if (!$verzeichnis) {
    scilvip_cron_log("Fehler: Verzeichnis " . scilresultsdir . " konnte nicht geoeffnet werden.");
    exit(1);
}
$files = [];
while (($entry = $verzeichnis->read()) !== false) {
    if (!is_dir(scilresultsdir . $entry) && strtolower(substr($entry, -4)) === ".xml") {
        $files[] = $entry;
    }
}
$verzeichnis->close();
sort($files);

if (empty($files)) {
    scilvip_cron_log("Keine neuen XML-Dateien.");
    exit(0);
}

$archiviert = 0;
$offen = 0;
foreach ($files as $fn) {
    $xml = file_get_contents(scilresultsdir . $fn);
    $r = scilvip_parse_result($xml);
    $protokoll = scilvip_result_verteilen($db, $r, $fn);

    // gleiche Konvention wie scilvip-import-api.php: Fehlermeldungen
    // beginnen immer mit "Fehler:", und das (deterministisch erzeugte)
    // Zuordnungs-Widget verraet, ob eine manuelle Zuordnung noetig ist.
    $ok = !str_starts_with($protokoll, "Fehler:");
    $widgetHtml = scilvip_assign_widget($fn);
    $needsAssign = $widgetHtml !== "" && strpos($protokoll, $widgetHtml) !== false;

    if ($ok && !$needsAssign) {
        $zielverzeichnis = scilvip_cron_archive_dir();
        if ($zielverzeichnis !== null && rename(scilresultsdir . $fn, $zielverzeichnis . $fn)) {
            scilvip_cron_log("OK, archiviert: " . $fn . " -> importiert/" . date("Y-m") . "/");
            $archiviert++;
        } else {
            scilvip_cron_log("OK, aber Verschieben nach importiert/ fehlgeschlagen (Schreibrechte?): " . $fn);
            $offen++;
        }
    } else {
        $grund = $needsAssign ? "manuelle Zuordnung noetig" : "Fehler";
        scilvip_cron_log($grund . ", bleibt liegen: " . $fn . " - " . trim(strip_tags($protokoll)));
        $offen++;
    }
}

scilvip_cron_log("Fertig: " . $archiviert . " archiviert, " . $offen . " weiterhin offen (von " . count($files) . " Dateien).");

$db->close();
flock($lock, LOCK_UN);
fclose($lock);
