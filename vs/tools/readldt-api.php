<?php
/*
 *      readldt-api.php
 *      REST-API fuer die Seite LDT-Import. Neben, nicht anstelle
 *      von tools/readldt.php (klassisch bleibt unveraendert). Nur
 *      is_sysadmin - Laborgeraete-Dateien landen direkt im Dateisystem
 *      (ldtdir) und werden ungeprueft an vs_ldt::ldt_verteilen()
 *      durchgereicht, das ist kein normales Modul-Recht wie can_insert/...
 *
 *      Sicherheitshinweis (nur hier behoben, klassisch bleibt unveraendert):
 *      das Original (a_reload_ldt/a_delete_ldt) haengt den per Request
 *      uebergebenen Dateinamen ungeprueft an ldtdir an - ein Dateiname wie
 *      "../../vs_office_inc/config.inc.php" wuerde beliebige Dateien
 *      ausserhalb von ldtdir loeschen/einlesen koennen (Path Traversal).
 *      Hier durchgaengig per basename() auf den reinen Dateinamen
 *      eingeschraenkt, bevor er mit ldtdir kombiniert wird - eine bewusste
 *      Verschaerfung, kein Funktionsverlust.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_office_inc/config.inc.php";
include_once "../kartei/ldt.php";

// Baut aus einem Bericht-Array (vs_ldt::berichte) dieselbe Protokoll-
// Struktur wie das Original (a_after_input/a_reload_ldt) fuer die Anzeige.
function ldt_berichte_to_array($berichte)
{
    $result = [];
    foreach ($berichte as $bericht) {
        $tests = [];
        foreach ($bericht->tests as $test) {
            $tests[] = [
                'bezeichnung' => $test->bezeichnung,
                'wert' => $test->wert,
                'einheit' => $test->einheit,
                'indikator' => $test->indikator,
                'ergebnistext' => $test->ergebnistext,
            ];
        }
        $result[] = ['bericht_ident' => $bericht->bericht_ident, 'tests' => $tests];
    }
    return $result;
}

function ldt_safe_filename($name)
{
    // Nur der reine Dateiname, kein Pfadanteil - siehe Kopfkommentar.
    $name = basename((string)$name);
    return $name === '.' || $name === '' ? null : $name;
}

// ldtdir stammt aus vs_config und lautet in Altinstallationen "../../vsdata/ldt/" - ein
// Verzeichnis zu hoch, seit die Seiten direkt unter vs/ liegen (vs/tools/ -> vs/vsdata/).
// Existiert der konfigurierte Pfad nicht, wird eine Ebene weniger versucht.
function ldt_verzeichnis()
{
    $d = ldtdir;
    if (is_dir($d)) {
        return $d;
    }
    $kuerzer = preg_replace('#^(\.\./)+#', '../', $d);
    return is_dir($kuerzer) ? $kuerzer : $d;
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

    if ($module !== 'ldt') {
        api_fail(400, 'Unbekannte Ressource');
    }

    if ($method === 'GET' && $action === 'list') {
        $files = [];
        $handle = @dir(ldt_verzeichnis());
        if ($handle) {
            while (($entry = $handle->read()) !== false) {
                if (!is_dir(ldt_verzeichnis() . $entry)) $files[] = $entry;
            }
            $handle->close();
        }
        rsort($files); // 1:1 aus dem Original: alphabetisch rueckwaerts, nicht nach Datum.
        echo json_encode($files, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'upload') {
        if (!isset($_FILES['ldt_file']) || $_FILES['ldt_file']['error'] === UPLOAD_ERR_NO_FILE) {
            api_fail(422, 'Bitte eine Datei auswählen');
        }
        if ($_FILES['ldt_file']['error'] !== UPLOAD_ERR_OK) {
            api_fail(422, 'Fehler beim Hochladen der Datei');
        }
        $fn = ldt_safe_filename($_FILES['ldt_file']['name']);
        if (!$fn) api_fail(422, 'Ungültiger Dateiname');
        if (file_exists(ldt_verzeichnis() . $fn)) {
            api_fail(422, "Datei existiert bereits ($fn). Zum Hochladen bitte umbenennen!");
        }
        if (!is_uploaded_file($_FILES['ldt_file']['tmp_name']) ||
            !copy($_FILES['ldt_file']['tmp_name'], ldt_verzeichnis() . $fn)) {
            api_fail(500, 'Datei konnte nicht gespeichert werden (Schreibrechte?)');
        }

        $teilbefund = ($_POST['teilbefund'] ?? '0') === '1' ? 1 : 0;
        $ignoreError = ($_POST['ignore_error'] ?? '0') === '1' ? 1 : 0;
        $vs = new vs_ldt(ldt_verzeichnis() . $fn);
        $vs->ldt_verteilen($db, $teilbefund, $ignoreError);
        echo json_encode(['filename' => $fn, 'protokoll' => $vs->error, 'berichte' => ldt_berichte_to_array($vs->berichte)], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'reload') {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $fn = ldt_safe_filename($data['filename'] ?? '');
        if (!$fn || !file_exists(ldt_verzeichnis() . $fn)) api_fail(404, 'Datei nicht gefunden');

        $teilbefund = !empty($data['teilbefund']) ? 1 : 0;
        $ignoreError = !empty($data['ignore_error']) ? 1 : 0;
        $vs = new vs_ldt(ldt_verzeichnis() . $fn);
        $vs->ldt_verteilen($db, $teilbefund, $ignoreError);
        echo json_encode(['filename' => $fn, 'protokoll' => $vs->error, 'berichte' => ldt_berichte_to_array($vs->berichte)], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'DELETE' && $action === 'delete') {
        $fn = ldt_safe_filename($_GET['filename'] ?? '');
        if (!$fn) api_fail(422, 'Ungültiger Dateiname');
        $fname = ldt_verzeichnis() . $fn;
        if (!file_exists($fname) || !unlink($fname)) {
            api_fail(422, "Die Datei ($fn) konnte nicht gelöscht werden! Schreibrechte?");
        }
        echo json_encode(['success' => true, 'filename' => $fn]);
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
