<?php
/*
 *      admin-api.php
 *      REST-API fuer den Admin-Bereich (siehe admin.php). Neben,
 *      nicht anstelle von admin/admin.php (klassisch bleibt unveraendert).
 *
 *      Komplett Sysadmin-only (wie migrationstool-api.php/
 *      testtool-api.php) - Gate direkt nach api_require_login(), vor
 *      jedem Dispatch, nicht erst pro Aktion.
 *
 *      Module:
 *      - config: Key/Value-Editor fuer vs_config (Entsprechung zu
 *        admin.js/SelectWorkBench.php/config_process.php in der Klassik).
 *        Nutzt durchgehend query_params() (Prepared Statements) - die
 *        klassische vs_config-Klasse (admin/include/classes.inc.php) baut
 *        SQL per String-Interpolation, das wird hier NICHT uebernommen.
 *      - system/demo: liefert Status der Zwei-DB-Funktion und delegiert
 *        "Beispieldaten zuruecksetzen"/"-Zugang aktivieren" per internem
 *        HTTP-Aufruf (mit weitergereichtem Session-Cookie) an die
 *        bestehenden, bereits serverseitig abgesicherten Klassik-Skripte
 *        (admin/reset_demo_data.php, admin/activate_demo_access.php) -
 *        bewusst NICHT neu implementiert, um deren sorgfaeltige Guards
 *        (is_sysadmin, aktive DB wirklich "demo", etc.) nicht zu
 *        duplizieren/riskieren.
 *
 *      2026-08-14: Modul "power" (Server-Shutdown/-Reboot per exec("sudo
 *      shutdown/reboot") ueber die Weboberflaeche) komplett entfernt -
 *      inkl. der Klassik-Gegenstuecke admin/shutdown.php/reboot.php und
 *      des enable_shutdown_reboot-Konfigurationsflags. Zu riskant fuer
 *      einen Web-Button (versehentlicher Klick legt sofort den ganzen
 *      Server lahm), auf Wunsch entfernt statt weiter abzusichern.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_office_inc/config.inc.php";

// Von INNEN im php-fpm-praxis-Container aus ist "localhost" der Container
// selbst, nicht die laufende App - "web-praxis" ist der Compose-Service-
// name von nginx (siehe docker-compose.yml), im internen Docker-Netz ohne
// weitere Konfiguration erreichbar (gleiches Muster wie testtool-api.php).
define('ADMIN_BASE_URL', 'http://web-praxis');

// Ruft ein bestehendes, serverseitig bereits abgesichertes Klassik-Skript
// intern per HTTP auf und reicht das Session-Cookie der aktuellen Anfrage
// weiter, damit office_login() dort denselben Benutzer erkennt. Gibt den
// rohen Text-Response zurueck (beide Zielskripte antworten mit Klartext/
// HTML-Schnipseln, nicht JSON).
function admin_call_classic($path)
{
    $cookie = $_SERVER['HTTP_COOKIE'] ?? '';
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => "Cookie: $cookie\r\n",
            'timeout' => 30,
            'ignore_errors' => true,
        ],
    ]);
    $result = @file_get_contents(ADMIN_BASE_URL . $path, false, $context);
    if ($result === false) {
        api_fail(502, 'Interner Aufruf an ' . $path . ' fehlgeschlagen');
    }
    return trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $result)));
}

function config_row_to_json($row)
{
    return [
        'id' => (int)$row[0],
        'var_name' => $row[1] ?? '',
        'var_title' => html_entity_decode((string)($row[2] !== '' && $row[2] !== null ? $row[2] : $row[1]), ENT_QUOTES, 'UTF-8'),
        'var_value' => $row[3],
        'var_default_value' => $row[4],
        'var_type' => (int)$row[5],
        'allowed_values' => $row[6] ?? '',
        'delimiter' => $row[7] ?? ':',
        'protected' => ($row[8] === 't' || $row[8] === true),
        'description' => html_entity_decode((string)($row[9] ?? ''), ENT_QUOTES, 'UTF-8'),
    ];
}

const CONFIG_COLS = "id, var_name, var_title, var_value, var_default_value, var_type, allowed_values, delimiter, protected, description";

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);
    if (!$perm['is_sysadmin']) {
        api_fail(403, 'Dieser Bereich ist nur für Systemadministratoren zugänglich');
    }

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? '';
    $id = isset($path[2]) ? (int)$path[2] : null;

    if ($module === 'config' && $method === 'GET' && $action === 'menu') {
        $db->query("SELECT DISTINCT menu_class FROM vs_config WHERE menu_class IS NOT NULL ORDER BY menu_class");
        $grouped = [];
        while ($row = $db->fetch_row()) {
            $parts = explode(':', $row[0], 2);
            $major = $parts[0];
            $minor = $parts[1] ?? '';
            if (!isset($grouped[$major])) $grouped[$major] = [];
            if (!in_array($minor, $grouped[$major], true)) $grouped[$major][] = $minor;
        }
        $db->free_result();
        $majors = array_keys($grouped);
        sort($majors, SORT_NATURAL | SORT_FLAG_CASE);
        $result = [];
        foreach ($majors as $major) {
            $minors = $grouped[$major];
            sort($minors, SORT_NATURAL | SORT_FLAG_CASE);
            $result[] = ['major' => $major, 'minors' => $minors];
        }
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } elseif ($module === 'config' && $method === 'GET' && $action === 'list') {
        $menuClass = $_GET['menu_class'] ?? '';
        $db->query_params("SELECT " . CONFIG_COLS . " FROM vs_config WHERE menu_class = $1 ORDER BY var_name", [$menuClass]);
        $result = [];
        while ($row = $db->fetch_row()) {
            $result[] = config_row_to_json($row);
        }
        $db->free_result();
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } elseif ($module === 'config' && $method === 'PUT' && $action === 'update' && $id) {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $db->query_params("SELECT protected FROM vs_config WHERE id = $1", [$id]);
        $row = $db->fetch_row();
        $db->free_result();
        if (!$row) api_fail(404, 'Config-Variable nicht gefunden');
        if ($row[0] === 't' || $row[0] === true) api_fail(403, 'Diese Variable ist schreibgeschützt');

        $value = (string)($data['value'] ?? '');
        $db->query_params("UPDATE vs_config SET var_value = $1 WHERE id = $2", [$value, $id]);
        $db->free_result();
        echo json_encode(['success' => true]);
    } elseif ($module === 'config' && $method === 'POST' && $action === 'reset' && $id) {
        $db->query_params("SELECT protected, var_default_value FROM vs_config WHERE id = $1", [$id]);
        $row = $db->fetch_row();
        $db->free_result();
        if (!$row) api_fail(404, 'Config-Variable nicht gefunden');
        if ($row[0] === 't' || $row[0] === true) api_fail(403, 'Diese Variable ist schreibgeschützt');

        $db->query_params("UPDATE vs_config SET var_value = var_default_value WHERE id = $1", [$id]);
        $db->free_result();
        echo json_encode(['success' => true, 'value' => $row[1]]);
    } elseif ($module === 'config' && $method === 'POST' && $action === 'create') {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $varName = trim((string)($data['var_name'] ?? ''));
        $menuClass = trim((string)($data['menu_class'] ?? ''));
        if ($varName === '' || $menuClass === '') {
            api_fail(422, 'Name und Menü-Kategorie sind erforderlich');
        }
        $db->query_params(
            "INSERT INTO vs_config (var_name, var_value, var_default_value, description, var_type, allowed_values, delimiter, protected, menu_class, var_title) " .
            "VALUES ($1,$2,$3,$4,$5,$6,$7,false,$8,$9) RETURNING id",
            [
                $varName,
                (string)($data['var_value'] ?? ''),
                (string)($data['var_default_value'] ?? ''),
                (string)($data['description'] ?? ''),
                (int)($data['var_type'] ?? 2),
                (string)($data['allowed_values'] ?? ''),
                (string)($data['delimiter'] ?? ':'),
                $menuClass,
                (string)($data['var_title'] ?? $varName),
            ]
        );
        if ($db->result === false) {
            api_fail(422, 'Anlegen fehlgeschlagen: ungültige Werte. Bitte Eingaben prüfen.');
        }
        $row = $db->fetch_row();
        $db->free_result();
        http_response_code(201);
        echo json_encode(['success' => true, 'id' => (int)$row[0]]);
    } elseif ($module === 'system' && $method === 'GET' && $action === 'status') {
        $twoDb = function_exists('vs_active_constring');
        $activeDb = $_SESSION['vs_active_db'] ?? null;
        echo json_encode([
            'two_db_active' => $twoDb,
            'is_demo' => $twoDb && $activeDb === 'demo',
            'active_db' => $twoDb ? ($activeDb === 'demo' ? 'Lernversion / Demo' : 'Echte Praxis-Datenbank') : 'Einzel-DB',
            'can_activate_demo' => !$twoDb && (defined('vs_dbtyp') && vs_dbtyp === '1'),
        ]);
    } elseif ($module === 'demo' && $method === 'POST' && $action === 'reset') {
        if (($_SESSION['vs_active_db'] ?? '') !== 'demo') {
            api_fail(403, 'Nur in der Lernversion/Demo-Datenbank verfügbar');
        }
        $message = admin_call_classic('/admin/reset_demo_data.php');
        echo json_encode(['success' => true, 'message' => $message]);
    } elseif ($module === 'demo' && $method === 'POST' && $action === 'activate') {
        if (function_exists('vs_active_constring')) {
            api_fail(400, 'Die Zwei-DB-Funktion ist bereits aktiv');
        }
        $message = admin_call_classic('/admin/activate_demo_access.php');
        echo json_encode(['success' => true, 'message' => $message]);
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
