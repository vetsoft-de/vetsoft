<?php
/*
 *      wartezimmer-api.php
 *      REST-API fuer die Seite Wartezimmer (analog zu den
 *      Karteikarte-/Kassenabrechnung-Entwuerfen). Neben, nicht anstelle
 *      von wartezimmer.php (klassisch bleibt unveraendert).
 *
 *      Nur ein Modul ("wartezimmer") - fuer die Besitzerzuordnung wird
 *      bewusst kein eigenes Suchfeld gebaut, sondern derselbe Endpunkt wie
 *      bei der Besitzerkarte wiederverwendet
 *      (kartei-api.php?action=besitzer/list&q=..., siehe
 *      wartezimmer.php::doBesitzerSearch()).
 *
 *      `list`: heutige, noch anwesende Eintraege (datum=heute,
 *      status<>'exit'), wie die "a_browse"-Liste im Original
 *      (tools/Klassik-wartezimmer.php, zeige_wartezimmer()/Zeile 93f), sortiert nach
 *      Ankunft.
 *      `create`: setzt datum/ankunft serverseitig (wie neuer_wartezimmer()
 *      im Original), erste Memo-Zeile analog ("... hat die Praxis
 *      betreten"). "grund" bleibt wie im Original ungenutzt (im
 *      Original-Formular kein Eingabefeld dafuer).
 *      `update`: haengt bei Statuswechsel bzw. Zusatztext je eine neue
 *      Memo-Zeile an (wie a_post_edit, Original-Zeile 343-348); Datum/
 *      Ankunft bleiben unveraendert. Optimistic-Concurrency ueber
 *      _version (row_version()) statt des Original-olddata-Stringvergleichs.
 *      `delete`: wie a_del im Original - reine Warteliste ohne
 *      Buchungsrelevanz, deshalb kein Storno-Konzept noetig.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php"; // wg. changedateformat() (field_to_json fuer 'date'-Felder)
include_once "../vs_office_inc/config.inc.php";

// $row-Spaltenreihenfolge: wartezimmer_id(0), besitzer_id(1), name(2),
// vorname(3), wohnort(4), datum(5), ankunft(6), ta(7), status(8), memo(9) -
// siehe $cols weiter unten.
function wartezimmer_row_to_item($row)
{
    return [
        'id' => (int)$row[0],
        'besitzer_id' => (int)$row[1],
        'besitzer_name' => trim($row[2] . ', ' . $row[3]),
        'besitzer_wohnort' => $row[4] ?? '',
        'datum' => field_to_json($row[5], ['type' => 'date']),
        'ankunft' => substr((string)$row[6], 0, 5),
        'ta' => $row[7] ?? '',
        'status' => $row[8] ?? '',
        'memo' => $row[9] ?? '',
        'wartezeit_min' => wartezimmer_wartezeit_min($row[5], $row[6]),
    ];
}

// Minuten seit Ankunft, serverseitig mit derselben PHP-Uhr berechnet, die
// beim create die Ankunftszeit setzt - so stimmt die Anzeige auch an
// Praxis-PCs mit falsch gestellter Uhr. Nur fuer heutige Eintraege, sonst null.
function wartezimmer_wartezeit_min($datum, $ankunft)
{
    $ankunftTs = strtotime(date('Y-m-d') . ' ' . substr((string)$ankunft, 0, 8));
    if ($ankunftTs === false || field_to_json($datum, ['type' => 'date']) !== date('Y-m-d')) return null;
    return max(0, intdiv(time() - $ankunftTs, 60));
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

    if ($module !== 'wartezimmer') {
        api_fail(400, 'Unbekannte Ressource');
    }

    $cols = "w.wartezimmer_id, w.besitzer_id, b.name, b.vorname, b.wohnort, w.datum, w.ankunft, w.ta, w.status, w.memo";
    $from = "FROM vs_wartezimmer w JOIN vs_besitzer b ON b.besitzer_id = w.besitzer_id";

    if ($method === 'GET' && $action === 'list') {
        // PHP-"heute" statt CURRENT_DATE, aus demselben Grund wie beim
        // Anlegen (siehe dort): DB-Session und PHP koennen in
        // unterschiedlichen Zeitzonen laufen.
        $db->query_params("SELECT $cols $from WHERE w.datum = $1 AND w.status <> 'exit' ORDER BY w.ankunft", [date('Y-m-d')]);
        $result = [];
        while ($row = $db->fetch_row()) {
            $result[] = wartezimmer_row_to_item($row);
        }
        $db->free_result();
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'meta') {
        // Wie im Original: TA-Kuerzel aktiver Tieraerzte plus die beiden
        // festen Sonderwerte, Status aus vs_status plus das fest kodierte
        // "exit" (tools/Klassik-wartezimmer.php, Zeile 132-141).
        // reihenfolge vor kurz: laesst z.B. die Chefin immer vorne stehen,
        // statt rein alphabetisch nach Kuerzel zu sortieren (Absprache
        // 2026-08-27, vs_user.reihenfolge).
        $db->query("SELECT kurz FROM vs_user WHERE is_tierarzt = '1' AND aktiv = '1' ORDER BY reihenfolge, kurz");
        $ta = [];
        while ($row = $db->fetch_row()) $ta[] = $row[0];
        $db->free_result();
        $ta[] = 'EGAL';
        $ta[] = 'NOTFALL';

        // "wartet auf ..."-Statuswerte werden nicht mehr statisch in
        // vs_status gepflegt (frueher zwei fest einprogrammierte Namen -
        // ging bei Personalwechsel automatisch stale), sondern aus den
        // aktuell aktiven Tieraerzten generiert: is_tierarzt gesetzt UND
        // aktiv gesetzt (gleiches Kriterium wie beim TA-Kuerzel oben und
        // im Terminkalender - bewusst nicht ueber das Austrittsdatum, s.
        // Absprache 2026-08-04: kein Performance-Unterschied bei der
        // Tabellengroesse, aktiv deckt auch voruebergehende Abwesenheit
        // ab, nicht nur das endgueltige Ausscheiden). Die uebrigen, vom
        // Personal unabhaengigen Statuswerte kommen weiterhin aus
        // vs_status (nur noch die drei generischen Eintraege).
        $db->query("SELECT anrede, name FROM vs_user WHERE is_tierarzt = '1' AND aktiv = '1' ORDER BY reihenfolge, name");
        $status = [];
        while ($row = $db->fetch_row()) {
            // Dativ: "Herr" -> "Herrn" ("wartet auf Herrn Schmidt"), "Frau"
            // bleibt unveraendert - nur fuer diesen Satzbaustein, das
            // Anrede-Feld in der Benutzerverwaltung selbst bleibt Nominativ.
            $anrede = $row[0] === 'Herr' ? 'Herrn' : $row[0];
            $status[] = 'wartet auf ' . trim(($anrede ?? '') . ' ' . $row[1]);
        }
        $db->free_result();

        $db->query("SELECT bezeichnung FROM vs_status ORDER BY status_id");
        while ($row = $db->fetch_row()) $status[] = $row[0];
        $db->free_result();

        echo json_encode(['ta_options' => $ta, 'status_options' => $status], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'get' && $id) {
        $db->query_params("SELECT $cols $from WHERE w.wartezimmer_id = $1", [$id]);
        $row = $db->fetch_row();
        if (!$row) {
            $db->free_result();
            api_fail(404, 'Wartezimmereintrag nicht gefunden');
        }
        $item = wartezimmer_row_to_item($row);
        $item['_version'] = row_version($row);
        $db->free_result();
        echo json_encode($item, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'create') {
        if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $besitzerId = (int)($data['besitzer_id'] ?? 0);
        if ($besitzerId < 1) api_fail(422, 'Besitzer ist erforderlich');
        $ta = trim((string)($data['ta'] ?? 'EGAL'));
        $status = trim((string)($data['status'] ?? ''));

        $db->query_params("SELECT 1 FROM vs_besitzer WHERE besitzer_id = $1", [$besitzerId]);
        $besitzerExists = $db->fetch_row();
        $db->free_result();
        if (!$besitzerExists) api_fail(422, 'Besitzer nicht gefunden');

        // PHP-Zeit statt CURRENT_TIME/CURRENT_DATE: die App laeuft in einer
        // anderen Zeitzone als die DB-Session (today()/now() in
        // bs_form_objects.php sind ebenfalls PHP-basiert), sonst laeuft die
        // Ankunftszeit-Spalte gegenueber der Memo-Zeile (siehe unten) und
        // dem Rest der App auseinander.
        $jetzt = date('H:i:s');
        $heute = date('Y-m-d');
        $memo = substr($jetzt, 0, 5) . ' Besitzer hat die Praxis betreten [' . $perm['user_name'] . "]\n";

        $db->query_params(
            "INSERT INTO vs_wartezimmer (besitzer_id, ankunft, ta, status, memo, datum) " .
            "VALUES ($1, $2, $3, $4, $5, $6) RETURNING wartezimmer_id",
            [$besitzerId, $jetzt, $ta, $status, $memo, $heute]
        );
        $row = $db->fetch_row();
        $db->free_result();

        http_response_code(201);
        echo json_encode(['id' => (int)$row[0], 'success' => true]);
    } elseif ($method === 'POST' && $action === 'update' && $id) {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];

        $db->query_params("SELECT $cols $from WHERE w.wartezimmer_id = $1", [$id]);
        $current = $db->fetch_row();
        if (!$current) {
            $db->free_result();
            api_fail(404, 'Wartezimmereintrag nicht gefunden');
        }
        $db->free_result();
        if (($data['_version'] ?? null) !== row_version($current)) {
            api_fail(409, 'Der Datensatz wurde zwischenzeitlich von jemand anderem geändert. Bitte neu laden.');
        }

        $besitzerId = (int)($data['besitzer_id'] ?? $current[1]);
        $ta = trim((string)($data['ta'] ?? $current[7]));
        $status = trim((string)($data['status'] ?? $current[8]));
        $zusatz = trim((string)($data['zusatz'] ?? ''));
        $memo = $current[9] ?? '';

        // Statuswechsel dokumentieren, wie im Original (Zeile 343-346).
        if ($status !== ($current[8] ?? '')) {
            $memo .= date('H:i') . ' ' . $status . ' [' . $perm['user_name'] . "]\n";
        }
        // Zusatztext anhaengen, wie im Original (Zeile 347-348).
        if ($zusatz !== '') {
            $memo .= '[' . $perm['user_name'] . '] ' . $zusatz . "\n";
        }

        $db->query_params(
            "UPDATE vs_wartezimmer SET besitzer_id = $1, ta = $2, status = $3, memo = $4 WHERE wartezimmer_id = $5",
            [$besitzerId, $ta, $status, $memo, $id]
        );
        $db->free_result();
        echo json_encode(['success' => true]);
    } elseif ($method === 'DELETE' && $action === 'delete' && $id) {
        if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
        $db->query_params("SELECT 1 FROM vs_wartezimmer WHERE wartezimmer_id = $1", [$id]);
        $exists = $db->fetch_row();
        $db->free_result();
        if (!$exists) api_fail(404, 'Wartezimmereintrag nicht gefunden');

        $db->query_params("DELETE FROM vs_wartezimmer WHERE wartezimmer_id = $1", [$id]);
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
