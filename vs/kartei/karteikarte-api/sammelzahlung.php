<?php
// Modul "sammelzahlung" der Karteikarte-API (action=sammelzahlung/...), eingebunden von
// ../karteikarte-api.php. Login, Routing und Fehlerbehandlung liegen dort;
// $db, $perm, $user_id, $method, $action und $id kommen von dort.
if (!defined('KARTEI26_API')) { http_response_code(404); exit; }

// ========== SAMMELZAHLUNG (wie behbez_dialog.php: alle offenen
// Behandlungen eines Besitzers/Patienten oder eine einzelne Behandlung,
// die noch KEINER Rechnung zugeordnet ist, direkt quittieren - reine
// Kassenfunktion, es wird KEINE Rechnung angelegt, nur vs_bezahlt-Zeilen
// (rechnung_id bleibt < 1 bzw. wird bei Quittung auf das Sentinel -1000
// gesetzt). Zu unterscheiden von "Bezahlen (Einzelabrechnung)" oben, die
// stattdessen eine normale Sammelrechnung fuer genau eine Behandlung
// anlegt.) ==========

if ($method === 'GET' && $action === 'zahlweise') {
    $db->query("SELECT kurz, bezeichnung FROM vs_zahlweise WHERE zahldialog = 1 ORDER BY reihenfolge");
    $zahlweise = [];
    while ($row = $db->fetch_row()) $zahlweise[] = ['kurz' => $row[0], 'bezeichnung' => $row[1]];
    $db->free_result();
    echo json_encode(['zahlweise' => $zahlweise], JSON_UNESCAPED_UNICODE);
} elseif ($method === 'GET' && $action === 'summen') {
    $besitzerId = $_GET['besitzer_id'] ?? null;
    if (!$besitzerId) api_fail(400, 'besitzer_id ist erforderlich');
    $patientId = $_GET['patient_id'] ?? null;
    $behandlungId = $_GET['behandlung_id'] ?? null;
    echo json_encode(sammelzahlung_service($db)->summen($besitzerId, $patientId, $behandlungId), JSON_UNESCAPED_UNICODE);
} elseif ($method === 'POST' && $action === 'insert') {
    if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $auswahl = $data['auswahl'] ?? '';
    if (!in_array($auswahl, ['bes', 'pat', 'beh'], true)) api_fail(400, 'Ungültige Auswahl');
    $besitzerId = $data['besitzer_id'] ?? null;
    $patientId = $data['patient_id'] ?? null;
    $behandlungId = $data['behandlung_id'] ?? null;
    if (!$besitzerId) api_fail(400, 'besitzer_id ist erforderlich');
    if ($auswahl === 'pat' && !$patientId) api_fail(400, 'patient_id ist erforderlich');
    if ($auswahl === 'beh' && !$behandlungId) api_fail(400, 'behandlung_id ist erforderlich');

    $datum = $data['datum'] ?? date('Y-m-d');
    $typ = $data['typ'] ?? 'B';
    $quittung = !empty($data['quittung']) ? '1' : '0';
    // auch ohne direktes Ankreuzen: alles nicht bar Bezahlte ist quittiert
    if ($typ !== 'B') $quittung = '1';
    $trans = trim((string)($data['trans'] ?? ''));
    $bemerkungFrei = trim((string)($data['bemerkung'] ?? ''));

    $time = time();
    $transText = $trans !== '' ? ' Transaktion-ID: ' . $trans : '';
    $bem = 'Kassierer: ' . $perm['kurz'] . ' Zeit: ' . date('d.m.Y H:i:s') . ' Zahlung-ID: ' . $time . $transText .
        ($bemerkungFrei !== '' ? ' ' . $bemerkungFrei : '');

    // Summenpruefung (409), Buchung je Behandlung und ab dem
    // TSE-Stichtag Signatur (Befund B11), siehe
    // SammelzahlungService::zahlen().
    $ergebnis = sammelzahlung_service($db)->zahlen($auswahl, $besitzerId, $patientId, $behandlungId,
        (float)($data['erwartete_summe'] ?? -1), $datum, $typ, $quittung, $bem, $user_id, $time,
        !empty($data['tse_ignorieren']));
    $tseFehler = $ergebnis['tse_fehler'];
    $anzahlBezahlt = $ergebnis['anzahl'];

    echo json_encode([
        'success' => true,
        'tse_fehler' => $tseFehler ?: null,
        'time_id' => $time,
        'quittung' => $quittung === '1',
        'anzahl_behandlungen' => $anzahlBezahlt,
    ], JSON_UNESCAPED_UNICODE);
} else {
    api_fail(400, 'Ungültige Anfrage');
}
