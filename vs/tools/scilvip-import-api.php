<?php
/*
 *      scilvip-import-api.php
 *      REST-API fuer die Seite scil-vIP-Ergebnis-Import. Neben,
 *      nicht anstelle von tools/scilvip_import.php (klassisch bleibt
 *      unveraendert). Nur is_sysadmin - Laborgeraete-XML landet direkt im
 *      Dateisystem (scilresultsdir) und wird ungeprueft an
 *      scilvip_result_verteilen() durchgereicht, das ist kein normales
 *      Modul-Recht wie can_insert/... (analog zur Begruendung in
 *      readldt-api.php).
 *
 *      Sicherheitshinweise (nur hier behoben, klassisch bleibt unveraendert):
 *      - das Original (a_reload/a_delete/a_assign_patient) haengt den per
 *        Request uebergebenen Dateinamen ungeprueft an scilresultsdir an -
 *        Path Traversal wie bei readldt.php. Hier durchgaengig per
 *        basename() auf den reinen Dateinamen eingeschraenkt.
 *      - kartei/scilvip_search_patient.php (die klassische Patientensuche
 *        fuer die manuelle Zuordnung) prueft ueberhaupt kein Login - hier
 *        (patient/search) hinter api_require_login() gestellt.
 *
 *      Die manuelle Zuordnung (scilvip_assign_widget()) liefert im
 *      Original ein HTML-Fragment mit eingebettetem <input>/onclick fuer
 *      scilvip_assign.js - fuer eine JSON-API ungeeignet. Hier stattdessen:
 *      scilvip_result_verteilen() unveraendert aufrufen, das (deterministisch
 *      erzeugte) Widget-HTML per str_replace() wieder herausloesen und
 *      stattdessen ein needs_assign-Flag liefern; das Frontend zeigt dafuer
 *      eine eigene Vue-Suche (patient/search + xml/assign) an.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_office_inc/config.inc.php";
include_once "../kartei/scilvip.php";

function scilvip_safe_filename($name)
{
    // Nur der reine Dateiname, kein Pfadanteil - siehe Kopfkommentar.
    $name = basename((string)$name);
    return $name === '.' || $name === '' ? null : $name;
}

// Verarbeitet eine bereits auf der Platte liegende Datei (Upload/Reload/
// Alle-einlesen teilen sich diese Logik) und loest das Zuordnungs-Widget
// wieder aus dem Protokoll heraus (siehe Kopfkommentar).
function scilvip_process_file($db, $fn)
{
    $xml = file_get_contents(scilresultsdir . $fn);
    $r = scilvip_parse_result($xml);
    $protokoll = scilvip_result_verteilen($db, $r, $fn);

    // scilvip_result_verteilen() beginnt alle Fehlerfaelle konsistent mit "Fehler:" (siehe
    // Kopfkommentar dort) - darueber laesst sich fuer "Alle einlesen" ein Gesamtergebnis
    // (ok/fehlerhaft) zaehlen, ohne die Protokoll-Texte selbst zu parsen.
    $ok = !str_starts_with($protokoll, 'Fehler:');

    $needsAssign = false;
    $widgetHtml = scilvip_assign_widget($fn);
    if ($widgetHtml !== '' && strpos($protokoll, $widgetHtml) !== false) {
        $needsAssign = true;
        $protokoll = str_replace($widgetHtml, '', $protokoll);
    }

    return ['filename' => $fn, 'protokoll' => $protokoll, 'needs_assign' => $needsAssign, 'ok' => $ok];
}

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);
    if (!$perm['is_sysadmin']) {
        api_fail(403, 'Nur für Systemadministratoren');
    }

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';

    if ($module === 'xml') {
        if ($method === 'GET' && $action === 'list') {
            $files = [];
            $handle = @dir(scilresultsdir);
            if ($handle) {
                while (($entry = $handle->read()) !== false) {
                    if (!is_dir(scilresultsdir . $entry) && strtolower(substr($entry, -4)) === '.xml') {
                        $files[] = $entry;
                    }
                }
                $handle->close();
            }
            rsort($files); // 1:1 aus dem Original: alphabetisch rueckwaerts, nicht nach Datum.
            echo json_encode($files, JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'POST' && $action === 'upload') {
            if (!isset($_FILES['scilvip_file']) || $_FILES['scilvip_file']['error'] === UPLOAD_ERR_NO_FILE) {
                api_fail(422, 'Bitte eine Datei auswählen');
            }
            if ($_FILES['scilvip_file']['error'] !== UPLOAD_ERR_OK) {
                api_fail(422, 'Fehler beim Hochladen der Datei');
            }
            $fn = scilvip_safe_filename($_FILES['scilvip_file']['name']);
            if (!$fn) api_fail(422, 'Ungültiger Dateiname');
            if (file_exists(scilresultsdir . $fn)) {
                api_fail(422, "Datei existiert bereits ($fn). Zum Hochladen bitte umbenennen!");
            }
            if (!is_uploaded_file($_FILES['scilvip_file']['tmp_name']) ||
                !copy($_FILES['scilvip_file']['tmp_name'], scilresultsdir . $fn)) {
                api_fail(500, 'Datei konnte nicht gespeichert werden (Schreibrechte?)');
            }
            echo json_encode(scilvip_process_file($db, $fn), JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'POST' && $action === 'reload') {
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            $fn = scilvip_safe_filename($data['filename'] ?? '');
            if (!$fn || !file_exists(scilresultsdir . $fn)) api_fail(404, 'Datei nicht gefunden');
            echo json_encode(scilvip_process_file($db, $fn), JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'POST' && $action === 'reload_all') {
            $handle = @dir(scilresultsdir);
            $files = [];
            if ($handle) {
                while (($entry = $handle->read()) !== false) {
                    if (!is_dir(scilresultsdir . $entry) && strtolower(substr($entry, -4)) === '.xml') {
                        $files[] = $entry;
                    }
                }
                $handle->close();
            }
            sort($files);
            $results = [];
            foreach ($files as $fn) {
                $results[] = scilvip_process_file($db, $fn);
            }
            $okCount = count(array_filter($results, fn($r) => $r['ok']));
            $summary = ['gesamt' => count($results), 'ok' => $okCount, 'fehler' => count($results) - $okCount];
            echo json_encode(['results' => $results, 'summary' => $summary], JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'POST' && $action === 'assign') {
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            $fn = scilvip_safe_filename($data['filename'] ?? '');
            $patientId = $data['patient_id'] ?? null;
            if (!$fn || !file_exists(scilresultsdir . $fn)) api_fail(404, 'Datei nicht gefunden');
            if (!is_numeric($patientId)) api_fail(422, 'Ungültige Patienten-ID');

            $xml = file_get_contents(scilresultsdir . $fn);
            $r = scilvip_parse_result($xml);
            $protokoll = scilvip_result_verteilen($db, $r, $fn, $patientId);
            // gleiche Konvention wie scilvip_process_file(): Fehlermeldungen beginnen immer
            // mit "Fehler:" - wird fuer den "erfolgreiche ausblenden"-Filter im Frontend gebraucht.
            $ok = !str_starts_with($protokoll, 'Fehler:');
            echo json_encode(['filename' => $fn, 'protokoll' => $protokoll, 'needs_assign' => false, 'ok' => $ok], JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'DELETE' && $action === 'delete') {
            $fn = scilvip_safe_filename($_GET['filename'] ?? '');
            if (!$fn) api_fail(422, 'Ungültiger Dateiname');
            $fname = scilresultsdir . $fn;
            if (!file_exists($fname) || !unlink($fname)) {
                api_fail(422, "Die Datei ($fn) konnte nicht gelöscht werden! Schreibrechte?");
            }
            echo json_encode(['success' => true, 'filename' => $fn]);
        } else {
            api_fail(400, 'Ungültige Anfrage');
        }
    } elseif ($module === 'patient' && $action === 'search') {
        $wert = trim($_GET['q'] ?? '');
        $treffer = [];
        if ($wert !== '') {
            $db->query_params(
                "select p.patient_id, p.name, p.rasse, b.name, b.vorname, b.wohnort " .
                "from vs_patient p, vs_besitzer b " .
                "where p.besitzer_id = b.besitzer_id " .
                "and (p.name ilike $1 or b.name ilike $1 or p.patient_id::text = $2) " .
                "order by p.name, b.name, b.vorname limit 30",
                ["%" . $wert . "%", $wert]
            );
            while ($row = $db->fetch_row()) {
                $treffer[] = [
                    'patient_id' => $row[0], 'name' => $row[1], 'rasse' => $row[2],
                    'besitzer_name' => $row[3], 'besitzer_vorname' => $row[4], 'wohnort' => $row[5],
                ];
            }
            $db->free_result();
        }
        echo json_encode($treffer, JSON_UNESCAPED_UNICODE);
    } else {
        api_fail(400, 'Unbekannte Ressource');
    }

    $db->close();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
