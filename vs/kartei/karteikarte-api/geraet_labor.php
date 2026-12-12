<?php
// Modul "geraet_labor" der Karteikarte-API (action=geraet_labor/...), eingebunden von
// ../karteikarte-api.php. Login, Routing und Fehlerbehandlung liegen dort;
// $db, $perm, $user_id, $method, $action und $id kommen von dort.
if (!defined('KARTEI26_API')) { http_response_code(404); exit; }

// ========== GERAET_LABOR (Vet-ABC-/Reflovet-Schnelleingabe, Port von
// kartei/vetabc_dialog.php + kartei/reflovet_dialog.php - jeweils ein
// Formular mit 15-18 Einzelwerten, die 2026-08-13 unerreichbar wurden:
// beide Dateien waren nur ueber labus_functions.php::show_labor() aus
// der Klassik-Karteikarte verlinkt, die mit kartei.php geloescht wurde.
// ==========

if ($method === 'POST' && $action === 'insert') {
    if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $geraet = $data['geraet'] ?? '';
    $katalog = $geraet === 'vetabc' ? VETABC_FELDER : ($geraet === 'reflovet' ? REFLOVET_FELDER : null);
    if (!$katalog) api_fail(400, 'Unbekanntes Gerät');

    $behandlungId = $data['behandlung_id'] ?? null;
    $patientId = $data['patient_id'] ?? null;
    if (!$behandlungId || !$patientId) api_fail(422, 'behandlung_id/patient_id sind erforderlich');
    $db->query_params("SELECT 1 FROM vs_behandlung WHERE behandlung_id = $1 AND patient_id = $2", [$behandlungId, $patientId]);
    $ok = $db->fetch_row();
    $db->free_result();
    if (!$ok) api_fail(422, 'Behandlung gehört nicht zu diesem Patienten');

    // vetabc_dialog.php nimmt das heutige Datum (today()), waehrend
    // reflovet_dialog.php das Datum der Behandlung uebernimmt
    // ($beh_row[0], per Hidden-Feld durchgereicht) - dieser
    // Unterschied stand schon im Original so und wird hier
    // beibehalten.
    if ($geraet === 'vetabc') {
        $datum = date('Y-m-d');
    } else {
        $db->query_params("SELECT datum FROM vs_behandlung WHERE behandlung_id = $1", [$behandlungId]);
        $behRow = $db->fetch_row();
        $db->free_result();
        $datum = $behRow ? $behRow[0] : date('Y-m-d');
    }

    $werte = $data['werte'] ?? [];
    $inserted = 0;
    foreach ($katalog as $feldKey => $def) {
        $roh = $werte[$feldKey] ?? '';
        if ($roh === '' || $roh === null) continue;
        $wert = (float)str_replace(',', '.', (string)$roh);

        $laborwertId = ensure_laborwert_katalog($db, $def);
        $computed = compute_laborus_bewertung($db, $patientId, $laborwertId, $wert);
        $bezeichnung = $computed['bezeichnung'] ?? $def['bezeichnung'];
        $einheit = $computed['einheit'] ?? $def['einheit'];
        $bewertung = $computed['bewertung'] ?? '';

        // Original-Bug beim Portieren korrigiert: reflovet_dialog.php
        // schrieb hier per Copy-Paste-Rest aus vetabc_dialog.php
        // immer den Literal 'vetabc' statt 'reflovet' in die
        // labor-Spalte (verifiziert: nirgends im Code nach
        // labor='reflovet'/'vetabc' gefiltert, also folgenlos, aber
        // trotzdem falsch) - hier korrekt $geraet.
        $db->query_params(
            "INSERT INTO vs_laborus (behandlung_id,patient_id,laborwert_id,bezeichnung,ergebnistext,wert,einheit,bewertung,labor,bemerkung,datum,user_id) " .
            "VALUES ($1,$2,$3,$4,'',$5,$6,$7,$8,'',$9,$10)",
            [$behandlungId, $patientId, $laborwertId, $bezeichnung, $wert, $einheit, $bewertung, $geraet, $datum, $perm['user_id']]
        );
        $db->free_result();
        $inserted++;
    }
    echo json_encode(['success' => true, 'inserted' => $inserted]);
} else {
    api_fail(400, 'Ungültige Anfrage');
}
