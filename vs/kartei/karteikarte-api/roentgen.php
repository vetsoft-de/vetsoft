<?php
// Modul "roentgen" der Karteikarte-API (action=roentgen/...), eingebunden von
// ../karteikarte-api.php. Login, Routing und Fehlerbehandlung liegen dort;
// $db, $perm, $user_id, $method, $action und $id kommen von dort.
if (!defined('KARTEI26_API')) { http_response_code(404); exit; }

// ========== ROENTGEN ==========

$fields = roentgen_fields();

if ($method === 'GET' && $action === 'list') {
    $behandlungId = $_GET['behandlung_id'] ?? null;
    if (!$behandlungId) api_fail(400, 'behandlung_id ist erforderlich');

    $cols = array_merge(['roentgen_id', 'behandlung_id', 'patient_id', 'filename'], array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields));
    $db->query_params("SELECT " . implode(',', $cols) . " FROM vs_roentgen WHERE behandlung_id = $1 ORDER BY roentgen_id", [$behandlungId]);
    $result = [];
    while ($row = $db->fetch_row()) {
        $named = array_combine($cols, $row);
        $result[] = roentgen_row_to_item($named, $named['roentgen_id']);
    }
    $db->free_result();
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
} elseif ($method === 'GET' && $action === 'get' && $id) {
    $cols = array_merge(['roentgen_id', 'behandlung_id', 'patient_id', 'filename'], array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields));
    $db->query_params("SELECT " . implode(',', $cols) . " FROM vs_roentgen WHERE roentgen_id = $1", [$id]);
    $row = $db->fetch_row();
    if ($db->num_rows() < 1) {
        $db->free_result();
        api_fail(404, 'Röntgenbild nicht gefunden');
    }
    $named = array_combine($cols, $row);
    $item = roentgen_row_to_item($named, $named['roentgen_id']);
    $db->free_result();
    echo json_encode($item, JSON_UNESCAPED_UNICODE);
} elseif ($method === 'GET' && $action === 'file' && $id) {
    $db->query_params("SELECT filename, bezeichnung FROM vs_roentgen WHERE roentgen_id = $1", [$id]);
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
    require_fields($fields, $data);
    $behandlungId = $data['behandlung_id'] ?? null;
    $patientId = $data['patient_id'] ?? null;
    if (!$behandlungId || !$patientId) api_fail(422, 'behandlung_id/patient_id sind erforderlich');
    $db->query_params("SELECT 1 FROM vs_behandlung WHERE behandlung_id = $1 AND patient_id = $2", [$behandlungId, $patientId]);
    $ok = $db->fetch_row();
    $db->free_result();
    if (!$ok) api_fail(422, 'Behandlung gehört nicht zu diesem Patienten');

    $stored = handle_file_upload('file', roentgen_allowed_extensions(), 'roentgen');

    $cols = ['behandlung_id', 'patient_id', 'filename'];
    $values = [$behandlungId, $patientId, $stored];
    foreach ($fields as $name => $def) {
        $cols[] = field_column($name, $def);
        $values[] = roentgen_field_value($name, $def, $data);
    }
    $placeholders = array_map(fn($i) => '$' . ($i + 1), array_keys($cols));
    $db->query_params(
        "INSERT INTO vs_roentgen (" . implode(',', $cols) . ") VALUES (" . implode(',', $placeholders) . ") RETURNING roentgen_id",
        $values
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
    require_fields($fields, $data);

    $db->query_params("SELECT filename FROM vs_roentgen WHERE roentgen_id = $1", [$id]);
    $current = $db->fetch_row();
    if ($db->num_rows() < 1) {
        $db->free_result();
        api_fail(404, 'Röntgenbild nicht gefunden');
    }
    $db->free_result();

    $stored = handle_file_upload('file', roentgen_allowed_extensions(), 'roentgen');
    if ($stored !== null) {
        delete_stored_file($current[0]);
    } else {
        $stored = $current[0];
    }

    $sets = ['filename = $1'];
    $values = [$stored];
    $i = 2;
    foreach ($fields as $name => $def) {
        $sets[] = field_column($name, $def) . " = \$$i";
        $values[] = roentgen_field_value($name, $def, $data);
        $i++;
    }
    $values[] = $id;
    $db->query_params("UPDATE vs_roentgen SET " . implode(',', $sets) . " WHERE roentgen_id = \$$i", $values);
    $db->free_result();
    echo json_encode(['success' => true, 'id' => (int)$id]);
} elseif ($method === 'DELETE' && $action === 'delete' && $id) {
    if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
    $db->query_params("SELECT filename FROM vs_roentgen WHERE roentgen_id = $1", [$id]);
    $row = $db->fetch_row();
    $db->free_result();
    if ($row) delete_stored_file($row[0]);
    $db->query_params("DELETE FROM vs_roentgen WHERE roentgen_id = $1", [$id]);
    $db->free_result();
    echo json_encode(['success' => true, 'id' => (int)$id]);
} elseif ($method === 'POST' && $action === 'worklist' && $id) {
    if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
    $db->query_params(
        "SELECT r.behandlung_id, r.bezeichnung, p.patient_id, p.besitzer_id " .
        "FROM vs_roentgen r JOIN vs_behandlung b ON b.behandlung_id = r.behandlung_id " .
        "JOIN vs_patient p ON p.patient_id = b.patient_id WHERE r.roentgen_id = $1",
        [$id]
    );
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row) api_fail(404, 'Röntgenbild nicht gefunden');
    [$behandlungId, $bezeichnung, $patientId, $besitzerId] = $row;

    // Wie im Original (roe_functions.php's "Neuer Eintrag in die
    // Roentgen-Worklist"-Button -> roe_worklist.php
    // a_post_ins_roe_worklist): Eintrag in vs_roe_worklist anlegen.
    $db->query_params(
        "INSERT INTO vs_roe_worklist (datum, behandlung_id, memo, bezeichnung) VALUES ($1,$2,'',$3) RETURNING roe_worklist_id",
        [date('Y-m-d'), $behandlungId, $bezeichnung]
    );
    $wlRow = $db->fetch_row();
    $db->free_result();
    if (!$wlRow) api_fail(500, 'Anlegen in der Worklist fehlgeschlagen');

    // Bei digitalem Roentgen (Config-Konstante "digital", wie im
    // Original per vs_config gesetzt) zusaetzlich eine GDT-Datei fuer
    // die Geraete-Worklist schreiben - gdt_functions.php unveraendert
    // wiederverwendet (reine GDT-Protokoll-Formatierung, per
    // include_once/Klassenaufruf statt neu implementiert). In dieser
    // Umgebung ist "digital" nicht gesetzt, der Zweig bleibt also
    // inaktiv - wie im Original faellt es dann auf '0' zurueck.
    if (!defined('digital')) define('digital', '0');
    if (digital === '1') {
        include_once __DIR__ . "/../gdt_functions.php";
        $gdtSatzArtTabelle = make_gdt_satz_obj_art($besitzerId, $patientId, $id, $bezeichnung);
        $gdt = new gdt_satz('6302', $gdtSatzArtTabelle);
        $handle = fopen(gdtdir . "gdt.txt", "w");
        fwrite($handle, $gdt->make_gdt_satz_str());
        fclose($handle);
    }

    echo json_encode(['success' => true, 'roe_worklist_id' => (int)$wlRow[0]]);
} else {
    api_fail(400, 'Ungültige Anfrage');
}
