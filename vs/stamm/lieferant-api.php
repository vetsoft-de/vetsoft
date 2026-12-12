<?php
/*
 *      lieferant-api.php
 *      REST-API fuer die Seite Lieferanten. Neben, nicht anstelle
 *      von stamm/lieferant.php (klassisch bleibt unveraendert).
 *
 *      Eigene Seite statt Modul in zentral-api.php/stamm.php, weil
 *      Lieferanten zwei Dinge brauchen, die das generische Stammdaten-
 *      Framework (siehe stamm.php-Kopfkommentar) nicht abbildet:
 *      - `delete`: Lösch-Sperre, sobald noch verknuepfte Datensaetze
 *        existieren (5 Tabellen mit echtem DB-FK auf lieferant_id, siehe
 *        lieferant_dependent_tables() in lieferant-config.php, plus
 *        vs_bestellung seit der Migration 2026-07-23_bestellung_lieferant_id
 *        separat gezaehlt, da es kein 'bezeichnung'-Feld hat) - strenger
 *        als das Original (das dort nur 2 der 5 Original-Tabellen vorab
 *        prueft, siehe img_leiste() in lieferant.php, und sich fuer den
 *        Rest auf den harten DB-Fehler verlaesst).
 *      - `get`: eine "verwendet"-Struktur mit den ueber lieferant_id
 *        verknuepften Datensaetzen je Tabelle (analog zur Anzeige "Von
 *        NAME bezogene Artikel" im Original, zeige_lieferant() Zeile
 *        176-210), inkl. Deep-Link-Modul fuer "Zentrale Verwaltung".
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_office_inc/config.inc.php";
include_once "lieferant-config.php";

// Zaehlt + laedt (begrenzt) die verknuepften Zeilen einer Tabelle fuer die
// "verwendet"-Anzeige. $tables ist ein lieferant_dependent_tables()- oder
// lieferant_soft_ref_tables()-Array.
function lieferant_verwendet($db, $lieferantId, $tables)
{
    $result = [];
    foreach ($tables as $key => $t) {
        $db->query_params("SELECT COUNT(*) FROM {$t['table']} WHERE lieferant_id = $1", [$lieferantId]);
        $count = (int)$db->fetch_row()[0];
        $db->free_result();

        $items = [];
        if ($count > 0) {
            $db->query_params(
                "SELECT {$t['idCol']}, bezeichnung FROM {$t['table']} WHERE lieferant_id = $1 ORDER BY bezeichnung LIMIT 10",
                [$lieferantId]
            );
            while ($row = $db->fetch_row()) {
                $items[] = ['id' => (int)$row[0], 'bezeichnung' => $row[1]];
            }
            $db->free_result();
        }

        $result[$key] = ['label' => $t['label'], 'module' => $t['module'], 'href' => null, 'count' => $count, 'items' => $items];
    }
    return $result;
}

// Medikamente haengen nicht direkt an lieferant_id (vs_medikament hat keine
// solche Spalte), sondern indirekt ueber vs_med_typ.lieferant_id - wie im
// Original (lieferant.php::zeige_lieferant(), Zeile 189-194, "Medikamente
// von diesem Lieferanten"). Rein informativ, nicht Teil der Loesch-Sperre
// (die haengt bereits am direkten med_typ-Zaehler in lieferant_dependent_tables()).
function lieferant_verwendet_medikamente($db, $lieferantId)
{
    $db->query_params(
        "SELECT COUNT(*) FROM vs_medikament m JOIN vs_med_typ t ON m.med_typ_id = t.med_typ_id WHERE t.lieferant_id = $1",
        [$lieferantId]
    );
    $count = (int)$db->fetch_row()[0];
    $db->free_result();

    $items = [];
    if ($count > 0) {
        $db->query_params(
            "SELECT m.medikament_id, m.bezeichnung FROM vs_medikament m JOIN vs_med_typ t ON m.med_typ_id = t.med_typ_id " .
            "WHERE t.lieferant_id = $1 ORDER BY m.bezeichnung LIMIT 10",
            [$lieferantId]
        );
        while ($row = $db->fetch_row()) {
            $items[] = ['id' => (int)$row[0], 'bezeichnung' => $row[1]];
        }
        $db->free_result();
    }

    return ['label' => 'Medikamente', 'module' => 'medikament', 'count' => $count, 'items' => $items];
}

// vs_bestellung hat kein 'bezeichnung'-Feld (anders als die Tabellen in
// lieferant_dependent_tables()) - deshalb eigene, einfachere Funktion statt
// lieferant_verwendet(): nur Anzahl + Link zur Bestellungsuebersicht, keine
// Einzelposten-Liste. Seit der Migration 2026-07-23_bestellung_lieferant_id
// ein echter DB-FK (ON DELETE RESTRICT) - zaehlt deshalb mit zur Loesch-Sperre.
function lieferant_verwendet_bestellungen($db, $lieferantId)
{
    $db->query_params("SELECT COUNT(*) FROM vs_bestellung WHERE lieferant_id = $1", [$lieferantId]);
    $count = (int)$db->fetch_row()[0];
    $db->free_result();
    return ['label' => 'Bestellungen', 'module' => null, 'href' => '../tools/bestellung.php', 'count' => $count, 'items' => []];
}

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);
    $fields = lieferant_fields();

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';
    $id = $path[2] ?? null;

    if ($module !== 'lieferant') {
        api_fail(400, 'Unbekannte Ressource');
    }

    if ($method === 'GET' && $action === 'list') {
        $db->query("SELECT lieferant_id, name, ort, kundennummer FROM vs_lieferant ORDER BY name");
        $result = [];
        while ($row = $db->fetch_row()) {
            $result[] = ['id' => (int)$row[0], 'name' => $row[1], 'ort' => $row[2] ?? '', 'kundennummer' => $row[3] ?? ''];
        }
        $db->free_result();
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'get' && $id) {
        $cols = array_merge(['lieferant_id'], array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields));
        $db->query_params("SELECT " . implode(',', $cols) . " FROM vs_lieferant WHERE lieferant_id = $1", [$id]);
        $row = $db->fetch_row();
        if ($db->num_rows() < 1) {
            $db->free_result();
            api_fail(404, 'Lieferant nicht gefunden');
        }
        $named = array_combine($cols, $row);
        $item = row_to_item($named, $named['lieferant_id'], $fields);
        $item['_version'] = row_version($row);
        $db->free_result();

        $verwendet = lieferant_verwendet($db, $id, lieferant_dependent_tables());
        $verwendet['medikament'] = lieferant_verwendet_medikamente($db, $id);
        $verwendet['bestellung'] = lieferant_verwendet_bestellungen($db, $id);
        $verwendet += lieferant_verwendet($db, $id, lieferant_soft_ref_tables());

        echo json_encode(['item' => $item, 'verwendet' => $verwendet], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'create') {
        if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        require_fields($fields, $data);

        $cols = [];
        $values = [];
        foreach ($fields as $name => $def) {
            $cols[] = field_column($name, $def);
            $values[] = field_from_request($data[$name] ?? null, $def);
        }
        $placeholders = array_map(fn($i) => '$' . ($i + 1), array_keys($cols));
        $db->query_params(
            "INSERT INTO vs_lieferant (" . implode(',', $cols) . ") VALUES (" . implode(',', $placeholders) . ") RETURNING lieferant_id",
            $values
        );
        if ($db->result === false) {
            api_fail(422, 'Anlegen fehlgeschlagen: ungültige Werte. Bitte Eingaben prüfen.');
        }
        $row = $db->fetch_row();
        $db->free_result();
        if (!$row) api_fail(500, 'Anlegen fehlgeschlagen');

        http_response_code(201);
        echo json_encode(['id' => (int)$row[0], 'success' => true]);
    } elseif ($method === 'PUT' && $action === 'update' && $id) {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        require_fields($fields, $data);

        $cols = array_merge(['lieferant_id'], array_map(fn($n, $d) => field_column($n, $d), array_keys($fields), $fields));
        $db->query_params("SELECT " . implode(',', $cols) . " FROM vs_lieferant WHERE lieferant_id = $1", [$id]);
        $current = $db->fetch_row();
        if ($db->num_rows() < 1) {
            $db->free_result();
            api_fail(404, 'Lieferant nicht gefunden');
        }
        $db->free_result();
        if (($data['_version'] ?? null) !== row_version($current)) {
            api_fail(409, 'Der Datensatz wurde zwischenzeitlich von jemand anderem geändert. Bitte neu laden.');
        }

        $sets = [];
        $values = [];
        $i = 1;
        foreach ($fields as $name => $def) {
            $sets[] = field_column($name, $def) . " = \$$i";
            $values[] = field_from_request($data[$name] ?? null, $def);
            $i++;
        }
        $values[] = $id;
        $db->query_params("UPDATE vs_lieferant SET " . implode(',', $sets) . " WHERE lieferant_id = \$$i", $values);
        if ($db->result === false) {
            api_fail(422, 'Ändern fehlgeschlagen: ungültige Werte. Bitte Eingaben prüfen.');
        }
        $db->free_result();
        echo json_encode(['success' => true, 'id' => (int)$id]);
    } elseif ($method === 'DELETE' && $action === 'delete' && $id) {
        if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
        $db->query_params("SELECT name FROM vs_lieferant WHERE lieferant_id = $1", [$id]);
        $row = $db->fetch_row();
        $db->free_result();
        if (!$row) api_fail(404, 'Lieferant nicht gefunden');

        $blocking = [];
        foreach (lieferant_dependent_tables() as $t) {
            $db->query_params("SELECT COUNT(*) FROM {$t['table']} WHERE lieferant_id = $1", [$id]);
            $count = (int)$db->fetch_row()[0];
            $db->free_result();
            if ($count > 0) $blocking[] = $t['label'];
        }
        $db->query_params("SELECT COUNT(*) FROM vs_bestellung WHERE lieferant_id = $1", [$id]);
        if ((int)$db->fetch_row()[0] > 0) $blocking[] = 'Bestellungen';
        $db->free_result();
        if ($blocking) {
            api_fail(422, 'Kann nicht gelöscht werden: es gibt noch verknüpfte ' . implode(', ', $blocking) . '.');
        }

        $db->query_params("DELETE FROM vs_lieferant WHERE lieferant_id = $1", [$id]);
        $db->free_result();
        echo json_encode(['success' => true, 'id' => (int)$id]);
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
