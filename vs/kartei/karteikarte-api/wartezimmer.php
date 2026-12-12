<?php
// Modul "wartezimmer" der Karteikarte-API (action=wartezimmer/...), eingebunden von
// ../karteikarte-api.php. Login, Routing und Fehlerbehandlung liegen dort;
// $db, $perm, $user_id, $method, $action und $id kommen von dort.
if (!defined('KARTEI26_API')) { http_response_code(404); exit; }

// ========== WARTEZIMMER (Status-Widget, wie besitzer_wartezimmer()
// in behandlung_functions.php / a_karte_post_change_wartezimmer in
// kartei.php) ==========
// Bewusst nur dieses Mini-Widget der Karteikarte - die eigentliche
// Wartezimmerlisten-Verwaltung (Eintragen/Entfernen/"hat Praxis
// verlassen") laeuft ueber tools/wartezimmer.php (tools/Klassik-wartezimmer.php
// Klassik ist geloescht).

if ($method === 'GET' && $action === 'status') {
    $besitzerId = $_GET['besitzer_id'] ?? null;
    if (!$besitzerId) api_fail(400, 'besitzer_id ist erforderlich');

    $db->query_params(
        "SELECT wartezimmer_id, besitzer_id, status, memo FROM vs_wartezimmer " .
        "WHERE besitzer_id = $1 AND datum = $2 AND status <> 'exit'",
        [$besitzerId, date('Y-m-d')]
    );
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row) {
        echo json_encode(['in_liste' => false]);
    } else {
        echo json_encode([
            'in_liste' => true,
            'wartezimmer_id' => (int)$row[0],
            'status' => $row[2] ?? '',
            'memo' => $row[3] ?? '',
            '_version' => row_version($row),
        ], JSON_UNESCAPED_UNICODE);
    }
} elseif ($method === 'POST' && $action === 'update') {
    if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $wartezimmerId = $data['wartezimmer_id'] ?? null;
    if (!$wartezimmerId) api_fail(400, 'wartezimmer_id ist erforderlich');

    $db->query_params(
        "SELECT wartezimmer_id, besitzer_id, status, memo FROM vs_wartezimmer WHERE wartezimmer_id = $1",
        [$wartezimmerId]
    );
    $current = $db->fetch_row();
    $db->free_result();
    if (!$current) api_fail(404, 'Wartezimmer-Eintrag nicht gefunden');
    if (($data['_version'] ?? null) !== row_version($current)) {
        api_fail(409, 'Der Datensatz wurde zwischenzeitlich von jemand anderem geändert. Bitte neu laden.');
    }

    $oldStatus = $current[2];
    $status = (string)($data['status'] ?? $oldStatus);
    $zusatz = trim((string)($data['zusatz'] ?? ''));
    $userName = $perm['user_name'];

    // Wie im Original: Statuswechsel wird als Zeile in memo protokolliert,
    // eine optionale Zusatz-Notiz wird angehaengt. Abweichend vom Original
    // (kartei.php a_karte_post_change_wartezimmer) startet die Zusatz-Notiz
    // hier IMMER von der bestehenden memo aus, nicht nur wenn sich der
    // Status geaendert hat - im Original wuerde sonst bei reiner
    // Notiz-Eingabe ohne Statuswechsel die gesamte bisherige Historie
    // durch die undefinierte $vso_memo-Variable verloren gehen.
    $memo = (string)($current[3] ?? '');
    if ($status !== $oldStatus) {
        $memo .= date('d.m.Y H:i') . ' ' . $status . '[' . $userName . ']' . chr(13);
    }
    if ($zusatz !== '') {
        $memo .= '[' . $userName . ']' . $zusatz . chr(13);
    }

    $db->query_params(
        "UPDATE vs_wartezimmer SET status = $1, memo = $2 WHERE wartezimmer_id = $3",
        [$status, $memo, $wartezimmerId]
    );
    $db->free_result();

    $db->query_params(
        "SELECT wartezimmer_id, besitzer_id, status, memo FROM vs_wartezimmer WHERE wartezimmer_id = $1",
        [$wartezimmerId]
    );
    $updated = $db->fetch_row();
    $db->free_result();

    echo json_encode([
        'success' => true,
        'status' => $updated[2] ?? '',
        'memo' => $updated[3] ?? '',
        '_version' => row_version($updated),
    ], JSON_UNESCAPED_UNICODE);
} else {
    api_fail(400, 'Ungültige Anfrage');
}
