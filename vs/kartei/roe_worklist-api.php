<?php
/*
 *      roe_worklist-api.php
 *      REST-API fuer die Seite Röntgen-Worklist. Neben, nicht
 *      anstelle von kartei/roe_worklist.php (klassisch bleibt unveraendert).
 *
 *      Neue Einträge entstehen NICHT hier, sondern wie im Original über den
 *      "In Röntgen-Worklist aufnehmen"-Button auf der Karteikarte (siehe
 *      karteikarte-api.php::action=roentgen/worklist/{id}, legt
 *      vs_roe_worklist an und schreibt bei Bedarf die GDT-Datei). Diese Seite
 *      ist reine Übersicht/Pflege der bereits angelegten Aufträge: Liste,
 *      Detailanzeige mit Besitzer-/Patientendaten (1:1 aus
 *      roe_worklist.php::zeige_roe_worklist()), Memo bearbeiten, Löschen.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_office_inc/config.inc.php";

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';
    $id = $path[2] ?? null;

    if ($module !== 'roe_worklist') {
        api_fail(400, 'Unbekannte Ressource');
    }

    if ($method === 'GET' && $action === 'list') {
        $db->query(
            "SELECT w.roe_worklist_id, w.datum, w.bezeichnung, w.behandlung_id, w.memo, " .
            "p.name AS patient_name, bes.name AS besitzer_name, bes.vorname AS besitzer_vorname " .
            "FROM vs_roe_worklist w " .
            "JOIN vs_behandlung b ON b.behandlung_id = w.behandlung_id " .
            "JOIN vs_patient p ON p.patient_id = b.patient_id " .
            "JOIN vs_besitzer bes ON bes.besitzer_id = p.besitzer_id " .
            "ORDER BY w.roe_worklist_id ASC"
        );
        $result = [];
        while ($row = $db->fetch_array()) {
            $result[] = [
                'id' => (int)$row['roe_worklist_id'],
                'datum' => $row['datum'],
                'bezeichnung' => $row['bezeichnung'],
                'behandlung_id' => (int)$row['behandlung_id'],
                'memo' => $row['memo'],
                'patient_name' => $row['patient_name'],
                'besitzer_name' => $row['besitzer_name'],
                'besitzer_vorname' => $row['besitzer_vorname'],
            ];
        }
        $db->free_result();
        echo json_encode($result);
    } elseif ($method === 'GET' && $action === 'get' && $id) {
        // 1:1 aus zeige_roe_worklist(): Besitzer-/Patientendaten ueber die
        // Behandlung ermitteln, fuer die Detailanzeige rechts.
        $db->query_params(
            "SELECT w.roe_worklist_id, w.datum, w.bezeichnung, w.memo, w.behandlung_id, " .
            "bes.besitzer_id, bes.titel, bes.vorname, bes.name, bes.strasse, bes.plz, bes.wohnort, " .
            "p.patient_id, p.name AS patient_name, p.rasse, p.geburtstag, p.pat_ident, p.geschlecht " .
            "FROM vs_roe_worklist w " .
            "JOIN vs_behandlung b ON b.behandlung_id = w.behandlung_id " .
            "JOIN vs_patient p ON p.patient_id = b.patient_id " .
            "JOIN vs_besitzer bes ON bes.besitzer_id = p.besitzer_id " .
            "WHERE w.roe_worklist_id = $1",
            [$id]
        );
        $row = $db->fetch_array();
        $db->free_result();
        if (!$row) api_fail(404, 'Eintrag nicht gefunden');

        echo json_encode([
            'id' => (int)$row['roe_worklist_id'],
            'datum' => $row['datum'],
            'bezeichnung' => $row['bezeichnung'],
            'memo' => $row['memo'],
            'behandlung_id' => (int)$row['behandlung_id'],
            'besitzer_id' => (int)$row['besitzer_id'],
            'patient_id' => (int)$row['patient_id'],
            'besitzer_titel' => $row['titel'],
            'besitzer_vorname' => $row['vorname'],
            'besitzer_name' => $row['name'],
            'besitzer_strasse' => $row['strasse'],
            'besitzer_plz' => $row['plz'],
            'besitzer_wohnort' => $row['wohnort'],
            'patient_name' => $row['patient_name'],
            'patient_rasse' => $row['rasse'],
            'patient_geburtstag' => $row['geburtstag'],
            'patient_ident' => $row['pat_ident'],
            'patient_geschlecht' => $row['geschlecht'],
        ]);
    } elseif ($method === 'PUT' && $action === 'update' && $id) {
        // Original erlaubt nur das Memo als editierbares Feld (siehe
        // a_post_edit_roe_wl in roe_worklist.php).
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $db->query_params(
            "UPDATE vs_roe_worklist SET memo = $1 WHERE roe_worklist_id = $2",
            [(string)($data['memo'] ?? ''), $id]
        );
        if ($db->result === false) {
            api_fail(422, 'Speichern fehlgeschlagen');
        }
        $db->free_result();
        echo json_encode(['success' => true, 'id' => (int)$id]);
    } elseif ($method === 'DELETE' && $action === 'delete' && $id) {
        if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
        $db->query_params("DELETE FROM vs_roe_worklist WHERE roe_worklist_id = $1", [$id]);
        if ($db->result === false) {
            api_fail(422, 'Löschen fehlgeschlagen');
        }
        $db->free_result();
        echo json_encode(['success' => true, 'id' => (int)$id]);
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
