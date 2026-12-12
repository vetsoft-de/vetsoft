<?php
// Modul "laborus" der Karteikarte-API (action=laborus/...), eingebunden von
// ../karteikarte-api.php. Login, Routing und Fehlerbehandlung liegen dort;
// $db, $perm, $user_id, $method, $action und $id kommen von dort.
if (!defined('KARTEI26_API')) { http_response_code(404); exit; }

// ========== LABORUS (Labor, nur manuelle Werteingabe) ==========

$fields = laborus_fields();

if ($method === 'GET' && $action === 'list') {
    $behandlungId = $_GET['behandlung_id'] ?? null;
    if (!$behandlungId) api_fail(400, 'behandlung_id ist erforderlich');

    $cols = array_merge(['laborus_id', 'behandlung_id', 'patient_id'], array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields));
    $displayCols = array_merge($cols, ['bezeichnung', 'einheit', 'bewertung']);
    $db->query_params("SELECT " . implode(',', $displayCols) . " FROM vs_laborus WHERE behandlung_id = $1 ORDER BY datum, laborus_id", [$behandlungId]);
    $result = [];
    while ($row = $db->fetch_row()) {
        $named = array_combine($displayCols, $row);
        $item = row_to_item($named, $named['laborus_id'], $fields);
        $item['bezeichnung'] = $named['bezeichnung'] ?? '';
        $item['einheit'] = $named['einheit'] ?? '';
        $item['bewertung'] = $named['bewertung'] ?? '';
        // _version aus denselben Spalten wie get()/update() (ohne die 3
        // zusaetzlichen Anzeige-Spalten) - siehe Kommentar bei
        // behposition/list fuer die Begruendung.
        $item['_version'] = row_version(array_slice($row, 0, count($cols)));
        $result[] = $item;
    }
    $db->free_result();
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
} elseif ($method === 'GET' && $action === 'get' && $id) {
    $cols = array_merge(['laborus_id', 'behandlung_id', 'patient_id'], array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields));
    $db->query_params("SELECT " . implode(',', $cols) . " FROM vs_laborus WHERE laborus_id = $1", [$id]);
    $row = $db->fetch_row();
    if ($db->num_rows() < 1) {
        $db->free_result();
        api_fail(404, 'Laborwert nicht gefunden');
    }
    $named = array_combine($cols, $row);
    $item = row_to_item($named, $named['laborus_id'], $fields);
    $item['_version'] = row_version($row);
    $db->free_result();
    echo json_encode($item, JSON_UNESCAPED_UNICODE);
} elseif ($method === 'POST' && $action === 'create') {
    if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    require_fields($fields, $data);
    $behandlungId = $data['behandlung_id'] ?? null;
    $patientId = $data['patient_id'] ?? null;
    if (!$behandlungId || !$patientId) api_fail(422, 'behandlung_id/patient_id sind erforderlich');
    $db->query_params("SELECT 1 FROM vs_behandlung WHERE behandlung_id = $1 AND patient_id = $2", [$behandlungId, $patientId]);
    $ok = $db->fetch_row();
    $db->free_result();
    if (!$ok) api_fail(422, 'Behandlung gehört nicht zu diesem Patienten');

    $laborwertId = (int)field_from_request($data['laborwert_id'] ?? null, $fields['laborwert_id']);
    $wert = field_from_request($data['wert'] ?? null, $fields['wert']);
    $computed = compute_laborus_bewertung($db, $patientId, $laborwertId, $wert);
    if (!$computed) api_fail(422, 'Laborwert nicht gefunden');

    $datum = field_from_request($data['datum'] ?? null, $fields['datum']);
    $ergebnistext = field_from_request($data['ergebnistext'] ?? null, $fields['ergebnistext']);
    $labor = field_from_request($data['labor'] ?? null, $fields['labor']);
    $bemerkung = field_from_request($data['bemerkung'] ?? null, $fields['bemerkung']);

    $db->query_params(
        "INSERT INTO vs_laborus (behandlung_id,patient_id,laborwert_id,bezeichnung,ergebnistext,wert,einheit,bewertung,labor,bemerkung,datum) " .
        "VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9,$10,$11) RETURNING laborus_id",
        [$behandlungId, $patientId, $laborwertId, $computed['bezeichnung'], $ergebnistext, $wert, $computed['einheit'], $computed['bewertung'], $labor, $bemerkung, $datum]
    );
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row) api_fail(500, 'Anlegen fehlgeschlagen');

    http_response_code(201);
    echo json_encode(['id' => (int)$row[0], 'success' => true]);
} elseif ($method === 'PUT' && $action === 'update' && $id) {
    if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    require_fields($fields, $data);

    $cols = array_merge(['laborus_id', 'behandlung_id', 'patient_id'], array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields));
    $db->query_params("SELECT " . implode(',', $cols) . " FROM vs_laborus WHERE laborus_id = $1", [$id]);
    $current = $db->fetch_row();
    if ($db->num_rows() < 1) {
        $db->free_result();
        api_fail(404, 'Laborwert nicht gefunden');
    }
    $patientId = $current[array_search('patient_id', $cols)];
    $db->free_result();
    if (($data['_version'] ?? null) !== row_version($current)) {
        api_fail(409, 'Der Datensatz wurde zwischenzeitlich von jemand anderem geändert. Bitte neu laden.');
    }

    $laborwertId = (int)field_from_request($data['laborwert_id'] ?? null, $fields['laborwert_id']);
    $wert = field_from_request($data['wert'] ?? null, $fields['wert']);
    $computed = compute_laborus_bewertung($db, $patientId, $laborwertId, $wert);
    if (!$computed) api_fail(422, 'Laborwert nicht gefunden');

    $datum = field_from_request($data['datum'] ?? null, $fields['datum']);
    $ergebnistext = field_from_request($data['ergebnistext'] ?? null, $fields['ergebnistext']);
    $labor = field_from_request($data['labor'] ?? null, $fields['labor']);
    $bemerkung = field_from_request($data['bemerkung'] ?? null, $fields['bemerkung']);

    $db->query_params(
        "UPDATE vs_laborus SET datum=$1, laborwert_id=$2, bezeichnung=$3, ergebnistext=$4, wert=$5, einheit=$6, bewertung=$7, labor=$8, bemerkung=$9 " .
        "WHERE laborus_id = $10",
        [$datum, $laborwertId, $computed['bezeichnung'], $ergebnistext, $wert, $computed['einheit'], $computed['bewertung'], $labor, $bemerkung, $id]
    );
    $db->free_result();
    echo json_encode(['success' => true, 'id' => (int)$id]);
} elseif ($method === 'DELETE' && $action === 'delete' && $id) {
    if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
    $db->query_params("DELETE FROM vs_laborus WHERE laborus_id = $1", [$id]);
    $db->free_result();
    echo json_encode(['success' => true, 'id' => (int)$id]);
} else {
    api_fail(400, 'Ungültige Anfrage');
}
