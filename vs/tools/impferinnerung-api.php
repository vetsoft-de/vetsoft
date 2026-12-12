<?php
/*
 *      impferinnerung-api.php
 *      REST-API fuer die Seite Impferinnerungen. Neben, nicht
 *      anstelle von tools/impferinnerung.php (klassisch bleibt
 *      unveraendert).
 *
 *      Reiner Report+Aktion-Screen, KEINE eigene Tabelle/kein Formular:
 *      abgeleitet aus vs_besitzer+vs_patient+vs_patimpfung (Original:
 *      zeige_ie()) - "faellige" Impferinnerungen sind i.ie_sent<'1' UND
 *      b.impferinnerung='1' (Besitzer-Opt-in) UND i.nachimpfung im Fenster
 *      [heute, heute+ie_vorlauf] (ie_vorlauf = vs_config-Konstante, ueber
 *      config.inc.php dynamisch als PHP-Konstante verfuegbar, Default 30).
 *
 *      Platzhalter-Merge (make_ie_text() im Original) hier als eigene
 *      Funktion impferinnerung_merge_text() - bewusst NICHT die geteilte
 *      merge_placeholders() aus karteikarte-api.php erweitert
 *      (anderes Token-Set: Anrede/Briefanrede/Titel/Adresse statt
 *      Behandlungsdatum etc.).
 *
 *      KEIN Server-Mailversand (Original: a_send_this/a_send_all, nur bei
 *      konfiguriertem use_mta) - stattdessen liefert `get` einen fertigen
 *      Klartext-Body fuer einen mailto:-Link im Frontend, um jedes Risiko
 *      eines automatischen Massenversands an echte Kundenadressen
 *      auszuschliessen. `mark_sent` bleibt als einzige schreibende Aktion
 *      (entspricht a_set_ie_sent im Original).
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php"; // wg. changedateformat() (field_to_json fuer 'date'-Felder)
include_once "../vs_office_inc/config.inc.php";

// Wie make_ie_text() im Original: die per Impfungsbezeichnung (Freitext-
// Abgleich, keine FK - wie im Original) gefundene vs_impfung.ietext, sonst
// die Konfigurations-Konstante ie_standard.
function impferinnerung_merge_text($db, $besitzer, $patient, $patimpfung)
{
    $ietext = null;
    $db->query_params("SELECT ietext FROM vs_impfung WHERE bezeichnung = $1", [$patimpfung['text']]);
    $row = $db->fetch_row();
    $db->free_result();
    if ($row && trim((string)$row[0]) !== '') {
        $ietext = $row[0];
    } else {
        $ietext = defined('ie_standard') ? ie_standard : 'Erinnerung an die fällige Nachimpfung für {PATNAME}.';
    }

    $replacements = [
        '{BESNAME}' => $besitzer['name'],
        '{BESVORNAME}' => $besitzer['vorname'],
        '{BESANREDE}' => $besitzer['anrede'],
        '{BESBRIEFANREDE}' => $besitzer['briefanrede'],
        '{BESTITEL}' => $besitzer['titel'],
        '{BESSTRASSE}' => $besitzer['strasse'],
        '{BESPLZ}' => $besitzer['plz'],
        '{BESORT}' => $besitzer['wohnort'],
        '{PATNAME}' => $patient['name'],
        '{PATRASSE}' => $patient['rasse'],
        '{IMPFDATUM}' => $patimpfung['datum_dis'],
        '{NACHIMPFUNG}' => $patimpfung['nachimpfung_dis'],
        '{IMPFUNG}' => $patimpfung['text'],
    ];
    return str_replace(array_keys($replacements), array_values($replacements), $ietext);
}

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';
    $id = $path[2] ?? null;

    if ($module !== 'impferinnerung') {
        api_fail(400, 'Unbekannte Ressource');
    }

    // "heute"/"Vorlauf-Ende" per PHP statt SQL CURRENT_DATE (gleicher
    // Grund wie an anderer Stelle in dieser Session: DB-Session und PHP
    // koennen in unterschiedlichen Zeitzonen laufen).
    $vorlaufTage = defined('ie_vorlauf') ? (int)ie_vorlauf : 30;
    $heute = date('Y-m-d');
    $ende = date('Y-m-d', strtotime("+$vorlaufTage days"));

    $listeSql =
        "SELECT i.patimpfung_id, i.nachimpfung, b.name, b.vorname, b.mail, p.rasse, p.name, i.datum, i.text " .
        "FROM vs_besitzer b, vs_patient p, vs_patimpfung i " .
        "WHERE i.patient_id = p.patient_id AND p.besitzer_id = b.besitzer_id " .
        "AND b.impferinnerung = '1' AND i.ie_sent < '1' " .
        "AND i.nachimpfung <= \$1 AND i.nachimpfung >= \$2 ORDER BY i.nachimpfung";

    if ($method === 'GET' && $action === 'list') {
        $db->query_params($listeSql, [$ende, $heute]);
        $result = [];
        while ($row = $db->fetch_row()) {
            $result[] = [
                'id' => (int)$row[0],
                'nachimpfung' => field_to_json($row[1], ['type' => 'date']),
                'besitzer_name' => $row[2],
                'besitzer_vorname' => $row[3],
                'hat_email' => trim((string)($row[4] ?? '')) !== '',
                'patient_rasse' => $row[5] ?? '',
                'patient_name' => $row[6],
                'impfdatum' => field_to_json($row[7], ['type' => 'date']),
                'impfung' => $row[8],
            ];
        }
        $db->free_result();
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'get' && $id) {
        $db->query_params(
            "SELECT i.patimpfung_id, i.nachimpfung, i.datum, i.text, i.ie_sent, " .
            "b.name, b.vorname, b.anrede, b.briefanrede, b.titel, b.strasse, b.plz, b.wohnort, b.mail, " .
            "p.rasse, p.name " .
            "FROM vs_besitzer b, vs_patient p, vs_patimpfung i " .
            "WHERE i.patient_id = p.patient_id AND p.besitzer_id = b.besitzer_id AND i.patimpfung_id = $1",
            [$id]
        );
        $row = $db->fetch_row();
        $db->free_result();
        if (!$row) api_fail(404, 'Impferinnerung nicht gefunden');

        $besitzer = ['name' => $row[5] ?? '', 'vorname' => $row[6] ?? '', 'anrede' => $row[7] ?? '', 'briefanrede' => $row[8] ?? '', 'titel' => $row[9] ?? '', 'strasse' => $row[10] ?? '', 'plz' => $row[11] ?? '', 'wohnort' => $row[12] ?? ''];
        $email = trim((string)($row[13] ?? ''));
        $patient = ['rasse' => $row[14] ?? '', 'name' => $row[15] ?? ''];
        $patimpfung = [
            'text' => $row[3],
            'datum_dis' => field_to_json($row[2], ['type' => 'date']),
            'nachimpfung_dis' => field_to_json($row[1], ['type' => 'date']),
        ];

        $merged = impferinnerung_merge_text($db, $besitzer, $patient, $patimpfung);
        $isHtml = stripos($merged, '<p>') !== false || stripos($merged, '<html') !== false;

        echo json_encode([
            'id' => (int)$row[0],
            'email' => $email,
            'patient_name' => $patient['name'],
            'text_html' => $isHtml ? $merged : nl2br(htmlspecialchars($merged)),
            'text_plain' => trim(html_entity_decode(strip_tags($merged))),
            'ie_sent' => $row[4] === '1',
        ], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'mark_sent' && $id) {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        $db->query_params("SELECT 1 FROM vs_patimpfung WHERE patimpfung_id = $1", [$id]);
        $exists = $db->fetch_row();
        $db->free_result();
        if (!$exists) api_fail(404, 'Impferinnerung nicht gefunden');

        $db->query_params("UPDATE vs_patimpfung SET ie_sent = '1' WHERE patimpfung_id = $1", [$id]);
        $db->free_result();
        echo json_encode(['success' => true]);
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
