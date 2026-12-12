<?php
// Modul "scilvip" der Karteikarte-API (action=scilvip/...), eingebunden von
// ../karteikarte-api.php. Login, Routing und Fehlerbehandlung liegen dort;
// $db, $perm, $user_id, $method, $action und $id kommen von dort.
if (!defined('KARTEI26_API')) { http_response_code(404); exit; }

// ========== SCILVIP (Laborauftrag an bidirektionale scil vIP-Geraete
// senden - Port von labus_functions.php::neue_laborus_scilvip_geraet()/
// neue_laborus_scilvip_auftrag(), Aktionen a_karte_add_labor_scilvip/
// scilvip2/post_ins_labor_scilvip in kartei.php) ==========
// scilvip_send_order()/scilvip_build_request_xml() (kartei/scilvip.php)
// UNVERAENDERT wiederverwendet - legt den vs_laborus-Eintrag an und
// schreibt die Auftrags-XML nach scilrequestsdir (Datei-Drop, wie beim
// GDT-Roentgen-Export - KEIN Live-Call fuers Senden selbst, nur
// scilvip_get_device_infos() (scilvip_soap_client.php) ruft live beim
// scil-vIP-LabService-SOAP-Dienst die Profilliste ab).
// 2026-08-10 portiert, 2026-08-18 gegen echte Praxis-Hardware verifiziert
// (Auftrag-Versand UND Profilabruf, siehe scilvip.php/scilvip_soap_client.php).

if ($method === 'GET' && $action === 'devices') {
    // Geraeteliste fuer die Auswahl im Formular - siehe scilvip_order_devices()
    // in kartei/scilvip.php (Kap. 5.2.2 der Interface-Doku: nur Geraete, die
    // tatsaechlich einen per XML gesendeten Auftrag entgegennehmen).
    $out = [];
    foreach (scilvip_order_devices() as $name => $info) {
        $out[] = ['device' => $name] + $info;
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
} elseif ($method === 'GET' && $action === 'device_infos') {
    $error = '';
    $infos = scilvip_get_device_infos($error);
    echo json_encode(['infos' => $infos, 'error' => $error !== '' ? $error : null], JSON_UNESCAPED_UNICODE);
} elseif ($method === 'GET' && $action === 'species') {
    // Wie in neue_laborus_scilvip_auftrag(): Tierart des Patienten
    // ermitteln, dann die scil-Species-ID dafuer (vs_tierart.scil_species_id,
    // siehe tools/sql/2026-07-20_scilvip_anbindung.sql).
    $patientId = $_GET['patient_id'] ?? null;
    if (!$patientId) api_fail(400, 'patient_id ist erforderlich');
    $db->query_params("SELECT tierart FROM vs_patient WHERE patient_id = $1", [$patientId]);
    $row = $db->fetch_row();
    $db->free_result();
    $tierart = $row ? $row[0] : '';
    $speciesId = null;
    if ($tierart !== '') {
        $db->query_params("SELECT scil_species_id FROM vs_tierart WHERE bezeichnung = $1", [$tierart]);
        $row = $db->fetch_row();
        $db->free_result();
        if ($row && $row[0] !== null) $speciesId = (int)$row[0];
    }
    echo json_encode(['tierart' => $tierart, 'species_id' => $speciesId], JSON_UNESCAPED_UNICODE);
} elseif ($method === 'POST' && $action === 'order') {
    if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $behandlungId = $data['behandlung_id'] ?? null;
    $patientId = $data['patient_id'] ?? null;
    $device = trim((string)($data['device'] ?? ''));
    $speciesId = $data['species_id'] ?? null;
    if (!$behandlungId || !$patientId || $device === '' || !$speciesId) {
        api_fail(422, 'behandlung_id, patient_id, device und species_id sind erforderlich');
    }
    $db->query_params("SELECT 1 FROM vs_behandlung WHERE behandlung_id = $1 AND patient_id = $2", [$behandlungId, $patientId]);
    $ok = $db->fetch_row();
    $db->free_result();
    if (!$ok) api_fail(422, 'Behandlung gehört nicht zu diesem Patienten');

    $description = trim((string)($data['description'] ?? ''));
    $profileName = trim((string)($data['profile_name'] ?? ''));
    $params = is_array($data['params'] ?? null) ? array_values(array_filter($data['params'], fn($p) => trim((string)$p) !== '')) : [];

    $error = '';
    $errorCode = '';
    $orderNo = scilvip_send_order($db, $behandlungId, $patientId, $device, (int)$speciesId, $description, $profileName, $params, $error, $errorCode);
    if ($orderNo === null) {
        http_response_code(500);
        echo json_encode(['error' => $error !== '' ? $error : 'Auftrag konnte nicht gesendet werden.', 'code' => $errorCode !== '' ? $errorCode : null], JSON_UNESCAPED_UNICODE);
        exit();
    }

    echo json_encode(['success' => true, 'order_no' => $orderNo], JSON_UNESCAPED_UNICODE);
// Remount-Aktionen fuer den Fall, dass scilrequestsdir/scilresultsdir
// gerade nicht beschreibbar sind (CIFS-Mount down, siehe
// docs/scilvip-cifs-mount.md) - Datei-Trigger statt direktem
// Systembefehl, weil dieser Container keinen Zugriff auf den
// Host-systemd hat (scilvip_request_remount()/scilvip_remount_status()
// in scilvip.php).
} elseif ($method === 'POST' && $action === 'remount_request') {
    if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung');
    echo json_encode(scilvip_request_remount(), JSON_UNESCAPED_UNICODE);
} elseif ($method === 'GET' && $action === 'remount_status') {
    echo json_encode(scilvip_remount_status(), JSON_UNESCAPED_UNICODE);
} elseif ($method === 'GET' && $action === 'mount_check') {
    // Proaktive Pruefung beim Oeffnen des Auftragsformulars (siehe
    // newScilvipOrder() in karteikarte-labor.js) - damit ein
    // fehlender Mount schon vor dem Ausfuellen auffaellt und nicht
    // erst beim Senden (oder schlimmer: gar nicht, siehe
    // scilvip_mount_ok() in scilvip.php).
    $ok = scilvip_mount_ok($problem);
    echo json_encode(['ok' => $ok, 'message' => $ok ? null : $problem], JSON_UNESCAPED_UNICODE);
} else {
    api_fail(400, 'Ungültige Anfrage');
}
