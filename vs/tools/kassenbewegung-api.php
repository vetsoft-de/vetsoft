<?php
/*
 *      kassenbewegung-api.php
 *      REST-API fuer die Seite Kassenbewegung (Phase 1 des
 *      Kassenbereich-Plans, siehe Plan-Datei außerhalb des Repos).
 *      Klassische kassenbewegung.php bleibt unveraendert.
 *
 *      - "bewegung": Privatentnahme/Privateinlage/Geldtransit zu/Geldtransit
 *        ab/Auszahlung erfassen, wie kassenbewegung.php::a_post_ins (Zeile
 *        536). Vorzeichenlogik 1:1 aus dem Original: Entnahme/Transit-ab/
 *        Auszahlung negativ, Einlage/Transit-zu positiv - "Geldtransit zu"/
 *        "Geldtransit ab" werden intern einheitlich als gv_typ='Geldtransit'
 *        gespeichert (Vorzeichen kodiert die Richtung), beim Lesen wieder in
 *        die beiden Anzeigeoptionen zurueckgemappt (siehe
 *        kassenbewegung_richtung_aus_vorzeichen()). Nach dem Insert wird -
 *        anders als bei rechnung-api.php's Zahlungen, aber wie im
 *        Original - IMMER eine TSE-Buchung ausgeloest (Vetsoft\Kasse\
 *        KassenbuchungService, vs_lib/Kasse/, mit vat_rate=NULL statt NORMAL/REDUCED_1-
 *        Split - Kassenbewegungen haben keine MwSt-Aufteilung).
 *        Storno (eigener Endpunkt statt ueberladenem Flag wie im Original):
 *        kehrt den Betrag um, erzeugt eine zweite, invertierte TSE-Buchung.
 *        Anders als die Klassik (die bei TSE-Fehler inkonsistent commit/nicht
 *        committet, siehe auskommentierte "$db->query("commit transaction")"-
 *        Zeilen im Original) wird hier bei TSE-Fehler die gesamte DB-Aenderung
 *        zurueckgerollt (echte Transaktion) - eine bewusste Verbesserung,
 *        kein Verhaltensbruch, da das Original ohnehin kein klar definiertes
 *        Fehlerverhalten hat.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php"; // wg. changedateformat() (field_to_json fuer 'date'-Felder)
include_once "../vs_office_inc/config.inc.php";
include_once "../vs_lib/tse_lib.php";
include_once "kassenbewegung-config.php";

// Vorzeichenlogik wie im Original (kassenbewegung.php:547-554), siehe
// KassenbuchungService::gvTypUndVorzeichen(). null bei ungueltiger Bewegungsart.
function kassenbewegung_gv_typ_und_vorzeichen($bewegungsart, $betragAbsolut)
{
    return \Vetsoft\Kasse\KassenbuchungService::gvTypUndVorzeichen($bewegungsart, $betragAbsolut);
}

function kassenbewegung_service($db): \Vetsoft\Kasse\KassenbuchungService
{
    return new \Vetsoft\Kasse\KassenbuchungService($db, tse_buchung($db));
}

// Umkehrung fuer die Anzeige (zeige_kasse(), Zeile 211-215 im Original):
// gv_typ='Geldtransit' + Vorzeichen -> "Geldtransit zu"/"Geldtransit ab".
function kassenbewegung_richtung_aus_vorzeichen($gvTyp, $betrag)
{
    if ($gvTyp === 'Geldtransit') {
        return ((float)$betrag < 0) ? 'Geldtransit ab' : 'Geldtransit zu';
    }
    return $gvTyp;
}

function kassenbewegung_row_to_item($row)
{
    return [
        'id' => (int)$row[0],
        'datum' => field_to_json($row[1], ['type' => 'date']),
        'betrag' => (float)$row[2],
        'bewegungsart' => kassenbewegung_richtung_aus_vorzeichen($row[3], $row[2]),
        'storno' => ($row[4] ?? '0') === '1',
        'beschreibung' => $row[5] ?? '',
        'transaction_id' => $row[6] ?? null,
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

    if ($module === 'lookups' && $method === 'GET') {
        echo json_encode(['bewegungsart' => bewegungsart_options()], JSON_UNESCAPED_UNICODE);

    } elseif ($module === 'bewegung') {
        $fields = kassenbewegung_fields();
        $cols = "kasseb_id, datum, betrag, gv_typ, storno, beschreibung, transaction_id";

        if ($method === 'GET' && $action === 'list') {
            $where = ["gv_typ NOT IN ('Anfangsbestand','DifferenzSollIst')"];
            $params = [];
            $i = 1;
            if (!empty($_GET['von'])) { $where[] = "datum >= \$$i"; $params[] = $_GET['von']; $i++; }
            if (!empty($_GET['bis'])) { $where[] = "datum <= \$$i"; $params[] = $_GET['bis']; $i++; }
            $db->query_params(
                "SELECT $cols FROM vs_kasseb WHERE " . implode(' AND ', $where) . " ORDER BY kasseb_id DESC",
                $params
            );
            $result = [];
            while ($row = $db->fetch_row()) $result[] = kassenbewegung_row_to_item($row);
            $db->free_result();
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'GET' && $action === 'get' && $id) {
            $db->query_params("SELECT $cols FROM vs_kasseb WHERE kasseb_id = $1", [$id]);
            $row = $db->fetch_row();
            if (!$row) {
                $db->free_result();
                api_fail(404, 'Kassenbewegung nicht gefunden');
            }
            $item = kassenbewegung_row_to_item($row);
            $item['_version'] = row_version($row);
            $db->free_result();
            echo json_encode($item, JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'POST' && $action === 'create') {
            if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            require_fields($fields, $data);

            $datum = trim((string)($data['datum'] ?? ''));
            if ($datum === '') api_fail(422, 'Datum ist erforderlich');
            $betragEingabe = (float)($data['betrag'] ?? 0);
            if ($betragEingabe <= 0) api_fail(422, 'Betrag muss größer als 0 sein');
            $mapping = kassenbewegung_gv_typ_und_vorzeichen((string)($data['bewegungsart'] ?? ''), $betragEingabe);
            if ($mapping === null) api_fail(422, 'Ungültige Bewegungsart');
            $beschreibung = (string)($data['beschreibung'] ?? '');

            $kassebId = kassenbewegung_service($db)->bewegungBuchen($datum, $mapping['gv_typ'], $mapping['betrag'], $beschreibung);

            http_response_code(201);
            echo json_encode(['id' => $kassebId, 'success' => true]);
        } elseif ($method === 'POST' && $action === 'storno' && $id) {
            if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
            // Invertierte TSE-Buchung unter Zeilensperre, siehe
            // KassenbuchungService::bewegungStornieren().
            kassenbewegung_service($db)->bewegungStornieren($id);

            echo json_encode(['success' => true]);
        } elseif ($method === 'DELETE' && $action === 'test_cleanup') {
            // NUR fuer Testdaten (tests/test_kassenbewegung.py): Kasse ist
            // praxisweit, nicht besitzerbezogen - kein AUTOTEST_-Namenspraefix
            // wie bei Rechnung moeglich, deshalb hart auf ein
            // "beschreibung LIKE 'AUTOTEST_%'"-Muster begrenzt (strukturell
            // unmoeglich, echte Kassenbewegungen zu treffen). Nie in der UI
            // verlinkt.
            $db->query("SELECT kasseb_id FROM vs_kasseb WHERE beschreibung LIKE 'AUTOTEST\\_%'");
            $ids = [];
            while ($row = $db->fetch_row()) $ids[] = (int)$row[0];
            $db->free_result();
            foreach ($ids as $kassebId) {
                $db->query_params("DELETE FROM vs_transaction WHERE tse_rnr = $1", [(string)$kassebId]);
                $db->free_result();
                $db->query_params("DELETE FROM vs_kasseb WHERE kasseb_id = $1", [$kassebId]);
                $db->free_result();
            }
            echo json_encode(['success' => true, 'removed' => count($ids)]);
        } else {
            api_fail(400, 'Ungültige Anfrage');
        }
    } else {
        api_fail(400, 'Unbekannte Ressource');
    }

    $db->close();
} catch (\Vetsoft\Kasse\KasseFehler $e) {
    api_fail($e->status, $e->getMessage());
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
