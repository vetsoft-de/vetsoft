<?php
/*
 *      termin-api.php
 *      REST-API fuer den Terminkalender - neues Modul, keine
 *      Klassik-Entsprechung.
 *
 *      Fuer die Besitzer-/Patientenzuordnung wird bewusst kein eigenes
 *      Suchfeld gebaut, sondern dieselben Endpunkte wie bei der
 *      Karteikarte wiederverwendet (kartei-api.php?action=besitzer/list
 *      bzw. ?action=patient/list, siehe termin.php::doBesitzerSearch()/
 *      doPatientSearch()).
 *
 *      `list`: alle Termine im angefragten Datumsbereich [von,bis]
 *      (Pflichtparameter, vom sichtbaren Kalenderausschnitt am Client
 *      abgeleitet), optional nach Behandler (ta) gefiltert.
 *      `check-overlap`: Pre-Flight-Konfliktpruefung fuer denselben
 *      Behandler am selben Tag mit ueberlappender Zeit - liefert eine
 *      Liste betroffener Termine (leer = kein Konflikt). Wird vom Client
 *      vor jedem create/update aufgerufen; bei Treffern zeigt der Client
 *      einen confirm()-Dialog (gleiches Idiom wie die bestehende
 *      Loeschbestaetigung). Der Server selbst blockiert Ueberlappungen
 *      NICHT - bewusste Doppelbuchung ist erlaubt.
 *      `create`/`update`: Optimistic-Concurrency ueber _version
 *      (row_version()), wie in jedem anderen -26-api.php.
 *
 *      Modul `abwesenheit` (vs_abwesenheit): Urlaub/Praxisschliessung als
 *      Zeitraum (von/bis), fuer die ganze Praxis (ta = NULL) oder einen
 *      einzelnen Behandler. Anders als check-overlap ist das hier eine
 *      ECHTE Sperre: termin/create und termin/update lehnen ein
 *      Datum+Behandler innerhalb einer bestehenden Abwesenheit serverseitig
 *      ab (siehe abwesenheit_block()), ohne "trotzdem speichern"-Option.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php"; // wg. changedateformat() (field_to_json fuer 'date'-Felder)
include_once "../vs_office_inc/config.inc.php";

// $row-Spaltenreihenfolge, siehe $cols weiter unten: termin_id(0),
// datum(1), start_zeit(2), dauer_min(3), besitzer_id(4), besitzer_name(5),
// besitzer_vorname(6), patient_id(7), patient_name(8), ta(9),
// terminart_id(10), terminart_bezeichnung(11), terminart_farbe(12),
// status(13), memo(14), user_id(15).
function termin_row_to_item($row)
{
    return [
        'id' => (int)$row[0],
        'datum' => field_to_json($row[1], ['type' => 'date']),
        'start_zeit' => field_to_json($row[2], ['type' => 'time']),
        'dauer_min' => (int)$row[3],
        'besitzer_id' => $row[4] !== null ? (int)$row[4] : null,
        'besitzer_name' => $row[4] !== null ? trim($row[5] . ', ' . $row[6]) : '',
        'patient_id' => $row[7] !== null ? (int)$row[7] : null,
        'patient_name' => $row[8],
        'ta' => $row[9] ?? '',
        'terminart_id' => $row[10] !== null ? (int)$row[10] : null,
        'terminart_bezeichnung' => $row[11],
        'terminart_farbe' => $row[12],
        'status' => $row[13] ?? 'geplant',
        'memo' => $row[14] ?? '',
        'user_id' => $row[15] !== null ? (int)$row[15] : null,
    ];
}

$STATUS_OPTIONS = [
    ['value' => 'geplant', 'label' => 'Geplant'],
    ['value' => 'bestaetigt', 'label' => 'Bestätigt'],
    ['value' => 'abgesagt', 'label' => 'Abgesagt'],
    ['value' => 'nicht_erschienen', 'label' => 'Nicht erschienen'],
    ['value' => 'erledigt', 'label' => 'Erledigt'],
];

function abwesenheit_row_to_item($row)
{
    return [
        'id' => (int)$row[0],
        'von' => field_to_json($row[1], ['type' => 'date']),
        'bis' => field_to_json($row[2], ['type' => 'date']),
        'ta' => $row[3] ?? '',
        'bezeichnung' => $row[4],
    ];
}

// Liefert die zuerst gefundene Abwesenheit, die $datum fuer $ta sperrt (ta ===
// '' -> nicht zugewiesener Termin, wird nur von einer praxisweiten
// Abwesenheit (ta IS NULL) blockiert, nicht von einer behandlerspezifischen -
// siehe Kopfkommentar), oder null. Wird von termin/create und termin/update
// als harte Sperre genutzt (anders als check-overlap: hier gibt es keinen
// "trotzdem speichern"-Weg).
function abwesenheit_block($db, $datum, $ta)
{
    if ($ta !== '') {
        $db->query_params(
            "SELECT abwesenheit_id, bezeichnung FROM vs_abwesenheit WHERE $1 BETWEEN von AND bis AND (ta IS NULL OR ta = $2) LIMIT 1",
            [$datum, $ta]
        );
    } else {
        $db->query_params(
            "SELECT abwesenheit_id, bezeichnung FROM vs_abwesenheit WHERE $1 BETWEEN von AND bis AND ta IS NULL LIMIT 1",
            [$datum]
        );
    }
    $row = $db->fetch_row();
    $db->free_result();
    return $row;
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

    if ($module === 'abwesenheit') {
        if ($method === 'GET' && $action === 'list') {
            $von = trim($_GET['von'] ?? '');
            $bis = trim($_GET['bis'] ?? '');
            if ($von === '' || $bis === '') api_fail(422, 'Zeitraum (von/bis) ist erforderlich');
            $db->query_params(
                "SELECT abwesenheit_id, von, bis, ta, bezeichnung FROM vs_abwesenheit " .
                "WHERE bis >= $1 AND von <= $2 ORDER BY von",
                [$von, $bis]
            );
            $result = [];
            while ($row = $db->fetch_row()) $result[] = abwesenheit_row_to_item($row);
            $db->free_result();
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'POST' && $action === 'create') {
            if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
            $data = json_decode(file_get_contents('php://input'), true) ?? [];

            $von = trim((string)($data['von'] ?? ''));
            $bis = trim((string)($data['bis'] ?? ''));
            if ($von === '' || $bis === '') api_fail(422, 'Zeitraum (von/bis) ist erforderlich');
            if ($bis < $von) api_fail(422, '"Bis" darf nicht vor "Von" liegen');
            $ta = trim((string)($data['ta'] ?? ''));
            $bezeichnung = trim((string)($data['bezeichnung'] ?? ''));
            if ($bezeichnung === '') $bezeichnung = 'Urlaub';

            $db->query_params(
                "INSERT INTO vs_abwesenheit (von, bis, ta, bezeichnung, user_id) VALUES ($1, $2, $3, $4, $5) RETURNING abwesenheit_id",
                [$von, $bis, $ta !== '' ? $ta : null, $bezeichnung, $perm['user_id']]
            );
            $row = $db->fetch_row();
            $db->free_result();

            http_response_code(201);
            echo json_encode(['id' => (int)$row[0], 'success' => true]);
        } elseif ($method === 'DELETE' && $action === 'delete' && $id) {
            if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
            $db->query_params("SELECT 1 FROM vs_abwesenheit WHERE abwesenheit_id = $1", [$id]);
            $exists = $db->fetch_row();
            $db->free_result();
            if (!$exists) api_fail(404, 'Abwesenheit nicht gefunden');

            $db->query_params("DELETE FROM vs_abwesenheit WHERE abwesenheit_id = $1", [$id]);
            $db->free_result();
            echo json_encode(['success' => true]);
        } else {
            api_fail(400, 'Ungültige Anfrage');
        }

        $db->close();
        exit();
    }

    if ($module !== 'termin') {
        api_fail(400, 'Unbekannte Ressource');
    }

    $cols = "t.termin_id, t.datum, t.start_zeit, t.dauer_min, t.besitzer_id, b.name, b.vorname, " .
        "t.patient_id, p.name, t.ta, t.terminart_id, ta_lu.bezeichnung, ta_lu.farbe, t.status, t.memo, t.user_id";
    $from = "FROM vs_termin t " .
        "LEFT JOIN vs_besitzer b ON b.besitzer_id = t.besitzer_id " .
        "LEFT JOIN vs_patient p ON p.patient_id = t.patient_id " .
        "LEFT JOIN vs_terminart ta_lu ON ta_lu.terminart_id = t.terminart_id";

    // Ermittelt, ob die gewaehlte Terminart einen Besitzer voraussetzt
    // (Standard: ja - siehe vs_terminart.ohne_besitzer, gesetzt bei
    // "Neukunde", per Stammdaten-CRUD auch fuer weitere Terminarten
    // aktivierbar).
    $besitzerErforderlich = function ($terminartId) use ($db) {
        if ($terminartId === null) return true;
        $db->query_params("SELECT ohne_besitzer FROM vs_terminart WHERE terminart_id = $1", [$terminartId]);
        $row = $db->fetch_row();
        $db->free_result();
        return !($row && $row[0] === '1');
    };

    if ($method === 'GET' && $action === 'list') {
        $von = trim($_GET['von'] ?? '');
        $bis = trim($_GET['bis'] ?? '');
        if ($von === '' || $bis === '') api_fail(422, 'Zeitraum (von/bis) ist erforderlich');
        $ta = trim($_GET['ta'] ?? '');

        if ($ta !== '') {
            $db->query_params("SELECT $cols $from WHERE t.datum BETWEEN $1 AND $2 AND t.ta = $3 ORDER BY t.datum, t.start_zeit", [$von, $bis, $ta]);
        } else {
            $db->query_params("SELECT $cols $from WHERE t.datum BETWEEN $1 AND $2 ORDER BY t.datum, t.start_zeit", [$von, $bis]);
        }
        $result = [];
        while ($row = $db->fetch_row()) {
            $result[] = termin_row_to_item($row);
        }
        $db->free_result();
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'meta') {
        // reihenfolge vor kurz: laesst z.B. die Chefin immer vorne stehen,
        // statt rein alphabetisch nach Kuerzel zu sortieren (Absprache
        // 2026-08-27, vs_user.reihenfolge).
        $db->query("SELECT kurz FROM vs_user WHERE is_tierarzt = '1' AND aktiv = '1' ORDER BY reihenfolge, kurz");
        $ta = [];
        while ($row = $db->fetch_row()) $ta[] = $row[0];
        $db->free_result();

        $db->query("SELECT terminart_id, bezeichnung, farbe, ohne_besitzer FROM vs_terminart ORDER BY bezeichnung");
        $terminarten = [];
        while ($row = $db->fetch_row()) {
            $terminarten[] = ['id' => (int)$row[0], 'bezeichnung' => $row[1], 'farbe' => $row[2], 'ohne_besitzer' => $row[3] === '1'];
        }
        $db->free_result();

        echo json_encode([
            'ta_options' => $ta,
            'terminart_options' => $terminarten,
            'status_options' => $STATUS_OPTIONS,
        ], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'get' && $id) {
        $db->query_params("SELECT $cols $from WHERE t.termin_id = $1", [$id]);
        $row = $db->fetch_row();
        if (!$row) {
            $db->free_result();
            api_fail(404, 'Termin nicht gefunden');
        }
        $item = termin_row_to_item($row);
        $item['_version'] = row_version($row);
        $db->free_result();
        echo json_encode($item, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'check-overlap') {
        $ta = trim($_GET['ta'] ?? '');
        $datum = trim($_GET['datum'] ?? '');
        $startZeit = trim($_GET['start_zeit'] ?? '');
        $dauerMin = (int)($_GET['dauer_min'] ?? 0);
        $excludeId = (int)($_GET['exclude_id'] ?? 0);

        // Kein zugewiesener Behandler -> Ueberlappung ist kein sinnvolles
        // Konzept (nicht zugewiesene Termine kollidieren nicht
        // miteinander).
        if ($ta === '' || $datum === '' || $startZeit === '' || $dauerMin < 1) {
            echo json_encode([]);
            $db->close();
            exit();
        }

        $db->query_params(
            "SELECT t.termin_id, t.start_zeit, t.dauer_min, b.name, b.vorname, p.name " .
            "FROM vs_termin t JOIN vs_besitzer b ON b.besitzer_id = t.besitzer_id LEFT JOIN vs_patient p ON p.patient_id = t.patient_id " .
            "WHERE t.ta = $1 AND t.datum = $2 AND t.termin_id <> $3 " .
            "AND t.start_zeit < ($4::time + ($5 || ' minutes')::interval) " .
            "AND (t.start_zeit + (t.dauer_min || ' minutes')::interval) > $4::time " .
            "ORDER BY t.start_zeit",
            [$ta, $datum, $excludeId, $startZeit, $dauerMin]
        );
        $result = [];
        while ($row = $db->fetch_row()) {
            $result[] = [
                'id' => (int)$row[0],
                'start_zeit' => substr((string)$row[1], 0, 5),
                'dauer_min' => (int)$row[2],
                'besitzer_name' => trim($row[3] . ', ' . $row[4]),
                'patient_name' => $row[5],
            ];
        }
        $db->free_result();
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'create') {
        if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];

        $terminartId = !empty($data['terminart_id']) ? (int)$data['terminart_id'] : null;

        $besitzerId = (int)($data['besitzer_id'] ?? 0);
        if ($besitzerId < 1) {
            if ($besitzerErforderlich($terminartId)) api_fail(422, 'Besitzer ist erforderlich');
            $besitzerId = null;
        } else {
            $db->query_params("SELECT 1 FROM vs_besitzer WHERE besitzer_id = $1", [$besitzerId]);
            $besitzerExists = $db->fetch_row();
            $db->free_result();
            if (!$besitzerExists) api_fail(422, 'Besitzer nicht gefunden');
        }
        $datum = trim((string)($data['datum'] ?? ''));
        if ($datum === '') api_fail(422, 'Datum ist erforderlich');
        $startZeit = trim((string)($data['start_zeit'] ?? ''));
        if ($startZeit === '') api_fail(422, 'Uhrzeit ist erforderlich');

        $patientId = !empty($data['patient_id']) ? (int)$data['patient_id'] : null;
        if ($patientId !== null && $besitzerId !== null) {
            $db->query_params("SELECT 1 FROM vs_patient WHERE patient_id = $1 AND besitzer_id = $2", [$patientId, $besitzerId]);
            $patientOk = $db->fetch_row();
            $db->free_result();
            if (!$patientOk) api_fail(422, 'Patient gehört nicht zu diesem Besitzer');
        } elseif ($patientId !== null) {
            $patientId = null;
        }

        $dauerMin = (int)($data['dauer_min'] ?? 15);
        if ($dauerMin < 5) $dauerMin = 15;
        $ta = trim((string)($data['ta'] ?? ''));
        $status = trim((string)($data['status'] ?? 'geplant'));
        if ($status === '') $status = 'geplant';
        $memo = trim((string)($data['memo'] ?? ''));

        $blocked = abwesenheit_block($db, $datum, $ta);
        if ($blocked) api_fail(422, 'Am ' . $datum . ' ist wegen Abwesenheit ("' . $blocked[1] . '") gesperrt.');

        $startZeitDb = preg_match('/^\d{2}:\d{2}$/', $startZeit) ? $startZeit . ':00' : $startZeit;

        $db->query_params(
            "INSERT INTO vs_termin (datum, start_zeit, dauer_min, besitzer_id, patient_id, ta, terminart_id, status, memo, user_id) " .
            "VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10) RETURNING termin_id",
            [$datum, $startZeitDb, $dauerMin, $besitzerId, $patientId, $ta !== '' ? $ta : null, $terminartId, $status, $memo, $perm['user_id']]
        );
        $row = $db->fetch_row();
        $db->free_result();

        http_response_code(201);
        echo json_encode(['id' => (int)$row[0], 'success' => true]);
    } elseif ($method === 'POST' && $action === 'update' && $id) {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];

        $db->query_params("SELECT $cols $from WHERE t.termin_id = $1", [$id]);
        $current = $db->fetch_row();
        if (!$current) {
            $db->free_result();
            api_fail(404, 'Termin nicht gefunden');
        }
        $db->free_result();
        if (($data['_version'] ?? null) !== row_version($current)) {
            api_fail(409, 'Der Datensatz wurde zwischenzeitlich von jemand anderem geändert. Bitte neu laden.');
        }

        $terminartId = !empty($data['terminart_id']) ? (int)$data['terminart_id'] : (($current[10] !== null) ? (int)$current[10] : null);

        $besitzerIdRaw = array_key_exists('besitzer_id', $data) ? $data['besitzer_id'] : $current[4];
        $besitzerId = !empty($besitzerIdRaw) ? (int)$besitzerIdRaw : null;
        if ($besitzerId === null) {
            if ($besitzerErforderlich($terminartId)) api_fail(422, 'Besitzer ist erforderlich');
        }
        $datum = trim((string)($data['datum'] ?? '')) ?: (string)$current[1];
        $startZeit = trim((string)($data['start_zeit'] ?? ''));
        if ($startZeit === '') api_fail(422, 'Uhrzeit ist erforderlich');
        $startZeitDb = preg_match('/^\d{2}:\d{2}$/', $startZeit) ? $startZeit . ':00' : $startZeit;

        $patientId = !empty($data['patient_id']) ? (int)$data['patient_id'] : null;
        if ($patientId !== null && $besitzerId !== null) {
            $db->query_params("SELECT 1 FROM vs_patient WHERE patient_id = $1 AND besitzer_id = $2", [$patientId, $besitzerId]);
            $patientOk = $db->fetch_row();
            $db->free_result();
            if (!$patientOk) api_fail(422, 'Patient gehört nicht zu diesem Besitzer');
        } elseif ($patientId !== null) {
            $patientId = null;
        }

        $dauerMin = (int)($data['dauer_min'] ?? 15);
        if ($dauerMin < 5) $dauerMin = 15;
        $ta = trim((string)($data['ta'] ?? ''));
        $status = trim((string)($data['status'] ?? 'geplant'));
        if ($status === '') $status = 'geplant';
        $memo = trim((string)($data['memo'] ?? ''));

        // Nur bei tatsaechlicher Verschiebung auf Datum/Behandler pruefen -
        // ein laengst bestehender Termin, der erst nachtraeglich durch eine
        // neu eingetragene Abwesenheit "eingeholt" wurde, muss sich sonst
        // (z.B. Status auf "abgesagt") nicht mehr bearbeiten lassen.
        // $current[1] kommt roh aus der DB (TT.MM.JJJJ, "set datestyle to
        // german" in vs_db::connect()) - erst ueber field_to_json() auf
        // dasselbe ISO-Format wie $datum (aus dem Request-Body) normalisieren,
        // sonst "aendert" sich das Datum bei jedem Update scheinbar immer.
        if ($datum !== field_to_json($current[1], ['type' => 'date']) || $ta !== ($current[9] ?? '')) {
            $blocked = abwesenheit_block($db, $datum, $ta);
            if ($blocked) api_fail(422, 'Am ' . $datum . ' ist wegen Abwesenheit ("' . $blocked[1] . '") gesperrt.');
        }

        $db->query_params(
            "UPDATE vs_termin SET datum = $1, start_zeit = $2, dauer_min = $3, besitzer_id = $4, patient_id = $5, " .
            "ta = $6, terminart_id = $7, status = $8, memo = $9, geaendert_am = now() WHERE termin_id = $10",
            [$datum, $startZeitDb, $dauerMin, $besitzerId, $patientId, $ta !== '' ? $ta : null, $terminartId, $status, $memo, $id]
        );
        $db->free_result();
        echo json_encode(['success' => true]);
    } elseif ($method === 'DELETE' && $action === 'delete' && $id) {
        if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
        $db->query_params("SELECT 1 FROM vs_termin WHERE termin_id = $1", [$id]);
        $exists = $db->fetch_row();
        $db->free_result();
        if (!$exists) api_fail(404, 'Termin nicht gefunden');

        $db->query_params("DELETE FROM vs_termin WHERE termin_id = $1", [$id]);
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
