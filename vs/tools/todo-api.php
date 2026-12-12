<?php
/*
 *      todo-api.php
 *      REST-API fuer die Seite Aufgaben. Neben, nicht anstelle
 *      von tools/todo.php (klassisch bleibt unveraendert).
 *
 *      `list`: ALLE Aufgaben (nicht nur offene), sortiert nach ziel - wie
 *      die a_browse-Liste im Original (todo.php, zeige_todo()). Das
 *      Start-Dashboard-Widget (home/handle_todo_bestellung_wartezimmer.php)
 *      filtert separat auf offene Aufgaben, siehe unten.
 *
 *      erledigt_am-Sentinel (WICHTIG): unerledigte Aufgaben bekommen im
 *      Original beim Anlegen NICHT NULL, sondern das Datum '2100-12-31' -
 *      handle_todo_bestellung_wartezimmer.php (Dashboard-Widget "offene
 *      Aufgaben") filtert mit "WHERE erledigt_am > heute" darauf. Diese
 *      API uebernimmt den Sentinel 1:1, sonst zeigt das Dashboard falsche
 *      Zahlen.
 *
 *      verlauf: Append-only-Protokoll (wie vs_wartezimmer.memo in
 *      wartezimmer-api.php) - jede Anlage/Statusaenderung/jeder
 *      Zusatztext haengt eine neue Zeile an, nichts wird ueberschrieben.
 *
 *      "erledigt" ist eine Einbahnstrasse (wie im Original: das
 *      Abhaken-Checkbox-Feld existiert im Bearbeiten-Formular nur, solange
 *      die Aufgabe noch nicht erledigt ist - danach nur noch Anzeige) -
 *      ein "erledigt=false" im update-Request setzt eine bereits erledigte
 *      Aufgabe NICHT zurueck (wie im Original: dort wird erledigt_am/
 *      erledigt_durch beim Abwaehlen schlicht nicht angefasst).
 *
 *      "beschreibung" (Spalte existiert) bewusst nicht uebernommen - im
 *      Original ist das Formularfeld dafuer auskommentiert (totes Feld).
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php"; // wg. changedateformat() (field_to_json fuer 'date'-Felder)
include_once "../vs_office_inc/config.inc.php";

const TODO_SENTINEL = '2100-12-31';

function todo_row_to_item($row)
{
    // cols: todo_id(0), datum(1), bezeichnung(2), ziel(3), eingetragen_von(4),
    // prioritaet(5), ort(6), verlauf(7), erledigt_am(8), erledigt_durch(9)
    // WICHTIG: die DB-Verbindung laeuft mit "set datestyle to german"
    // (vs_db_objects.php), Postgres liefert erledigt_am also als
    // "DD.MM.YYYY" - der Sentinel-Vergleich muss deshalb NACH der
    // ISO-Konvertierung passieren, nicht auf dem rohen Rueckgabewert
    // (sonst gilt jede Zeile mit gesetztem erledigt_am faelschlich als
    // erledigt, egal ob Sentinel oder echtes Datum).
    $erledigtAmIso = field_to_json($row[8], ['type' => 'date']);
    $erledigt = $erledigtAmIso !== '' && $erledigtAmIso !== TODO_SENTINEL;
    return [
        'id' => (int)$row[0],
        'datum' => field_to_json($row[1], ['type' => 'date']),
        'bezeichnung' => $row[2] ?? '',
        'ziel' => field_to_json($row[3], ['type' => 'date']),
        'eingetragen_von' => trim($row[4] ?? ''),
        'prioritaet' => (int)$row[5],
        'ort' => $row[6] ?? '',
        'verlauf' => $row[7] ?? '',
        'erledigt' => $erledigt,
        'erledigt_am' => $erledigt ? $erledigtAmIso : null,
        'erledigt_durch' => $erledigt ? trim($row[9] ?? '') : null,
    ];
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

    if ($module !== 'todo') {
        api_fail(400, 'Unbekannte Ressource');
    }

    $cols = "todo_id, datum, bezeichnung, ziel, eingetragen_von, prioritaet, ort, verlauf, erledigt_am, erledigt_durch";

    if ($method === 'GET' && $action === 'list') {
        $db->query("SELECT $cols FROM vs_todo ORDER BY ziel");
        $result = [];
        while ($row = $db->fetch_row()) {
            $result[] = todo_row_to_item($row);
        }
        $db->free_result();
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'get' && $id) {
        $db->query_params("SELECT $cols FROM vs_todo WHERE todo_id = $1", [$id]);
        $row = $db->fetch_row();
        if (!$row) {
            $db->free_result();
            api_fail(404, 'Aufgabe nicht gefunden');
        }
        $item = todo_row_to_item($row);
        $item['_version'] = row_version($row);
        $db->free_result();
        echo json_encode($item, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'create') {
        if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $bezeichnung = trim((string)($data['bezeichnung'] ?? ''));
        if ($bezeichnung === '') api_fail(422, 'Bezeichnung ist erforderlich');
        $ziel = trim((string)($data['ziel'] ?? ''));
        if ($ziel === '') api_fail(422, 'Ziel-Datum ist erforderlich');
        $prioritaet = (int)($data['prioritaet'] ?? 2);
        $ort = (string)($data['ort'] ?? 'Praxis');
        $zusatz = trim((string)($data['zusatz'] ?? ''));
        $erledigt = !empty($data['erledigt']);

        $heute = date('d.m.Y');
        $jetzt = date('H:i');
        $verlauf = "$heute $jetzt Aufgabe wurde erstellt. [{$perm['user_name']}]\n";
        if ($zusatz !== '') {
            $verlauf .= "$heute $jetzt [{$perm['user_name']}] $zusatz\n";
        }

        $erledigtAm = TODO_SENTINEL;
        $erledigtDurch = null;
        if ($erledigt) {
            $erledigtAm = date('Y-m-d');
            $erledigtDurch = $perm['kurz'];
            $verlauf .= "$heute $jetzt [{$perm['user_name']}] hat die Aufgabe erledigt.\n";
        }

        $db->query_params(
            "INSERT INTO vs_todo (datum, bezeichnung, ziel, eingetragen_von, prioritaet, ort, verlauf, erledigt_am, erledigt_durch, user_id) " .
            "VALUES (CURRENT_DATE, $1, $2, $3, $4, $5, $6, $7, $8, $9) RETURNING todo_id",
            [$bezeichnung, $ziel, $perm['kurz'], $prioritaet, $ort, $verlauf, $erledigtAm, $erledigtDurch, $perm['user_id']]
        );
        if ($db->result === false) {
            api_fail(422, 'Anlegen fehlgeschlagen: ungültige Werte. Bitte Eingaben prüfen.');
        }
        $row = $db->fetch_row();
        $db->free_result();

        http_response_code(201);
        echo json_encode(['id' => (int)$row[0], 'success' => true]);
    } elseif ($method === 'POST' && $action === 'update' && $id) {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];

        $db->query_params("SELECT $cols FROM vs_todo WHERE todo_id = $1", [$id]);
        $current = $db->fetch_row();
        if (!$current) {
            $db->free_result();
            api_fail(404, 'Aufgabe nicht gefunden');
        }
        $db->free_result();
        if (($data['_version'] ?? null) !== row_version($current)) {
            api_fail(409, 'Der Datensatz wurde zwischenzeitlich von jemand anderem geändert. Bitte neu laden.');
        }

        $bezeichnung = trim((string)($data['bezeichnung'] ?? $current[2]));
        $ziel = trim((string)($data['ziel'] ?? '')) ?: $current[3];
        $prioritaet = (int)($data['prioritaet'] ?? $current[5]);
        $ort = (string)($data['ort'] ?? $current[6]);
        $zusatz = trim((string)($data['zusatz'] ?? ''));
        $verlauf = $current[7] ?? '';
        // Gleiche datestyle-Falle wie in todo_row_to_item() - erst nach
        // ISO-Konvertierung mit dem Sentinel vergleichen.
        $currentErledigtAmIso = field_to_json($current[8], ['type' => 'date']);
        $warErledigt = $currentErledigtAmIso !== '' && $currentErledigtAmIso !== TODO_SENTINEL;
        $sollErledigt = !empty($data['erledigt']);

        $heute = date('d.m.Y');
        $jetzt = date('H:i');
        if ($zusatz !== '') {
            $verlauf .= "$heute $jetzt [{$perm['user_name']}] $zusatz\n";
        }

        // Einbahnstrasse: nur beim UEBERGANG zu erledigt anfassen, ein
        // "erledigt=false" auf einer bereits erledigten Aufgabe setzt nichts
        // zurueck (wie im Original, siehe Kopfkommentar).
        if ($sollErledigt && !$warErledigt) {
            $db->query_params(
                "UPDATE vs_todo SET bezeichnung = $1, ziel = $2, prioritaet = $3, ort = $4, verlauf = $5, erledigt_am = CURRENT_DATE, erledigt_durch = $6 WHERE todo_id = $7",
                [$bezeichnung, $ziel, $prioritaet, $ort, $verlauf . "$heute $jetzt [{$perm['user_name']}] hat die Aufgabe erledigt.\n", $perm['kurz'], $id]
            );
        } else {
            $db->query_params(
                "UPDATE vs_todo SET bezeichnung = $1, ziel = $2, prioritaet = $3, ort = $4, verlauf = $5 WHERE todo_id = $6",
                [$bezeichnung, $ziel, $prioritaet, $ort, $verlauf, $id]
            );
        }
        if ($db->result === false) {
            api_fail(422, 'Ändern fehlgeschlagen: ungültige Werte. Bitte Eingaben prüfen.');
        }
        $db->free_result();
        echo json_encode(['success' => true]);
    } elseif ($method === 'DELETE' && $action === 'delete' && $id) {
        if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
        $db->query_params("DELETE FROM vs_todo WHERE todo_id = $1", [$id]);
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
