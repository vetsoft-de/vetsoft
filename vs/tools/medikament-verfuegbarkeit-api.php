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
include_once "../vs_lib/lagerbestand_lib.php";

function medikament_verfuegbarkeit_betroffene($db)
{
    $db->query("SELECT to_regclass('vs_lager_ausbuchung') IS NOT NULL");
    $regclassRow = $db->fetch_row();
    $ausbuchungVorhanden = $regclassRow && ($regclassRow[0] === true || $regclassRow[0] === 't');
    $db->free_result();

    $ausbuchungJoin = '';
    $ausbuchungSpalte = '0';
    $params = ['M', 'A'];
    if ($ausbuchungVorhanden) {
        $ausbuchungJoin =
            "LEFT JOIN (SELECT item_id, SUM(menge) AS menge " .
            "FROM vs_lager_ausbuchung WHERE typ = $3 GROUP BY item_id) x " .
            "ON x.item_id = m.medikament_id ";
        $ausbuchungSpalte = 'COALESCE(x.menge, 0)';
        $params[] = 'medikament';
    }

    $db->query_params(
        "SELECT m.medikament_id, m.bezeichnung, mt.bezeichnung AS praeparat, " .
        "(COALESCE(z.menge, 0) - COALESCE(a.menge, 0) - " . $ausbuchungSpalte . ") AS bestand " .
        "FROM vs_medikament m " .
        "LEFT JOIN vs_med_typ mt ON mt.med_typ_id = m.med_typ_id " .
        "LEFT JOIN (SELECT medikament_id, SUM(menge) AS menge FROM vs_med_zugang GROUP BY medikament_id) z " .
        "ON z.medikament_id = m.medikament_id " .
        "LEFT JOIN (" .
        "SELECT p.faktor AS medikament_id, SUM(CASE WHEN p.ziffer = '1' " .
        "THEN p.menge * COALESCE(m2.t_anteil, 1) ELSE p.menge END) AS menge " .
        "FROM vs_behposition p " .
        "JOIN vs_behandlung b ON b.behandlung_id = p.behandlung_id " .
        "JOIN vs_medikament m2 ON m2.medikament_id = p.faktor " .
        "WHERE p.typ IN ($1, $2) GROUP BY p.faktor" .
        ") a ON a.medikament_id = m.medikament_id " .
        $ausbuchungJoin .
        "WHERE m.verfuegbar = '1' " .
        "AND m.bezeichnung IS NOT NULL AND btrim(m.bezeichnung) <> '' " .
        "AND (COALESCE(z.menge, 0) - COALESCE(a.menge, 0) - " . $ausbuchungSpalte . ") > 0.000001 " .
        "ORDER BY COALESCE(mt.bezeichnung, ''), m.bezeichnung, m.medikament_id",
        $params
    );
    $rows = [];
    while ($row = $db->fetch_array()) {
        $rows[] = $row;
    }
    $db->free_result();

    $betroffen = [];
    foreach ($rows as $row) {
        $betroffen[] = [
            'id' => (int)$row['medikament_id'],
            'praeparat' => $row['praeparat'] ?? '',
            'bezeichnung' => $row['bezeichnung'] ?? '',
            'bestand' => round((float)$row['bestand'], 2),
        ];
    }
    return $betroffen;
}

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
        $betroffeneBenannte = medikament_verfuegbarkeit_betroffene($db);
        $betroffeneBenannteCount = count($betroffeneBenannte);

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

        $medikamente = [];
        while ($row = $db->fetch_array()) {
            $medikamente[] = $row;
        }
        $db->free_result();

        $items = [];
        foreach ($medikamente as $row) {
            $raw = $row['verfuegbar'];
            $bestand = lagerbestand_berechne($db, 'medikament', (int)$row['medikament_id']);
            $bestandValue = $bestand ? (float)$bestand['bestand'] : 0.0;
            $gesperrt = $raw === '1' && $bestandValue > 0;
            $items[] = [
                'id' => (int)$row['medikament_id'],
                'praeparat' => $row['praeparat'] ?? '',
                'bezeichnung' => $row['bezeichnung'] ?? '',
                'verfuegbar' => ($raw === '1' || $raw === 1 || $raw === true) ? '1' : '0',
                'bestand' => round($bestandValue, 2),
                'ausbuchung_sperre' => $gesperrt,
                'gesperrt' => $gesperrt,
                'ausbuchung_url' => $gesperrt
                    ? './lagerbestand.php?typ=medikament&item_id=' . (int)$row['medikament_id']
                    : null,
                'lagerbestand_url' => $gesperrt
                    ? './lagerbestand.php?typ=medikament&item_id=' . (int)$row['medikament_id']
                    : null,
            ];
        }

        echo json_encode([
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'ohne_bezeichnung_verfuegbar' => $unnamedAvailable,
            'betroffene_benannte_verfuegbar' => $betroffeneBenannteCount,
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

        $blocked = [];
        $allowed = [];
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
            if ($stored === '0') {
                $db->query_params(
                    "SELECT m.bezeichnung, mt.bezeichnung AS praeparat " .
                    "FROM vs_medikament m LEFT JOIN vs_med_typ mt ON mt.med_typ_id = m.med_typ_id " .
                    "WHERE m.medikament_id = $1",
                    [$id]
                );
                $med = $db->fetch_row();
                $db->free_result();
                $bezeichnung = trim((string)($med[0] ?? ''));
                if ($bezeichnung !== '') {
                    $bestand = lagerbestand_berechne($db, 'medikament', $id);
                    $bestandValue = $bestand ? (float)$bestand['bestand'] : 0.0;
                    if ($bestandValue > 0) {
                        $blocked[] = [
                            'id' => $id,
                            'praeparat' => $med[1] ?? '',
                            'bezeichnung' => $bezeichnung,
                            'bestand' => round($bestandValue, 2),
                            'ausbuchung_url' => './lagerbestand.php?typ=medikament&item_id=' . $id,
                        ];
                        continue;
                    }
                }
            }
            $allowed[] = ['id' => $id, 'stored' => $stored];
        }
        if ($blocked) {
            http_response_code(422);
            echo json_encode([
                'error' => 'Benannte Medikamente mit Bestand können nicht auf "nein" gesetzt werden. Bitte zuerst ausbuchen.',
                'blocked' => $blocked,
            ], JSON_UNESCAPED_UNICODE);
            exit();
        }

        $updated = 0;
        foreach ($allowed as $item) {
            $id = $item['id'];
            $stored = $item['stored'];
            $db->query_params(
                "UPDATE vs_medikament SET verfuegbar = $1 WHERE medikament_id = $2",
                [$stored, $id]
            );
            $updated++;
        }

        echo json_encode(['success' => true, 'updated' => $updated], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && in_array($action, ['export', 'export-blocked', 'export-csv', 'csv'], true)) {
        $betroffen = medikament_verfuegbarkeit_betroffene($db);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="medikament-verfuegbarkeit-' . date('Y-m-d') . '.csv"');
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');
        fputcsv($out, ['ID', 'Präparat', 'Abgabeeinheit', 'Bestand', 'Ausbuchungslink'], ';');
        foreach ($betroffen as $row) {
            fputcsv($out, [
                $row['id'],
                $row['praeparat'],
                $row['bezeichnung'],
                number_format($row['bestand'], 2, ',', '.'),
                './lagerbestand.php?typ=medikament&item_id=' . $row['id'],
            ], ';');
        }
        fclose($out);
    } else {
        api_fail(400, 'Unbekannte Aktion');
    }
} catch (Throwable $e) {
    api_fail(500, 'Serverfehler', $e);
}
