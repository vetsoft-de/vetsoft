<?php
/*
 *      bestellung-api.php
 *      REST-API fuer die Bestellungsverwaltung. 2026-08-10: die Klassik
 *      (tools/bestellung.php) wurde geloescht.
 *
 *      lieferant_id statt Namens-String: siehe Migration
 *      tools/sql/2026-07-23_bestellung_lieferant_id.sql. Das alte
 *      lieferant-Textfeld (NOT NULL, nur wegen der mittlerweile geloeschten
 *      Klassik-Anzeige gebraucht) wurde per
 *      tools/sql/2026-08-13_bestellung_drop_lieferant_text.sql entfernt;
 *      der Name kommt jetzt per LEFT JOIN auf vs_lieferant.
 *
 *      bestelltext ist - anders als vs_todo.verlauf/vs_wartezimmer.memo -
 *      DIREKT frei editierbar (kein Append-only-Protokoll). Automatisch
 *      angehaengt wird nur beim Uebergang zu "erledigt" (wie im Original,
 *      a_post_ins/a_post_edit) und bei "Schnell hinzufügen" aus dem
 *      Katalog (wie im Original, a_insert_*).
 *
 *      Statuswechsel 0(wartet)->1(bestellt): setzt datum_bestellt=heute,
 *      bestellt_durch=Kuerzel, haengt eine Audit-Zeile an bestelltext an -
 *      wie im Original. Status 2 (geliefert)/3 (anderer) werden nur per
 *      direkter Statusauswahl gesetzt, ohne Sonderlogik (wie im Original).
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php"; // wg. changedateformat() (field_to_json fuer 'date'-Felder)
include_once "../vs_office_inc/config.inc.php";
include_once "bestellung-config.php";

function bestellung_row_to_item($row)
{
    // cols: bestellung_id(0), datum_erstellt(1), datum_ziel(2), datum_bestellt(3),
    // bestellt_durch(4), bestelltext(5), datum_lieferung(6), bemerkung(7),
    // bestellart(8), status(9), lieferant_id(10), lieferant_name(11 - via JOIN vs_lieferant)
    return [
        'id' => (int)$row[0],
        'datum_erstellt' => field_to_json($row[1], ['type' => 'date']),
        'datum_ziel' => field_to_json($row[2], ['type' => 'date']),
        'datum_bestellt' => field_to_json($row[3], ['type' => 'date']),
        'bestellt_durch' => trim($row[4] ?? ''),
        'bestelltext' => $row[5] ?? '',
        'datum_lieferung' => field_to_json($row[6], ['type' => 'date']),
        'bemerkung' => $row[7] ?? '',
        'bestellart' => $row[8] ?? '',
        'status' => (int)$row[9],
        'lieferant_id' => $row[10] !== null ? (int)$row[10] : null,
        'lieferant_name' => $row[11] ?? '',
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

    if ($module !== 'bestellung') {
        api_fail(400, 'Unbekannte Ressource');
    }

    $cols = "b.bestellung_id, b.datum_erstellt, b.datum_ziel, b.datum_bestellt, b.bestellt_durch, b.bestelltext, b.datum_lieferung, b.bemerkung, b.bestellart, b.status, b.lieferant_id, l.name";
    $fromSql = "FROM vs_bestellung b LEFT JOIN vs_lieferant l ON l.lieferant_id = b.lieferant_id";

    if ($method === 'GET' && $action === 'list') {
        $db->query("SELECT $cols $fromSql ORDER BY b.datum_ziel");
        $result = [];
        while ($row = $db->fetch_row()) {
            $result[] = bestellung_row_to_item($row);
        }
        $db->free_result();
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'get' && $id) {
        $db->query_params("SELECT $cols $fromSql WHERE b.bestellung_id = $1", [$id]);
        $row = $db->fetch_row();
        if (!$row) {
            $db->free_result();
            api_fail(404, 'Bestellung nicht gefunden');
        }
        $item = bestellung_row_to_item($row);
        $item['_version'] = row_version($row);
        $db->free_result();

        // Lieferanten-Kontaktinfo fuer die mailto:-Aktion im Frontend (wie
        // firmeninfo() im Original).
        if ($item['lieferant_id']) {
            $db->query_params("SELECT email, bestelltelefon, www, portofrei, kundennummer FROM vs_lieferant WHERE lieferant_id = $1", [$item['lieferant_id']]);
            $l = $db->fetch_row();
            $db->free_result();
            $item['lieferant_kontakt'] = $l ? [
                'email' => $l[0] ?? '', 'bestelltelefon' => $l[1] ?? '', 'www' => $l[2] ?? '',
                'portofrei' => $l[3] !== null ? (float)$l[3] : 0, 'kundennummer' => $l[4] ?? '',
            ] : null;
        } else {
            $item['lieferant_kontakt'] = null;
        }

        echo json_encode($item, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'katalog' && $id) {
        $typ = $_GET['typ'] ?? '';
        $tabellen = bestellung_katalog_tabellen();
        if (!isset($tabellen[$typ])) api_fail(400, 'Unbekannter Katalog-Typ');
        $t = $tabellen[$typ];

        $db->query_params("SELECT lieferant_id FROM vs_bestellung WHERE bestellung_id = $1", [$id]);
        $b = $db->fetch_row();
        $db->free_result();
        if (!$b) api_fail(404, 'Bestellung nicht gefunden');
        $lieferantId = $b[0];
        if (!$lieferantId) {
            echo json_encode([]);
        } else {
            if (isset($t['join'])) {
                $db->query_params(
                    "SELECT {$t['idCol']}, {$t['bezCol']} FROM {$t['join']} WHERE {$t['lieferantCol']} = $1 ORDER BY {$t['bezCol']}",
                    [$lieferantId]
                );
            } else {
                $db->query_params(
                    "SELECT {$t['idCol']}, bezeichnung FROM {$t['table']} WHERE lieferant_id = $1 ORDER BY bezeichnung",
                    [$lieferantId]
                );
            }
            $result = [];
            while ($row = $db->fetch_row()) {
                $result[] = ['id' => (int)$row[0], 'bezeichnung' => $row[1]];
            }
            $db->free_result();
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
        }
    } elseif ($method === 'POST' && $action === 'quick_add' && $id) {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $typ = (string)($data['typ'] ?? '');
        $itemId = $data['item_id'] ?? null;
        $tabellen = bestellung_katalog_tabellen();
        if (!isset($tabellen[$typ]) || !$itemId) api_fail(422, 'Ungültige Auswahl');
        $t = $tabellen[$typ];

        if (isset($t['join'])) {
            $db->query_params("SELECT {$t['bezCol']} FROM {$t['join']} WHERE {$t['idCol']} = $1", [$itemId]);
        } else {
            $db->query_params("SELECT bezeichnung FROM {$t['table']} WHERE {$t['idCol']} = $1", [$itemId]);
        }
        $row = $db->fetch_row();
        $db->free_result();
        if (!$row) api_fail(404, 'Artikel nicht gefunden');

        $db->query_params("SELECT bestelltext FROM vs_bestellung WHERE bestellung_id = $1", [$id]);
        $current = $db->fetch_row();
        $db->free_result();
        if (!$current) api_fail(404, 'Bestellung nicht gefunden');

        $neuerText = ($current[0] ?? '') . "\n 1 x {$row[0]}";
        $db->query_params("UPDATE vs_bestellung SET bestelltext = $1 WHERE bestellung_id = $2", [$neuerText, $id]);
        $db->free_result();
        echo json_encode(['success' => true, 'bestelltext' => $neuerText]);
    } elseif ($method === 'POST' && $action === 'create') {
        if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $lieferantId = $data['lieferant_id'] ?? null;
        if (!$lieferantId) api_fail(422, 'Lieferant ist erforderlich');
        $db->query_params("SELECT 1 FROM vs_lieferant WHERE lieferant_id = $1", [$lieferantId]);
        $lief = $db->fetch_row();
        $db->free_result();
        if (!$lief) api_fail(422, 'Lieferant nicht gefunden');

        $datumZiel = trim((string)($data['datum_ziel'] ?? ''));
        if ($datumZiel === '') api_fail(422, 'Ziel-Datum ist erforderlich');
        $bestellart = (string)($data['bestellart'] ?? 'Telefon');
        $bemerkung = (string)($data['bemerkung'] ?? '');
        $bestelltext = (string)($data['bestelltext'] ?? '');
        $erledigt = !empty($data['erledigt']);

        $status = 0;
        $datumBestellt = null;
        $bestelltDurch = null;
        if ($erledigt) {
            $status = 1;
            $datumBestellt = date('Y-m-d');
            $bestelltDurch = $perm['kurz'];
            $bestelltext .= "\n" . date('d.m.Y') . ' ' . date('H:i') . " [{$perm['user_name']}] hat die Bestellung erledigt.";
        }

        $db->query_params(
            "INSERT INTO vs_bestellung (datum_erstellt, lieferant_id, user_id, datum_ziel, bemerkung, bestelltext, bestellart, status, datum_bestellt, bestellt_durch) " .
            "VALUES (CURRENT_DATE, $1, $2, $3, $4, $5, $6, $7, $8, $9) RETURNING bestellung_id",
            [$lieferantId, $perm['user_id'], $datumZiel, $bemerkung, $bestelltext, $bestellart, $status, $datumBestellt, $bestelltDurch]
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

        $db->query_params("SELECT $cols $fromSql WHERE b.bestellung_id = $1", [$id]);
        $current = $db->fetch_row();
        if (!$current) {
            $db->free_result();
            api_fail(404, 'Bestellung nicht gefunden');
        }
        $db->free_result();
        if (($data['_version'] ?? null) !== row_version($current)) {
            api_fail(409, 'Der Datensatz wurde zwischenzeitlich von jemand anderem geändert. Bitte neu laden.');
        }

        $lieferantId = $data['lieferant_id'] ?? $current[10];
        $db->query_params("SELECT 1 FROM vs_lieferant WHERE lieferant_id = $1", [$lieferantId]);
        $lief = $db->fetch_row();
        $db->free_result();
        if (!$lief) api_fail(422, 'Lieferant nicht gefunden');

        $datumZiel = trim((string)($data['datum_ziel'] ?? '')) ?: $current[2];
        $bestellart = (string)($data['bestellart'] ?? $current[8]);
        $bemerkung = (string)($data['bemerkung'] ?? $current[7]);
        $bestelltext = (string)($data['bestelltext'] ?? $current[5]);
        $status = (int)($data['status'] ?? $current[9]);
        $datumBestellt = $current[3];
        $bestelltDurch = $current[4];
        $erledigt = !empty($data['erledigt']);

        // Uebergang zu "erledigt" (wartet -> bestellt): wie im Original nur
        // beim tatsaechlichen UEBERGANG (aktueller Status < 1), sonst bleibt
        // status/datum_bestellt/bestellt_durch unangetastet - eine bereits
        // abgeschickte Bestellung wird durch erneutes Absenden des Formulars
        // nicht nochmal umdatiert.
        if ($erledigt && (int)$current[9] < 1) {
            $status = max($status, 1);
            $datumBestellt = date('Y-m-d');
            $bestelltDurch = $perm['kurz'];
            $bestelltext .= "\n" . date('d.m.Y') . ' ' . date('H:i') . " [{$perm['user_name']}] hat die Bestellung aufgegeben.";
        }

        $db->query_params(
            "UPDATE vs_bestellung SET lieferant_id = $1, datum_ziel = $2, bemerkung = $3, bestelltext = $4, bestellart = $5, status = $6, datum_bestellt = $7, bestellt_durch = $8 WHERE bestellung_id = $9",
            [$lieferantId, $datumZiel, $bemerkung, $bestelltext, $bestellart, $status, $datumBestellt, $bestelltDurch, $id]
        );
        if ($db->result === false) {
            api_fail(422, 'Ändern fehlgeschlagen: ungültige Werte. Bitte Eingaben prüfen.');
        }
        $db->free_result();
        echo json_encode(['success' => true]);
    } elseif ($method === 'DELETE' && $action === 'delete' && $id) {
        if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
        $db->query_params("DELETE FROM vs_bestellung WHERE bestellung_id = $1", [$id]);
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
