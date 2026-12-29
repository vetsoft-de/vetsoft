<?php
/*
 *      rueckruf-api.php
 *      Rückrufe und Nachkontrollen für Karteikarte und Tagesbrett.
 *
 *      Ein Eintrag gehört zu einem Patienten und optional zu der Behandlung,
 *      in der er angelegt wurde. Abschließen, Wiederöffnen und Vertagen sind
 *      getrennte Vorgänge. Der Verlauf wird dabei fortgeschrieben; bereits
 *      protokollierte Aktionen werden nicht überschrieben.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_office_inc/config.inc.php";

const RUECKRUF_SELECT =
    "SELECT r.rueckruf_id, r.patient_id, r.behandlung_id, " .
    "p.name, p.tierart, p.rasse, p.tot, p.besitzer_id, b.name, b.vorname, " .
    "COALESCE(b.telefon_mobil, ''), COALESCE(b.telefon_1, ''), " .
    "to_char(r.faellig_am, 'YYYY-MM-DD'), r.grund, r.status, r.ergebnis, r.verlauf, " .
    "r.angelegt_von, to_char(r.angelegt_am, 'YYYY-MM-DD HH24:MI'), r.geaendert_am, " .
    "r.abgeschlossen_von, to_char(r.abgeschlossen_am, 'YYYY-MM-DD HH24:MI'), " .
    "to_char(h.datum, 'YYYY-MM-DD') ";

const RUECKRUF_FROM =
    "FROM vs_rueckruf r " .
    "JOIN vs_patient p ON p.patient_id = r.patient_id " .
    "JOIN vs_besitzer b ON b.besitzer_id = p.besitzer_id " .
    "LEFT JOIN vs_behandlung h ON h.behandlung_id = r.behandlung_id ";

function rueckruf_text(array $data, string $key): string
{
    $value = $data[$key] ?? '';
    return is_scalar($value) ? trim((string)$value) : '';
}

function rueckruf_datum(string $value, string $label): string
{
    $datum = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if ($datum === false || $datum->format('Y-m-d') !== $value) {
        api_fail(422, $label . ' ist kein gültiges Datum');
    }
    return $value;
}

function rueckruf_zeile(string $text, array $perm): string
{
    $name = trim((string)($perm['user_name'] ?? '')) ?: trim((string)($perm['kurz'] ?? ''));
    return date('d.m.Y H:i') . ' [' . $name . '] ' . $text . "\n";
}

function rueckruf_status_label(string $status): string
{
    return [
        'offen' => 'Offen',
        'erledigt' => 'Erledigt',
        'nicht_erreicht' => 'Nicht erreicht',
    ][$status] ?? $status;
}

function rueckruf_row_to_item(array $row): array
{
    $item = [
        'id' => (int)$row[0],
        'patient_id' => (int)$row[1],
        'behandlung_id' => $row[2] === null ? null : (int)$row[2],
        'patient_name' => $row[3] ?? '',
        'tierart' => $row[4] ?? '',
        'rasse' => $row[5] ?? '',
        'patient_tot' => trim((string)($row[6] ?? '')) === '1',
        'besitzer_id' => (int)$row[7],
        'besitzer_name' => $row[8] ?? '',
        'besitzer_vorname' => $row[9] ?? '',
        'telefon' => trim((string)($row[10] ?? '')) ?: trim((string)($row[11] ?? '')),
        'faellig_am' => $row[12] ?? '',
        'grund' => $row[13] ?? '',
        'status' => $row[14] ?? 'offen',
        'status_label' => rueckruf_status_label((string)($row[14] ?? 'offen')),
        'ergebnis' => $row[15] ?? '',
        'verlauf' => $row[16] ?? '',
        'angelegt_von' => $row[17] ?? '',
        'angelegt_am' => $row[18] ?? '',
        'abgeschlossen_von' => $row[20] ?? null,
        'abgeschlossen_am' => $row[21] ?? null,
        'behandlungsdatum' => $row[22] ?? null,
        '_version' => row_version($row),
    ];
    return $item;
}

function rueckruf_aktuell($db, int $id): array
{
    $db->query_params(RUECKRUF_SELECT . RUECKRUF_FROM . "WHERE r.rueckruf_id = $1", [$id]);
    $row = $db->fetch_row();
    if (!$row) {
        $db->free_result();
        api_fail(404, 'Rückruf nicht gefunden');
    }
    return $row;
}

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/')) ;
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';
    $id = isset($path[2]) && ctype_digit((string)$path[2]) ? (int)$path[2] : null;

    if ($module !== 'rueckruf') {
        api_fail(400, 'Unbekannte Ressource');
    }

    if ($method === 'GET' && $action === 'list') {
        $status = $_GET['status'] ?? 'offen';
        if (!in_array($status, ['offen', 'abgeschlossen'], true)) {
            api_fail(422, 'Ungültiger Statusfilter');
        }
        $patientId = null;
        if (isset($_GET['patient_id']) && $_GET['patient_id'] !== '') {
            if (!ctype_digit((string)$_GET['patient_id'])) {
                api_fail(422, 'Ungültige Patienten-ID');
            }
            $patientId = (int)$_GET['patient_id'];
        }

        if ($status === 'offen') {
            if ($patientId === null) {
                $db->query(RUECKRUF_SELECT . RUECKRUF_FROM .
                    "WHERE r.status = 'offen' ORDER BY r.faellig_am, r.rueckruf_id");
            } else {
                $db->query_params(RUECKRUF_SELECT . RUECKRUF_FROM .
                    "WHERE r.status = 'offen' AND r.patient_id = $1 ORDER BY r.faellig_am, r.rueckruf_id", [$patientId]);
            }
        } elseif ($patientId === null) {
            $db->query(RUECKRUF_SELECT . RUECKRUF_FROM .
                "WHERE r.status <> 'offen' ORDER BY r.abgeschlossen_am DESC NULLS LAST, r.rueckruf_id DESC LIMIT 100");
        } else {
            $db->query_params(RUECKRUF_SELECT . RUECKRUF_FROM .
                "WHERE r.status <> 'offen' AND r.patient_id = $1 ORDER BY r.abgeschlossen_am DESC NULLS LAST, r.rueckruf_id DESC LIMIT 100", [$patientId]);
        }

        $result = [];
        while ($row = $db->fetch_row()) {
            $result[] = rueckruf_row_to_item($row);
        }
        $db->free_result();
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'get' && $id !== null) {
        $row = rueckruf_aktuell($db, $id);
        $item = rueckruf_row_to_item($row);
        $db->free_result();
        echo json_encode($item, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'create') {
        if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
        $data = json_decode(file_get_contents('php://input'), true);
        if (!is_array($data)) $data = [];

        $patientId = isset($data['patient_id']) && is_numeric($data['patient_id']) ? (int)$data['patient_id'] : 0;
        $behandlungId = isset($data['behandlung_id']) && is_numeric($data['behandlung_id']) ? (int)$data['behandlung_id'] : null;
        if ($patientId < 1) api_fail(422, 'Patient ist erforderlich');
        if ($behandlungId !== null && $behandlungId < 1) $behandlungId = null;

        $faelligAm = rueckruf_datum(rueckruf_text($data, 'faellig_am'), 'Fälligkeitsdatum');
        $grund = rueckruf_text($data, 'grund');
        if ($grund === '') api_fail(422, 'Grund ist erforderlich');
        if (mb_strlen($grund) > 500) api_fail(422, 'Grund ist zu lang (höchstens 500 Zeichen)');

        $db->query_params('SELECT behandlung_id, patient_id FROM vs_behandlung WHERE behandlung_id = $1', [$behandlungId ?? 0]);
        $behandlung = $db->fetch_row();
        $db->free_result();
        if ($behandlungId !== null) {
            if (!$behandlung || (int)$behandlung[1] !== $patientId) {
                api_fail(422, 'Die Behandlung gehört nicht zum ausgewählten Patienten');
            }
        } else {
            $db->query_params('SELECT patient_id FROM vs_patient WHERE patient_id = $1', [$patientId]);
            $patient = $db->fetch_row();
            $db->free_result();
            if (!$patient) api_fail(404, 'Patient nicht gefunden');
        }

        $verlauf = rueckruf_zeile('Rückruf angelegt.', $perm);
        $angelegtVon = trim((string)$perm['user_name']) ?: trim((string)$perm['kurz']);
        $db->query_params(
            'INSERT INTO vs_rueckruf (patient_id, behandlung_id, faellig_am, grund, verlauf, angelegt_von) ' .
            'VALUES ($1, $2, $3, $4, $5, $6) RETURNING rueckruf_id',
            [$patientId, $behandlungId, $faelligAm, $grund, $verlauf, mb_substr($angelegtVon, 0, 100)]
        );
        if ($db->result === false) {
            error_log('vs_rueckruf insert: ' . $db->last_error());
            api_fail(422, 'Rückruf konnte nicht angelegt werden');
        }
        $row = $db->fetch_row();
        $db->free_result();
        http_response_code(201);
        echo json_encode(['id' => (int)$row[0], 'success' => true], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'status' && $id !== null) {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        $data = json_decode(file_get_contents('php://input'), true);
        if (!is_array($data)) $data = [];
        $current = rueckruf_aktuell($db, $id);
        if (!is_string($data['_version'] ?? null) || !hash_equals(row_version($current), $data['_version'])) {
            $db->free_result();
            api_fail(409, 'Der Rückruf wurde zwischenzeitlich geändert. Bitte neu laden.');
        }

        $status = rueckruf_text($data, 'status');
        if (!in_array($status, ['offen', 'erledigt', 'nicht_erreicht'], true)) {
            $db->free_result();
            api_fail(422, 'Ungültiger Status');
        }
        if ($status === $current[14]) {
            $db->free_result();
            api_fail(422, 'Der Rückruf hat diesen Status bereits');
        }

        $verlauf = (string)($current[16] ?? '');
        if ($status === 'offen') {
            $verlauf .= rueckruf_zeile('Rückruf wieder geöffnet.', $perm);
            $db->query_params(
                "UPDATE vs_rueckruf SET status = 'offen', ergebnis = '', verlauf = $1, " .
                'geaendert_am = now(), abgeschlossen_von = NULL, abgeschlossen_am = NULL ' .
                'WHERE rueckruf_id = $2',
                [$verlauf, $id]
            );
        } else {
            $ergebnis = rueckruf_text($data, 'ergebnis');
            if (mb_strlen($ergebnis) > 1000) {
                $db->free_result();
                api_fail(422, 'Ergebnis ist zu lang (höchstens 1000 Zeichen)');
            }
            $zeile = 'Als „' . rueckruf_status_label($status) . '“ abgeschlossen.';
            if ($ergebnis !== '') $zeile .= ' ' . $ergebnis;
            $verlauf .= rueckruf_zeile($zeile, $perm);
            $abgeschlossenVon = trim((string)$perm['user_name']) ?: trim((string)$perm['kurz']);
            $db->query_params(
                'UPDATE vs_rueckruf SET status = $1, ergebnis = $2, verlauf = $3, geaendert_am = now(), ' .
                "abgeschlossen_von = CASE WHEN status = 'offen' THEN $4 ELSE abgeschlossen_von END, " .
                "abgeschlossen_am = CASE WHEN status = 'offen' THEN now() ELSE abgeschlossen_am END " .
                'WHERE rueckruf_id = $5',
                [$status, $ergebnis, $verlauf, mb_substr($abgeschlossenVon, 0, 100), $id]
            );
        }
        if ($db->result === false) {
            $db->free_result();
            api_fail(422, 'Status konnte nicht geändert werden');
        }
        $db->free_result();
        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'verschieben' && $id !== null) {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        $data = json_decode(file_get_contents('php://input'), true);
        if (!is_array($data)) $data = [];
        $current = rueckruf_aktuell($db, $id);
        if (!is_string($data['_version'] ?? null) || !hash_equals(row_version($current), $data['_version'])) {
            $db->free_result();
            api_fail(409, 'Der Rückruf wurde zwischenzeitlich geändert. Bitte neu laden.');
        }
        if ($current[14] !== 'offen') {
            $db->free_result();
            api_fail(422, 'Nur offene Rückrufe können vertagt werden');
        }
        $neu = rueckruf_datum(rueckruf_text($data, 'faellig_am'), 'Neues Fälligkeitsdatum');
        $notiz = rueckruf_text($data, 'notiz');
        if (mb_strlen($notiz) > 500) {
            $db->free_result();
            api_fail(422, 'Notiz ist zu lang (höchstens 500 Zeichen)');
        }
        $alt = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$current[12]);
        $altText = $alt ? $alt->format('d.m.Y') : (string)$current[12];
        $neuText = DateTimeImmutable::createFromFormat('!Y-m-d', $neu)->format('d.m.Y');
        $zeile = 'Vertagt vom ' . $altText . ' auf den ' . $neuText . '.';
        if ($notiz !== '') $zeile .= ' ' . $notiz;
        $verlauf = (string)($current[16] ?? '') . rueckruf_zeile($zeile, $perm);
        $db->query_params(
            'UPDATE vs_rueckruf SET faellig_am = $1, verlauf = $2, geaendert_am = now() WHERE rueckruf_id = $3',
            [$neu, $verlauf, $id]
        );
        if ($db->result === false) {
            $db->free_result();
            api_fail(422, 'Rückruf konnte nicht vertagt werden');
        }
        $db->free_result();
        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'DELETE' && $action === 'delete' && $id !== null) {
        if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
        rueckruf_aktuell($db, $id);
        $db->free_result();
        $db->query_params('DELETE FROM vs_rueckruf WHERE rueckruf_id = $1', [$id]);
        if ($db->result === false) {
            $db->free_result();
            api_fail(422, 'Rückruf konnte nicht gelöscht werden');
        }
        $db->free_result();
        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
