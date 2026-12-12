<?php
// Modul "position" der Rechnung-API (action=position/...), eingebunden von
// ../rechnung-api.php. Login, Routing und Fehlerbehandlung liegen dort;
// $db, $perm, $method, $action, $id und $rechnungCols kommen von dort.
if (!defined('RECHNUNG26_API')) { http_response_code(404); exit; }

if ($method === 'GET' && $action === 'list') {
    $rechnungId = $_GET['rechnung_id'] ?? null;
    if (!$rechnungId) api_fail(400, 'rechnung_id ist erforderlich');

    $db->query_params("SELECT rechnungnummer, besitzer_id FROM vs_rechnung WHERE rechnung_id = $1", [$rechnungId]);
    $rech = $db->fetch_row();
    if (!$rech) {
        $db->free_result();
        api_fail(404, 'Rechnung nicht gefunden');
    }
    $db->free_result();
    [$rechnungnummer, $besitzerId] = $rech;

    $db->query_params(
        "SELECT b.behandlung_id, b.datum, p.name, b.diagnose, b.offen, b.patient_id " .
        "FROM vs_behandlung b, vs_patient p " .
        "WHERE b.patient_id = p.patient_id AND b.rechnung_id = $1 ORDER BY p.name, b.datum",
        [$rechnungId]
    );
    $zugewiesen = [];
    while ($row = $db->fetch_row()) {
        $zugewiesen[] = [
            'id' => (int)$row[0],
            'datum' => field_to_json($row[1], ['type' => 'date']),
            'patient_name' => $row[2] ?? '',
            'diagnose' => $row[3] ?? '',
            'offen' => (float)($row[4] ?? 0),
            'patient_id' => (int)$row[5],
        ];
    }
    $db->free_result();

    // Offene, noch keiner Rechnung/Quittung zugeordnete Behandlungen
    // desselben Besitzers - wie die "unbezahlte Behandlungen"-Liste in
    // rechnung_position() (rechnung_id < 1 UND > -1000 schliesst das
    // -1000-Quittung-Sentinel aus).
    $db->query_params(
        "SELECT b.behandlung_id, b.datum, p.name, b.diagnose, b.offen " .
        "FROM vs_behandlung b, vs_patient p " .
        "WHERE b.offen > 0 AND b.rechnung_id < 1 AND b.rechnung_id > -1000 " .
        "AND b.patient_id = p.patient_id AND p.besitzer_id = $1 ORDER BY p.name, b.datum",
        [$besitzerId]
    );
    $offen = [];
    while ($row = $db->fetch_row()) {
        $offen[] = [
            'id' => (int)$row[0],
            'datum' => field_to_json($row[1], ['type' => 'date']),
            'patient_name' => $row[2] ?? '',
            'diagnose' => $row[3] ?? '',
            'offen' => (float)($row[4] ?? 0),
        ];
    }
    $db->free_result();

    $sperrStatus = rechnung_position_sperr_status($db, $rechnungId);

    echo json_encode([
        'rechnungnummer' => $rechnungnummer,
        'besitzer_id' => (int)$besitzerId,
        'zugewiesen' => $zugewiesen,
        'offen' => $offen,
        'gesperrt' => $sperrStatus['gesperrt'],
        'hinweis' => $sperrStatus['hinweis'],
    ], JSON_UNESCAPED_UNICODE);
} elseif ($method === 'POST' && $action === 'add' && $id) {
    if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
    $rechnungId = $_GET['rechnung_id'] ?? null;
    if (!$rechnungId) api_fail(400, 'rechnung_id ist erforderlich');
    $status = rechnung_position_sperr_status($db, $rechnungId);
    if ($status['gesperrt']) api_fail(422, $status['hinweis']);

    $db->query_params("SELECT rechnungnummer FROM vs_rechnung WHERE rechnung_id = $1", [$rechnungId]);
    $rn = $db->fetch_row();
    $db->free_result();
    if (!$rn) api_fail(404, 'Rechnung nicht gefunden');

    $db->query_params("SELECT text FROM vs_behandlung WHERE behandlung_id = $1", [$id]);
    $beh = $db->fetch_row();
    $db->free_result();
    if (!$beh) api_fail(404, 'Behandlung nicht gefunden');

    $memo = ($beh[0] ?? '') . "\n\r * Diese Behandlung wurde am " . date('d.m.Y') .
        " der Rechnung mit der Nummer " . $rn[0] . " zugefügt.";
    $db->query_params("UPDATE vs_behandlung SET rechnung_id = $1, text = $2 WHERE behandlung_id = $3", [$rechnungId, $memo, $id]);
    $db->free_result();
    echo json_encode(['success' => true]);
} elseif ($method === 'POST' && $action === 'remove' && $id) {
    if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
    $rechnungId = $_GET['rechnung_id'] ?? null;
    if (!$rechnungId) api_fail(400, 'rechnung_id ist erforderlich');
    $status = rechnung_position_sperr_status($db, $rechnungId);
    if ($status['gesperrt']) api_fail(422, $status['hinweis']);

    $db->query_params("SELECT rechnungnummer FROM vs_rechnung WHERE rechnung_id = $1", [$rechnungId]);
    $rn = $db->fetch_row();
    $db->free_result();
    if (!$rn) api_fail(404, 'Rechnung nicht gefunden');

    $db->query_params("SELECT text FROM vs_behandlung WHERE behandlung_id = $1 AND rechnung_id = $2", [$id, $rechnungId]);
    $beh = $db->fetch_row();
    $db->free_result();
    if (!$beh) api_fail(404, 'Behandlung ist dieser Rechnung nicht zugeordnet');

    $memo = ($beh[0] ?? '') . "\n\r * Diese Behandlung wurde am " . date('d.m.Y') .
        " von der Rechnung mit der Nummer " . $rn[0] . " entfernt.";
    $db->query_params("UPDATE vs_behandlung SET rechnung_id = '0', text = $1 WHERE behandlung_id = $2", [$memo, $id]);
    $db->free_result();
    echo json_encode(['success' => true]);
} elseif ($method === 'POST' && $action === 'add_all') {
    if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
    $rechnungId = $_GET['rechnung_id'] ?? null;
    if (!$rechnungId) api_fail(400, 'rechnung_id ist erforderlich');
    $status = rechnung_position_sperr_status($db, $rechnungId);
    if ($status['gesperrt']) api_fail(422, $status['hinweis']);

    $db->query_params("SELECT rechnungnummer, besitzer_id FROM vs_rechnung WHERE rechnung_id = $1", [$rechnungId]);
    $rn = $db->fetch_row();
    $db->free_result();
    if (!$rn) api_fail(404, 'Rechnung nicht gefunden');

    $memo = "\n\r * Diese Behandlung wurde am " . date('d.m.Y') . " zu der Rechnung mit der Nummer " . $rn[0] . " zugefügt.";
    $db->query_params(
        "UPDATE vs_behandlung SET rechnung_id = $1, text = text || $2 " .
        "WHERE offen > 0 AND rechnung_id < 1 AND rechnung_id > -1000 " .
        "AND patient_id IN (SELECT patient_id FROM vs_patient WHERE besitzer_id = $3)",
        [$rechnungId, $memo, $rn[1]]
    );
    $db->free_result();
    echo json_encode(['success' => true]);
} elseif ($method === 'POST' && $action === 'remove_all') {
    if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
    $rechnungId = $_GET['rechnung_id'] ?? null;
    if (!$rechnungId) api_fail(400, 'rechnung_id ist erforderlich');
    $status = rechnung_position_sperr_status($db, $rechnungId);
    if ($status['gesperrt']) api_fail(422, $status['hinweis']);

    $db->query_params("SELECT rechnungnummer FROM vs_rechnung WHERE rechnung_id = $1", [$rechnungId]);
    $rn = $db->fetch_row();
    $db->free_result();
    if (!$rn) api_fail(404, 'Rechnung nicht gefunden');

    $memo = "\n\r * Diese Behandlung wurde am " . date('d.m.Y') . " von der Rechnung mit der Nummer " . $rn[0] . " entfernt.";
    $db->query_params(
        "UPDATE vs_behandlung SET rechnung_id = '0', text = text || $1 WHERE rechnung_id = $2",
        [$memo, $rechnungId]
    );
    $db->free_result();
    echo json_encode(['success' => true]);
} else {
    api_fail(400, 'Ungültige Anfrage');
}
