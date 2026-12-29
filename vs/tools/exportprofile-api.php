<?php
/*
 * REST-API fuer frei konfigurierbare CSV-Exportprofile.
 *
 * Die API erlaubt nur die Auswahl fester Datenbausteine und Felder aus
 * Vetsoft\Buchhaltung\Exportprofil. Es werden keine freien SQL-Abfragen,
 * Formeln oder Dateipfade ausgefuehrt.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php";
include_once "../vs_lib/Buchhaltung/Exporteure.php";
include_once "../vs_lib/Buchhaltung/Exportprofil.php";
include_once "../vs_office_inc/config.inc.php";

use Vetsoft\Buchhaltung\Exportprofil;

function exportprofil_version(array $row): string
{
    return md5((string)$row[1] . "\x1f" . (string)$row[2]);
}

function exportprofil_lesen(object $db, int $id): ?array
{
    $db->query_params(
        "SELECT profil_id, bezeichnung, konfiguration::text, " .
        "to_char(geaendert_am, 'YYYY-MM-DD HH24:MI:SS') " .
        "FROM vs_buchhaltung_exportprofil WHERE profil_id = $1",
        [$id]
    );
    $row = $db->fetch_row();
    $db->free_result();
    return $row ?: null;
}

function exportprofil_name_frei(object $db, string $name, int $ausserId = 0): bool
{
    $db->query_params(
        "SELECT 1 FROM vs_buchhaltung_exportprofil " .
        "WHERE lower(bezeichnung) = lower($1) AND profil_id <> $2",
        [$name, $ausserId]
    );
    $row = $db->fetch_row();
    $db->free_result();
    return !$row;
}

function exportprofil_bezeichnung(mixed $wert): string
{
    $name = trim((string)$wert);
    if ($name === '') {
        throw new \InvalidArgumentException('Eine Bezeichnung ist erforderlich');
    }
    $laenge = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
    if ($laenge > 80) {
        throw new \InvalidArgumentException('Die Bezeichnung darf höchstens 80 Zeichen lang sein');
    }
    if (preg_match('/[\r\n\x00]/', $name)) {
        throw new \InvalidArgumentException('Die Bezeichnung darf keine Zeilenumbrüche enthalten');
    }
    return $name;
}

function exportprofil_json_eingabe(): array
{
    $roh = file_get_contents('php://input');
    $data = json_decode((string)$roh, true);
    if (!is_array($data)) {
        throw new \InvalidArgumentException('Ungültige JSON-Anfrage');
    }
    return $data;
}

try {
    $db = new vs_db();
    $db->connect();
    $perm = api_require_login($db);

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';
    $id = isset($path[2]) ? (int)$path[2] : 0;

    if ($module !== 'profil') {
        api_fail(400, 'Unbekannte Ressource');
    }
    if (!$perm['can_view_umsatz']) {
        api_fail(403, 'Keine Berechtigung für Exportprofile');
    }

    if ($method === 'GET' && $action === 'meta') {
        echo json_encode(Exportprofil::metadaten(), JSON_UNESCAPED_UNICODE);
    } elseif (!Exportprofil::tabelleVorhanden($db)) {
        api_fail(503, 'Die Exportprofile sind noch nicht eingerichtet. Bitte die SQL-Migration 2026-12-29_buchhaltung_exportprofile.sql anwenden.');
    } elseif ($method === 'GET' && $action === 'list') {
        $db->query(
            "SELECT profil_id, bezeichnung, konfiguration::text, " .
            "to_char(geaendert_am, 'YYYY-MM-DD HH24:MI:SS') " .
            "FROM vs_buchhaltung_exportprofil ORDER BY lower(bezeichnung), profil_id"
        );
        $items = [];
        while ($row = $db->fetch_row()) {
            $konfiguration = json_decode((string)$row[2], true);
            if (!is_array($konfiguration)) continue;
            $items[] = [
                'id' => (int)$row[0],
                'bezeichnung' => (string)$row[1],
                'konfiguration' => $konfiguration,
                'geaendert_am' => (string)($row[3] ?? ''),
                '_version' => exportprofil_version($row),
            ];
        }
        $db->free_result();
        echo json_encode(['items' => $items], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'get' && $id > 0) {
        $row = exportprofil_lesen($db, $id);
        if (!$row) api_fail(404, 'Exportprofil nicht gefunden');
        $konfiguration = json_decode((string)$row[2], true);
        if (!is_array($konfiguration)) api_fail(500, 'Gespeicherte Profilkonfiguration ist ungültig');
        echo json_encode([
            'id' => (int)$row[0],
            'bezeichnung' => (string)$row[1],
            'konfiguration' => $konfiguration,
            'geaendert_am' => (string)($row[3] ?? ''),
            '_version' => exportprofil_version($row),
        ], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'create') {
        if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
        $data = exportprofil_json_eingabe();
        $name = exportprofil_bezeichnung($data['bezeichnung'] ?? '');
        if (!exportprofil_name_frei($db, $name)) api_fail(409, 'Ein Exportprofil mit dieser Bezeichnung existiert bereits');
        $konfiguration = Exportprofil::normalisiereKonfiguration($data['konfiguration'] ?? null);
        $json = json_encode($konfiguration, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $db->query_params(
            "INSERT INTO vs_buchhaltung_exportprofil " .
            "(bezeichnung, konfiguration, angelegt_von, geaendert_von) " .
            "VALUES ($1, $2::jsonb, $3, $3) RETURNING profil_id",
            [$name, $json, $perm['user_id']]
        );
        $row = $db->fetch_row();
        $db->free_result();
        http_response_code(201);
        echo json_encode(['id' => (int)($row[0] ?? 0), 'success' => true], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'PUT' && $action === 'update' && $id > 0) {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        $row = exportprofil_lesen($db, $id);
        if (!$row) api_fail(404, 'Exportprofil nicht gefunden');
        $data = exportprofil_json_eingabe();
        if (isset($data['_version']) && !hash_equals(exportprofil_version($row), (string)$data['_version'])) {
            api_fail(409, 'Das Exportprofil wurde inzwischen geändert. Bitte neu laden.');
        }
        $name = exportprofil_bezeichnung($data['bezeichnung'] ?? '');
        if (!exportprofil_name_frei($db, $name, $id)) api_fail(409, 'Ein Exportprofil mit dieser Bezeichnung existiert bereits');
        $konfiguration = Exportprofil::normalisiereKonfiguration($data['konfiguration'] ?? null);
        $json = json_encode($konfiguration, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $db->query_params(
            "UPDATE vs_buchhaltung_exportprofil SET bezeichnung = $1, konfiguration = $2::jsonb, " .
            "geaendert_am = now(), geaendert_von = $3 WHERE profil_id = $4",
            [$name, $json, $perm['user_id'], $id]
        );
        $db->free_result();
        echo json_encode(['id' => $id, 'success' => true], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'DELETE' && $action === 'delete' && $id > 0) {
        if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
        $db->query_params("DELETE FROM vs_buchhaltung_exportprofil WHERE profil_id = $1", [$id]);
        $db->free_result();
        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'preview') {
        $data = exportprofil_json_eingabe();
        $konfiguration = Exportprofil::normalisiereKonfiguration($data['konfiguration'] ?? null);
        $von = (string)($data['von'] ?? '');
        $bis = (string)($data['bis'] ?? '');
        $limit = (int)($data['limit'] ?? 50);
        echo json_encode(Exportprofil::vorschau($db, $konfiguration, $von, $bis, $limit), JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'export' && $id > 0) {
        $row = exportprofil_lesen($db, $id);
        if (!$row) api_fail(404, 'Exportprofil nicht gefunden');
        $konfiguration = Exportprofil::normalisiereKonfiguration(json_decode((string)$row[2], true));
        $von = (string)($_GET['von'] ?? '');
        $bis = (string)($_GET['bis'] ?? '');
        $inhalt = Exportprofil::csv($db, $konfiguration, $von, $bis);
        $dateiname = Exportprofil::dateiname((string)$row[1], $von, $bis);
        $cp1252 = $konfiguration['format']['kodierung'] === 'windows-1252';
        $db->close();
        header('Content-Type: text/csv; charset=' . ($cp1252 ? 'windows-1252' : 'utf-8'));
        header('Content-Disposition: attachment; filename="' . $dateiname . '"');
        echo $inhalt;
        exit;
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (InvalidArgumentException $e) {
    api_fail(422, $e->getMessage());
} catch (JsonException $e) {
    api_fail(400, 'Ungültige JSON-Anfrage');
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
