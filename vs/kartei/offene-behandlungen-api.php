<?php
/*
 *      offene-behandlungen-api.php
 *      REST-API fuer die Seite "Offene Behandlungen". Neben,
 *      nicht anstelle von kartei/offene_behandlungen.php (klassisch bleibt
 *      unveraendert).
 *
 *      Reiner Report - keine Rechnungs-/Zahlungslogik hier (die gehoert
 *      bereits vollstaendig rechnung-api.php, Module 'position'
 *      /'bezahlung'). Diese API liefert nur die praxisweite Arbeitsliste
 *      "wer hat noch offene Behandlungen", das eigentliche Abrechnen
 *      passiert per Deep-Link in rechnung.php?besitzer_id=X.
 *
 *      Anders als das Original (eine Zeile je offener Behandlung) wird
 *      hier je BESITZER aggregiert (SUM/COUNT) - uebersichtlichere
 *      Arbeitsliste. Zusaetzlich der Filter "rechnung_id > -1000" ergaenzt
 *      (im Original fehlt er, dort nur "rechnung_id < 1") - schliesst das
 *      Quittungs-Sentinel aus, wie es rechnung-api.php's
 *      'position'-Modul fuer denselben Zweck bereits tut.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php"; // wg. changedateformat() (field_to_json fuer 'date'-Felder)
include_once "../vs_office_inc/config.inc.php";

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';

    if ($module !== 'offene_behandlungen') {
        api_fail(400, 'Unbekannte Ressource');
    }

    if ($method === 'GET' && $action === 'list') {
        $db->query(
            "SELECT bes.besitzer_id, bes.name, bes.vorname, bes.wohnort, bes.letzterbesuch, " .
            "SUM(beh.offen) AS offen_summe, COUNT(*) AS anzahl " .
            "FROM vs_besitzer bes, vs_patient p, vs_behandlung beh " .
            "WHERE beh.patient_id = p.patient_id AND p.besitzer_id = bes.besitzer_id " .
            "AND beh.offen > 0.02 AND beh.rechnung_id < 1 AND beh.rechnung_id > -1000 " .
            "GROUP BY bes.besitzer_id, bes.name, bes.vorname, bes.wohnort, bes.letzterbesuch " .
            "ORDER BY offen_summe DESC"
        );
        $result = [];
        $gesamtsumme = 0.0;
        while ($row = $db->fetch_row()) {
            $offenSumme = round((float)$row[5], 2);
            $gesamtsumme += $offenSumme;
            $result[] = [
                'besitzer_id' => (int)$row[0],
                'name' => $row[1],
                'vorname' => $row[2] ?? '',
                'wohnort' => $row[3] ?? '',
                'letzterbesuch' => field_to_json($row[4], ['type' => 'date']),
                'offen_summe' => $offenSumme,
                'anzahl' => (int)$row[6],
            ];
        }
        $db->free_result();
        echo json_encode(['items' => $result, 'gesamtsumme' => round($gesamtsumme, 2)], JSON_UNESCAPED_UNICODE);
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
