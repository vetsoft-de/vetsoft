<?php
/*
 *      medikament-verfuegbarkeit-api.php
 *      REST-API zur seitweisen Bearbeitung von vs_medikament.verfuegbar.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_office_inc/config.inc.php";

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';

    if ($module !== 'medikament') {
        api_fail(400, 'Unbekannte Ressource');
    }

    if ($method === 'GET' && $action === 'list') {
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = (int)($_GET['per_page'] ?? 20);
        if (!in_array($perPage, [20, 50], true)) $perPage = 20;
        $q = trim((string)($_GET['q'] ?? ''));
        $offset = ($page - 1) * $perPage;

        $where = '';
        $params = [];
        if ($q !== '') {
            $params[] = '%' . $q . '%';
            $where = " WHERE (m.bezeichnung ILIKE $1 OR mt.bezeichnung ILIKE $1)";
        }

        // Eintraege ohne Bezeichnung werden in dieser Pflegeansicht ausgeblendet,
        // sobald der Massen-Schalter sie auf "nicht verfuegbar" gesetzt hat.
        // Sie werden weiterhin ueber den sauberen Stammdaten-Endpunkt verwaltet
        // und koennen nicht mehr in der Medikamentenauswahl gebucht werden.
        $namedWhere = "m.bezeichnung IS NOT NULL AND btrim(m.bezeichnung) <> ''";
        if ($where === '') {
            $where = " WHERE " . $namedWhere;
        } else {
            $where .= " AND " . $namedWhere;
        }

        $countSql = "SELECT COUNT(*) FROM vs_medikament m " .
            "LEFT JOIN vs_med_typ mt ON mt.med_typ_id = m.med_typ_id" .
            $where;
        $db->query_params($countSql, $params);
        $countRow = $db->fetch_row();
        $db->free_result();
        $total = (int)($countRow ? $countRow[0] : 0);

        $db->query(
            "SELECT COUNT(*) FROM vs_medikament " .
            "WHERE verfuegbar = '1' AND (bezeichnung IS NULL OR btrim(bezeichnung) = '')"
        );
        $unnamedRow = $db->fetch_row();
        $db->free_result();
        $unnamedAvailable = (int)($unnamedRow ? $unnamedRow[0] : 0);

        $pageCount = max(1, (int)ceil($total / $perPage));
        if ($page > $pageCount) {
            $page = $pageCount;
            $offset = ($page - 1) * $perPage;
        }

        $listParams = $params;
        $limitParam = count($listParams) + 1;
        $offsetParam = count($listParams) + 2;
        $listParams[] = $perPage;
        $listParams[] = $offset;

        $sql = "SELECT m.medikament_id, m.bezeichnung, m.verfuegbar, mt.bezeichnung AS praeparat " .
            "FROM vs_medikament m LEFT JOIN vs_med_typ mt ON mt.med_typ_id = m.med_typ_id" .
            $where .
            " ORDER BY COALESCE(mt.bezeichnung, ''), m.bezeichnung, m.medikament_id " .
            "LIMIT $" . $limitParam . " OFFSET $" . $offsetParam;
        $db->query_params($sql, $listParams);

        $items = [];
        while ($row = $db->fetch_array()) {
            $raw = $row['verfuegbar'];
            $items[] = [
                'id' => (int)$row['medikament_id'],
                'praeparat' => $row['praeparat'] ?? '',
                'bezeichnung' => $row['bezeichnung'] ?? '',
                'verfuegbar' => ($raw === '1' || $raw === 1 || $raw === true) ? '1' : '0',
            ];
        }
        $db->free_result();

        echo json_encode([
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'ohne_bezeichnung_verfuegbar' => $unnamedAvailable,
        ], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'set-ohne-bezeichnung') {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        $db->query(
            "UPDATE vs_medikament SET verfuegbar = '0' " .
            "WHERE verfuegbar = '1' AND (bezeichnung IS NULL OR btrim(bezeichnung) = '') " .
            "RETURNING medikament_id"
        );
        $updated = 0;
        while ($db->fetch_row()) $updated++;
        $db->free_result();
        echo json_encode(['success' => true, 'updated' => $updated], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'save') {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $items = is_array($data['items'] ?? null) ? $data['items'] : [];
        if (!$items) api_fail(422, 'Keine Änderungen übermittelt');

        $updated = 0;
        foreach ($items as $item) {
            $id = (int)($item['id'] ?? 0);
            $value = $item['verfuegbar'] ?? null;
            if ($id <= 0) api_fail(422, 'Ungültige Abgabeeinheit');
            if ($value === true || $value === 1 || $value === '1') {
                $stored = '1';
            } elseif ($value === false || $value === 0 || $value === '0') {
                $stored = '0';
            } else {
                api_fail(422, 'Ungültiger Verfügbarkeitswert');
            }
            $db->query_params(
                "UPDATE vs_medikament SET verfuegbar = $1 WHERE medikament_id = $2",
                [$stored, $id]
            );
            $updated++;
        }

        echo json_encode(['success' => true, 'updated' => $updated], JSON_UNESCAPED_UNICODE);
    } else {
        api_fail(400, 'Unbekannte Aktion');
    }
} catch (Throwable $e) {
    api_fail(500, 'Serverfehler', $e);
}
