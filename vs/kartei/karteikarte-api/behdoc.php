<?php
// Modul "behdoc" der Karteikarte-API (action=behdoc/...), eingebunden von
// ../karteikarte-api.php. Login, Routing und Fehlerbehandlung liegen dort;
// $db, $perm, $user_id, $method, $action und $id kommen von dort.
if (!defined('KARTEI26_API')) { http_response_code(404); exit; }

// ========== BEHDOC ==========

if ($method === 'GET' && $action === 'list') {
    $behandlungId = $_GET['behandlung_id'] ?? null;
    if (!$behandlungId) api_fail(400, 'behandlung_id ist erforderlich');

    $db->query_params(
        "SELECT behdoc_id, behandlung_id, patient_id, bezeichnung, memo, filename " .
        "FROM vs_behdoc WHERE behandlung_id = $1 ORDER BY behdoc_id", [$behandlungId]
    );
    $result = [];
    while ($row = $db->fetch_row()) {
        $result[] = behdoc_row_to_item($row);
    }
    $db->free_result();
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
} elseif ($method === 'GET' && $action === 'get' && $id) {
    $db->query_params(
        "SELECT behdoc_id, behandlung_id, patient_id, bezeichnung, memo, filename FROM vs_behdoc WHERE behdoc_id = $1",
        [$id]
    );
    $row = $db->fetch_row();
    if ($db->num_rows() < 1) {
        $db->free_result();
        api_fail(404, 'Dokument nicht gefunden');
    }
    $item = behdoc_row_to_item($row);
    $db->free_result();
    echo json_encode($item, JSON_UNESCAPED_UNICODE);
} elseif ($method === 'GET' && $action === 'file' && $id) {
    $db->query_params("SELECT filename, bezeichnung FROM vs_behdoc WHERE behdoc_id = $1", [$id]);
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row || !$row[0] || !file_exists(datadir . $row[0])) {
        api_fail(404, 'Datei nicht gefunden');
    }
    $ext = strtolower(pathinfo($row[0], PATHINFO_EXTENSION));
    $mimeMap = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif',
        'pdf' => 'application/pdf',
    ];
    header('Content-Type: ' . ($mimeMap[$ext] ?? 'application/octet-stream'));
    header('Content-Disposition: inline; filename="' . rawurlencode($row[1] . '.' . $ext) . '"');
    header('Content-Length: ' . filesize(datadir . $row[0]));
    $db->close();
    readfile(datadir . $row[0]);
    exit();
} elseif ($method === 'POST' && $action === 'create') {
    if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
    $data = $_POST;
    $fields = behdoc_fields();
    require_fields($fields, $data);

    $behandlungId = $data['behandlung_id'] ?? null;
    $patientId = $data['patient_id'] ?? null;
    if (!$behandlungId || !$patientId) api_fail(422, 'behandlung_id/patient_id sind erforderlich');
    $db->query_params("SELECT 1 FROM vs_behandlung WHERE behandlung_id = $1 AND patient_id = $2", [$behandlungId, $patientId]);
    $ok = $db->fetch_row();
    $db->free_result();
    if (!$ok) api_fail(422, 'Behandlung gehört nicht zu diesem Patienten');

    $berichtDatum = $data['bericht_datum'] ?? null;
    $datumSpalte = '';
    $datumParameter = '';
    if ($berichtDatum !== null) {
        if (!is_string($berichtDatum) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $berichtDatum, $teile)
                || !checkdate((int)$teile[2], (int)$teile[3], (int)$teile[1])) {
            api_fail(422, 'Ungültiges Berichtsdatum.');
        }
        $db->query("SELECT 1 FROM pg_attribute WHERE attrelid='vs_behdoc'::regclass
                    AND attname='bericht_datum' AND NOT attisdropped");
        $vorhanden = $db->fetch_row();
        $db->free_result();
        if (!$vorhanden) {
            $db->query(file_get_contents(__DIR__ . '/../../tools/sql/2026-12-18_vs_bericht.sql'));
            if (!$db->result) api_fail(500, 'Bitte die SQL-Migration für das Berichtsdatum ausführen.');
        }
        $datumSpalte = ', bericht_datum';
        $datumParameter = ', $6';
    }

    $stored = handle_file_upload('file', behdoc_allowed_extensions(), 'behdoc');

    $werte = [$behandlungId, $patientId, $data['bezeichnung'], $data['memo'] ?? '', $stored];
    if ($berichtDatum !== null) $werte[] = $berichtDatum;
    $db->query_params(
        "INSERT INTO vs_behdoc (behandlung_id, patient_id, bezeichnung, memo, filename$datumSpalte) VALUES ($1,$2,$3,$4,$5$datumParameter) RETURNING behdoc_id",
        $werte
    );
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row) {
        delete_stored_file($stored);
        api_fail(500, 'Anlegen fehlgeschlagen');
    }
    http_response_code(201);
    echo json_encode(['id' => (int)$row[0], 'success' => true]);
} elseif ($method === 'POST' && $action === 'update' && $id) {
    if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
    $data = $_POST;
    $fields = behdoc_fields();
    require_fields($fields, $data);

    $db->query_params("SELECT filename FROM vs_behdoc WHERE behdoc_id = $1", [$id]);
    $current = $db->fetch_row();
    if ($db->num_rows() < 1) {
        $db->free_result();
        api_fail(404, 'Dokument nicht gefunden');
    }
    $db->free_result();

    $stored = handle_file_upload('file', behdoc_allowed_extensions(), 'behdoc');
    if ($stored !== null) {
        delete_stored_file($current[0]);
    } else {
        $stored = $current[0];
    }

    $db->query_params(
        "UPDATE vs_behdoc SET bezeichnung = $1, memo = $2, filename = $3 WHERE behdoc_id = $4",
        [$data['bezeichnung'], $data['memo'] ?? '', $stored, $id]
    );
    $db->free_result();
    echo json_encode(['success' => true, 'id' => (int)$id]);
} elseif ($method === 'DELETE' && $action === 'delete' && $id) {
    if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
    $db->query_params("SELECT filename FROM vs_behdoc WHERE behdoc_id = $1", [$id]);
    $row = $db->fetch_row();
    $db->free_result();
    if ($row) delete_stored_file($row[0]);
    $db->query_params("DELETE FROM vs_behdoc WHERE behdoc_id = $1", [$id]);
    $db->free_result();
    echo json_encode(['success' => true, 'id' => (int)$id]);
} elseif ($method === 'GET' && $action === 'merge-mustertext') {
    $mustertextId = $_GET['mustertext_id'] ?? null;
    $besitzerId = $_GET['besitzer_id'] ?? null;
    $patientId = $_GET['patient_id'] ?? null;
    $behandlungId = $_GET['behandlung_id'] ?? null;
    if (!$mustertextId) api_fail(400, 'mustertext_id ist erforderlich');

    $db->query_params("SELECT text, datapath FROM vs_mustertext WHERE mustertext_id = $1", [$mustertextId]);
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row) api_fail(404, 'Mustertext nicht gefunden');

    $merged = merge_placeholders($db, $besitzerId, $patientId, $behandlungId, $row[0] ?? '');
    $merged = str_replace('{PATH}', $row[1] ?? '', $merged);
    echo json_encode(['text' => $merged], JSON_UNESCAPED_UNICODE);
} else {
    api_fail(400, 'Ungültige Anfrage');
}
