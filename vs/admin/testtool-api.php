<?php
/*
 *      testtool-api.php
 *      REST-API fuer ein Frontend-Werkzeug, das die tests/-Pytest-Suite aus
 *      der laufenden App heraus anstossen kann, statt nur per Terminal.
 *
 *      Sicherheitskritisch (fuehrt einen Shell-Prozess aus) - deshalb hart
 *      auf is_sysadmin gegated UND zusaetzlich hart auf die aktive
 *      Test-/Demo-Datenbank begrenzt: verweigert sich komplett, wenn die
 *      aktuelle Session gerade auf die Produktiv-DB (vetsoft_neu,
 *      $_SESSION['vs_active_db']==='neu', siehe vs_active_constring() in
 *      vs_db_objects_inc.php) geschaltet ist. Viele Tests loesen echte
 *      Fiskaly-TSE-Buchungen und AUTOTEST_-Testdaten aus - das darf niemals
 *      gegen echte Praxisdaten passieren. Die Pytest-Suite selbst ist
 *      zusaetzlich schon fest auf die "demo"-DB verdrahtet
 *      (tests/conftest.py: VETSOFT_TEST_DB-Default "demo") - dieses Gate
 *      hier ist eine zweite, unabhaengige Absicherung auf App-Seite.
 *
 *      Der aufgerufene Testlauf selbst nimmt KEINEN aufruferkontrollierten
 *      DB-Namen/Connection-String entgegen - waehlbar ist ausschliesslich,
 *      WELCHE Testdatei(en) laufen (gegen eine Verzeichnis-Auflistung
 *      gewhitelistet, wie migrationstool-api.php es fuer SQL-Dateien
 *      schon macht), niemals WOGEGEN.
 *
 *      Braucht das pytest-venv + den tests/-Volume-Mount aus
 *      docker-compose.yml/docker-compose/Dockerfile (ohne diese Mounts
 *      "command not found"/"no such file" beim Ausfuehren).
 *
 *      Modul "test": list, run.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);
set_time_limit(0);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_office_inc/config.inc.php";

define('TESTTOOL_TESTS_DIR', __DIR__ . '/../../tests');
define('TESTTOOL_PYTEST_BIN', '/opt/pytest-venv/bin/python3');
// Von INNEN im php-fpm-praxis-Container aus ist "localhost" der Container
// selbst, nicht die laufende App - "web-praxis" ist der Compose-Service-
// name von nginx (siehe docker-compose.yml), im internen Docker-Netz ohne
// weitere Konfiguration erreichbar.
define('TESTTOOL_BASE_URL', 'http://web-praxis');

function testtool_list_files()
{
    $files = glob(TESTTOOL_TESTS_DIR . '/test_*.py');
    $names = array_map('basename', $files);
    sort($names);
    return $names;
}

define('TESTTOOL_LOCK_FILE', sys_get_temp_dir() . '/vetsoft_testtool.lock');

function testtool_run($files)
{
    // Sperre gegen ueberlappende Testlaeufe: php-fpm hat nur wenige Worker
    // (pm.max_children) fuer die GESAMTE App - mehrere gleichzeitige,
    // minutenlange Testlaeufe koennten alle Worker binden und die App fuer
    // alle anderen Nutzer unerreichbar machen (sah live wie ein
    // "abgestuerzter Container" aus, war aber Worker-Verhungern).
    $lockHandle = fopen(TESTTOOL_LOCK_FILE, 'c');
    if (!$lockHandle || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
        return ['exit_code' => -1, 'output' => 'Es läuft bereits ein anderer Testlauf - bitte warten, bis dieser fertig ist.', 'locked' => true];
    }

    try {
        // -p no:cacheprovider: der Container-User hat kein Schreibrecht auf
        // das host-eigene tests/-Verzeichnis (nur gemountet) - ohne das Flag
        // nur eine harmlose, aber verwirrende PytestCacheWarning.
        $cmd = array_merge([TESTTOOL_PYTEST_BIN, '-m', 'pytest', '-v', '-p', 'no:cacheprovider'], $files);
        $env = getenv();
        $env['VETSOFT_TEST_BASE_URL'] = TESTTOOL_BASE_URL;

        // stderr NACH stdout umgeleitet (redirect, keine eigene Pipe) - mit
        // zwei getrennten Pipes drohte ein klassisches proc_open-Deadlock:
        // wird zuerst stdout bis zum Ende gelesen, kann der Kindprozess
        // parallel so viel auf stderr schreiben, dass dessen OS-Pipe-Puffer
        // volllaeuft und er blockiert, bevor PHP ueberhaupt anfaengt, stderr
        // zu lesen - genau das war vermutlich die Ursache fuer den
        // "haengenden"/scheinbar abgestuerzten Lauf eben.
        $descriptors = [1 => ['pipe', 'w'], 2 => ['redirect', 1]];
        $proc = proc_open($cmd, $descriptors, $pipes, TESTTOOL_TESTS_DIR, $env);
        if (!is_resource($proc)) {
            return ['exit_code' => -1, 'output' => 'Testlauf konnte nicht gestartet werden (proc_open fehlgeschlagen)'];
        }
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $exitCode = proc_close($proc);

        return ['exit_code' => $exitCode, 'output' => trim($output)];
    } finally {
        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
    }
}

try {
    $db = new vs_db();
    $db->connect();

    // Produktiv-Gate BEWUSST vor dem Login-Check (api_require_login() startet
    // die Session ohnehin erneut per @session_start(), das ist idempotent) -
    // greift dadurch unabhaengig vom Anmeldezustand, sobald die Session
    // ueberhaupt auf 'neu' zeigt (siehe Datei-Kommentar oben).
    vs_session_start();
    if (($_SESSION['vs_active_db'] ?? '') === 'neu') {
        api_fail(403, 'Das Testtool ist nur auf der Test-/Demo-Datenbank verfügbar, nicht auf der Produktiv-Datenbank.');
    }

    $perm = api_require_login($db);
    if (!$perm['is_sysadmin']) {
        api_fail(403, 'Nur für Systemadministratoren');
    }

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';

    if ($module !== 'test') {
        api_fail(400, 'Unbekannte Ressource');
    }

    if ($method === 'GET' && $action === 'list') {
        echo json_encode(['files' => testtool_list_files()], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'run') {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $all = !empty($data['all']);
        $requested = $all ? testtool_list_files() : (is_array($data['files'] ?? null) ? $data['files'] : []);

        $available = testtool_list_files();
        $files = [];
        foreach ($requested as $f) {
            if (!in_array($f, $available, true)) {
                api_fail(404, "Testdatei nicht gefunden oder nicht erlaubt: $f");
            }
            $files[] = $f;
        }
        if (empty($files)) {
            api_fail(422, 'Keine Testdatei ausgewählt');
        }

        $result = testtool_run($files);
        if (!empty($result['locked'])) {
            api_fail(409, $result['output']);
        }
        echo json_encode([
            'success' => $result['exit_code'] === 0,
            'exit_code' => $result['exit_code'],
            'output' => $result['output'],
            'files' => $files,
        ], JSON_UNESCAPED_UNICODE);
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
