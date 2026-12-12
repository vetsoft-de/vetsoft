<?php
/*
 *      kasse-api.php
 *      REST-API fuer die Seite Kassenabrechnung (Phase 2 des
 *      Kassenbereich-Plans, siehe Plan-Datei außerhalb des Repos).
 *      Klassische kasse.php bleibt unveraendert. Trotz Dateiname ist die
 *      Klassik-Seite eigentlich die "Kassenabrechnung" (Tagesabschluss) -
 *      hier entsprechend benannt.
 *
 *      Phase 2 (dieser Datei) OHNE DSFinV-K-Cash-Point-Closing-Export
 *      (separate Fiskaly-API, eigene Phase 3 mit vorgeschaltetem Preflight,
 *      siehe Plan).
 *
 *      - "kasse": list/get/create (nur datum/bemerkung, kein TSE)/update/
 *        storno/soll.
 *        `soll`: aktueller Soll-Kassenstand (Vortag/Einnahme/Bewegungen seit
 *        dem letzten ABGESCHLOSSENEN Tagesabschluss) - IMMER erreichbar,
 *        auch ohne can_view_umsatz (wie der read-only-Fallback in
 *        Klassik-kasse.php:1096-1129). Portierung der dortigen Logik, aber NICHT
 *        von kassenstand_soll() (Klassik-kasse.php:332) - diese Funktion referenziert
 *        eine nicht existierende Spalte "abgang" auf vs_kasse (echter Bug im
 *        Original, betrifft nur den read-only-Fallback) und ist daher in der
 *        Praxis defekt. Stattdessen die schema-konsistente, time_id-basierte
 *        Logik aus neues_kasse()/zeige_kasse() (Zeile 413ff/565ff) uebernommen.
 *        `update`: reines Bemerkungs-/Ist-Update braucht nur can_edit.
 *        Tagesabschluss abschliessen (tse=true) braucht zusaetzlich
 *        can_view_umsatz und macht (1:1 aus a_post_edit, Klassik-kasse.php:780-1036,
 *        aber ohne den DSFinV-K-Aufruf): ab dem ZWEITEN Abschluss ueberhaupt
 *        Insert+TSE-Buchung 'DifferenzSollIst' (Differenz serverseitig neu
 *        berechnet statt - wie im Original - einen Client-Hidden-Field-Wert
 *        zu uebernehmen), danach immer Insert+TSE-Buchung 'Anfangsbestand'.
 *        Beim allerersten Abschluss ueberhaupt entfaellt die
 *        DifferenzSollIst-Buchung (kein Soll-Bezugspunkt vorhanden) - exakt
 *        wie im Original (der "isset($time_anf[0])"-Gate dort).
 *        `storno`: kehrt beide vs_kasseb-Zeilen (falls vorhanden) um, je
 *        eine invertierte TSE-Buchung. Anders als im Original zusaetzlich
 *        serverseitig geprueft: nur der JEWEILS LETZTE (nicht poststornierte)
 *        Tagesabschluss darf storniert werden (KassenbuchungService::stornoStatus()) - sonst
 *        wuerde die Vortags-Kette fuer alle folgenden Abschluesse beschaedigt.
 *        Bei TSE-Fehler echter Rollback statt inkonsistentem Teil-Commit wie
 *        im Original.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php"; // wg. changedateformat() (field_to_json fuer 'date'-Felder)
include_once "../vs_office_inc/config.inc.php";
include_once "../vs_lib/tse_lib.php";
include_once "../vs_lib/dsfinvk_lib.php";
include_once "kasse-config.php";

// Kassenabschluss/-Storno inkl. TSE, Soll-Berechnung und Storno-Regel liegen
// seit TSE Phase 4 in Vetsoft\Kasse\KassenbuchungService (vs_lib/Kasse/).
function kasse_service($db): \Vetsoft\Kasse\KassenbuchungService
{
    static $service = null;
    return $service ??= new \Vetsoft\Kasse\KassenbuchungService($db, tse_buchung($db));
}

function kasse_row_to_item($row)
{
    return [
        'id' => (int)$row[0],
        'datum' => field_to_json($row[1], ['type' => 'date']),
        'ist' => (float)$row[2],
        'bemerkung' => $row[3] ?? '',
        'storno' => ($row[4] ?? '0') === '1',
        'abgeschlossen' => !empty($row[5]),
        'differenzsollist' => $row[6] !== null ? (float)$row[6] : null,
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

    if ($module !== 'kasse') {
        api_fail(400, 'Unbekannte Ressource');
    }

    $cols = "kasse_id, datum, ist, bemerkung, storno, kasseb_id_anfangsbestand, differenzsollist";

    if ($method === 'GET' && $action === 'list') {
        $db->query("SELECT $cols, dsfinvk_closing_id FROM vs_kasse ORDER BY kasse_id DESC");
        $result = [];
        while ($row = $db->fetch_row()) {
            $item = kasse_row_to_item($row);
            $item['dsfinvk_closing_id'] = $row[7] ?? null;
            $result[] = $item;
        }
        $db->free_result();
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'soll') {
        // Immer erreichbar, auch ohne can_view_umsatz (wie das Original).
        echo json_encode(kasse_service($db)->soll(), JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'get' && $id) {
        $db->query_params("SELECT $cols, time_id, kasseb_id_sollist, dsfinvk_closing_id FROM vs_kasse WHERE kasse_id = $1", [$id]);
        $row = $db->fetch_row();
        if (!$row) {
            $db->free_result();
            api_fail(404, 'Kassenabrechnung nicht gefunden');
        }
        $item = kasse_row_to_item($row);
        $item['_version'] = row_version($row);
        // $cols = kasse_id(0),datum(1),ist(2),bemerkung(3),storno(4),
        // kasseb_id_anfangsbestand(5),differenzsollist(6), dann angehaengt
        // time_id(7), kasseb_id_sollist(8), dsfinvk_closing_id(9).
        $anfangId = $row[5];
        $sollistId = $row[8];
        $item['dsfinvk_closing_id'] = $row[9];
        $db->free_result();
        $item = array_merge($item, kasse_service($db)->stornoStatus($id));
        if (!$item['abgeschlossen']) {
            $item['soll_info'] = kasse_service($db)->soll($id);
        } else {
            // Fuer Anzeige/Verifikation, ob die TSE-Buchungen tatsaechlich
            // durchgelaufen sind (analog "transaction_id" bei Rechnung-
            // Zahlungen).
            $db->query_params("SELECT transaction_id FROM vs_kasseb WHERE kasseb_id = $1", [$anfangId]);
            $item['anfangsbestand_transaction_id'] = $db->fetch_row()[0] ?? null;
            $db->free_result();
            if ($sollistId) {
                $db->query_params("SELECT transaction_id FROM vs_kasseb WHERE kasseb_id = $1", [$sollistId]);
                $item['sollist_transaction_id'] = $db->fetch_row()[0] ?? null;
                $db->free_result();
            } else {
                $item['sollist_transaction_id'] = null;
            }
        }
        echo json_encode($item, JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'create') {
        if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $datum = trim((string)($data['datum'] ?? ''));
        if ($datum === '') api_fail(422, 'Datum ist erforderlich');
        $ist = round((float)($data['ist'] ?? 0), 2);
        $bemerkung = (string)($data['bemerkung'] ?? '');

        $db->query_params(
            "INSERT INTO vs_kasse (datum, ist, bemerkung, time_id, storno) VALUES ($1,$2,$3,$4,'0') RETURNING kasse_id",
            [$datum, $ist, $bemerkung, time()]
        );
        // vs_kasse hat "con_datum" (UNIQUE auf datum) - pro Tag ist nur eine
        // Kassenabrechnung vorgesehen. Ohne diese Pruefung wuerde die
        // fehlgeschlagene Query (result=false) direkt in fetch_row()
        // krachen ("pg_fetch_row(): ... false given" statt einer
        // verstaendlichen Fehlermeldung).
        if ($db->result === false) {
            api_fail(422, 'Für dieses Datum existiert bereits eine Kassenabrechnung.');
        }
        $row = $db->fetch_row();
        $db->free_result();

        http_response_code(201);
        echo json_encode(['id' => (int)$row[0], 'success' => true]);
    } elseif ($method === 'POST' && $action === 'update' && $id) {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];

        // Gleiche Spaltenliste/-reihenfolge wie im "get"-Handler oben -
        // row_version() haesht die rohe Zeile, ein Spalten-Mismatch zwischen
        // GET und UPDATE wuerde sonst jede _version sofort als veraltet
        // erscheinen lassen (409 bei jedem Speichern).
        $db->query_params("SELECT $cols, time_id, kasseb_id_sollist, dsfinvk_closing_id FROM vs_kasse WHERE kasse_id = $1", [$id]);
        $current = $db->fetch_row();
        if (!$current) {
            $db->free_result();
            api_fail(404, 'Kassenabrechnung nicht gefunden');
        }
        $db->free_result();
        if (($data['_version'] ?? null) !== row_version($current)) {
            api_fail(409, 'Der Datensatz wurde zwischenzeitlich von jemand anderem geändert. Bitte neu laden.');
        }
        if (($current[4] ?? '0') === '1') {
            api_fail(422, 'Diese Kassenabrechnung ist storniert und kann nicht mehr geändert werden.');
        }

        $ist = round((float)($data['ist'] ?? 0), 2);
        $bemerkung = (string)($data['bemerkung'] ?? '');
        $tseAbschliessen = !empty($data['tse']);

        if (!$tseAbschliessen) {
            $db->query_params("UPDATE vs_kasse SET ist = $1, bemerkung = $2 WHERE kasse_id = $3", [$ist, $bemerkung, $id]);
            $db->free_result();
            echo json_encode(['success' => true]);
        } else {
            if (!$perm['can_view_umsatz']) api_fail(403, 'Keine Berechtigung für die Kassenabrechnung');
            if (!empty($current[5])) {
                api_fail(422, 'Diese Kassenabrechnung wurde bereits abgeschlossen.');
            }
            $zeit = (int)$current[7]; // time_id des Kassenabschlusses (seit "create" unveraendert)
            // DifferenzSollIst + Anfangsbestand signieren und buchen, siehe
            // KassenbuchungService::abschliessen().
            $abschluss = kasse_service($db)->abschliessen($id, $current[1], $zeit, $ist, $bemerkung);

            // DSFinV-K-Einreichung (Phase B, DSFinV-K-Plan): bewusst
            // AUSSERHALB der obigen Transaktion und best-effort/nicht
            // blockierend - die TSE-Signierung (die eigentliche gesetzliche
            // Aufzeichnungspflicht) ist bereits abgeschlossen und gueltig.
            // Schlaegt die Einreichung fehl, bleibt dsfinvk_closing_id NULL
            // und kann per kasse/dsfinvk_retry/{id} nachgeholt werden.
            $dsfinvkClosingId = null;
            [$dsfinvkToken, $dsfinvkFehler] = dsfinvk_client()->token();
            if (!$dsfinvkFehler) {
                $geschaeftsdatum = changedateformat($current[1], 'dd.mm.yyyy', 'yyyy-mm-dd');
                $closing = dsfinvk_closing_builder($db);
                [$vonTimeId, $bisTimeId] = $closing->fensterFuer($zeit, $geschaeftsdatum);
                [$dsfinvkClosingId, $dsfinvkFehler] = $closing->einreichen(dsfinvk_client(), $dsfinvkToken, (int)$id, $vonTimeId, $bisTimeId, $geschaeftsdatum);
            }
            if ($dsfinvkClosingId) {
                $db->query_params("UPDATE vs_kasse SET dsfinvk_closing_id = $1 WHERE kasse_id = $2", [$dsfinvkClosingId, $id]);
                $db->free_result();
            }

            // Export automatisch mit erzeugen (auf Nutzerwunsch): sobald der
            // cash_point_closing eingereicht ist, sofort auch den fertigen
            // Export (ZIP) fuer genau diesen Geschaeftstag auslösen - das
            // erspart den sonst noetigen manuellen Klick auf
            // dsfinvk.php. Ebenfalls best-effort: schlaegt dieser
            // Schritt fehl, bleibt der Kassenabschluss trotzdem gueltig
            // (der cash_point_closing selbst ist ja schon erfolgreich
            // eingereicht) - Export kann jederzeit nachtraeglich manuell
            // ausgeloest werden.
            $dsfinvkExportId = null;
            $dsfinvkExportFehler = null;
            if ($dsfinvkClosingId) {
                $geschaeftsdatum = changedateformat($current[1], 'dd.mm.yyyy', 'yyyy-mm-dd');
                [$dsfinvkExportId, $dsfinvkExportState, $dsfinvkExportFehler] = dsfinvk_client()->exportAusloesenMitRetry($dsfinvkToken, $geschaeftsdatum, $geschaeftsdatum, 'zip');
                if ($dsfinvkExportId) {
                    $db->query_params(
                        "INSERT INTO vs_dsfinvk_export (export_id, date_start, date_end, format, state, user_id, time_creation) VALUES ($1,$2,$3,'zip',$4,$5,$6)",
                        [$dsfinvkExportId, $geschaeftsdatum, $geschaeftsdatum, $dsfinvkExportState, $perm['user_id'], time()]
                    );
                    $db->free_result();
                }
            }

            echo json_encode([
                'success' => true,
                'dsfinvk_closing_id' => $dsfinvkClosingId,
                'dsfinvk_fehler' => $dsfinvkFehler,
                'dsfinvk_export_id' => $dsfinvkExportId,
                'dsfinvk_export_fehler' => $dsfinvkExportFehler,
                'differenz' => $abschluss['differenz'],
                'kasseb_id_anfangsbestand' => $abschluss['kasseb_id_anfangsbestand'],
            ]);
        }
    } elseif ($method === 'POST' && $action === 'storno' && $id) {
        if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
        if (!$perm['can_view_umsatz']) api_fail(403, 'Keine Berechtigung für die Kassenabrechnung');

        // Invertierte TSE-Buchungen, siehe KassenbuchungService::abschlussStornieren().
        kasse_service($db)->abschlussStornieren($id);

        echo json_encode(['success' => true]);
    } elseif ($method === 'POST' && $action === 'dsfinvk_retry' && $id) {
        // Nachhol-Endpunkt fuer eine zuvor fehlgeschlagene (best-effort)
        // DSFinV-K-Einreichung, siehe update-Handler oben. Reine
        // Wiederholung derselben Aggregation/Einreichung - keine erneute
        // TSE-Signierung (die ist bereits erfolgt).
        if (!$perm['can_view_umsatz']) api_fail(403, 'Keine Berechtigung für die Kassenabrechnung');

        $db->query_params("SELECT time_id, kasseb_id_anfangsbestand, dsfinvk_closing_id, storno, datum FROM vs_kasse WHERE kasse_id = $1", [$id]);
        $row = $db->fetch_row();
        $db->free_result();
        if (!$row) api_fail(404, 'Kassenabrechnung nicht gefunden');
        if (($row[3] ?? '0') === '1') api_fail(422, 'Diese Kassenabrechnung ist storniert.');
        if (empty($row[1])) api_fail(422, 'Diese Kassenabrechnung wurde noch nicht abgeschlossen.');
        if (!empty($row[2])) api_fail(422, 'Für diese Kassenabrechnung liegt bereits eine DSFinV-K-Einreichung vor.');

        [$token, $tokenError] = dsfinvk_client()->token();
        if ($tokenError) api_fail(502, $tokenError);

        // Fenster wie beim urspruenglichen Abschluss (ClosingBuilder::fenster()).
        $geschaeftsdatum = changedateformat($row[4], 'dd.mm.yyyy', 'yyyy-mm-dd');
        $closing = dsfinvk_closing_builder($db);
        [$vonTimeId, $bisTimeId] = $closing->fensterFuer((int)$row[0], $geschaeftsdatum);
        [$closingId, $error] = $closing->einreichen(dsfinvk_client(), $token, (int)$id, $vonTimeId, $bisTimeId, $geschaeftsdatum);
        if ($error) api_fail(502, $error);

        $db->query_params("UPDATE vs_kasse SET dsfinvk_closing_id = $1 WHERE kasse_id = $2", [$closingId, $id]);
        $db->free_result();

        // Wie im update-Handler: Export fuer genau diesen Geschaeftstag
        // gleich mit erzeugen, nicht erst beim naechsten manuellen Klick.
        $geschaeftsdatum = changedateformat($row[4], 'dd.mm.yyyy', 'yyyy-mm-dd');
        [$exportId, $exportState, $exportFehler] = dsfinvk_client()->exportAusloesenMitRetry($token, $geschaeftsdatum, $geschaeftsdatum, 'zip');
        if ($exportId) {
            $db->query_params(
                "INSERT INTO vs_dsfinvk_export (export_id, date_start, date_end, format, state, user_id, time_creation) VALUES ($1,$2,$3,'zip',$4,$5,$6)",
                [$exportId, $geschaeftsdatum, $geschaeftsdatum, $exportState, $perm['user_id'], time()]
            );
            $db->free_result();
        }

        echo json_encode([
            'success' => true,
            'dsfinvk_closing_id' => $closingId,
            'dsfinvk_export_id' => $exportId,
            'dsfinvk_export_fehler' => $exportFehler,
        ]);
    } elseif ($method === 'DELETE' && $action === 'test_cleanup') {
        // NUR fuer Testdaten (tests/test_kasse_abrechnung.py) - siehe
        // kassenbewegung-api.php::test_cleanup fuer dieselbe
        // Begruendung (Kasse ist praxisweit, kein AUTOTEST_-Besitzerbezug
        // moeglich). Hart auf "bemerkung LIKE 'AUTOTEST_%'" begrenzt.
        $db->query("SELECT kasse_id, kasseb_id_sollist, kasseb_id_anfangsbestand, dsfinvk_closing_id, datum FROM vs_kasse WHERE bemerkung LIKE 'AUTOTEST\\_%'");
        $rows = [];
        while ($row = $db->fetch_row()) $rows[] = $row;
        $db->free_result();

        [$dsfinvkToken] = dsfinvk_client()->token();

        foreach ($rows as [$kasseId, $sollistId, $anfangId, $closingId, $datumRoh]) {
            // Best-effort: auch die DSFinV-K-Testeinreichung in der Sandbox
            // wieder entfernen, damit der geteilte Fiskaly-Account nicht mit
            // Testdaten zumuellt (siehe Plan, Grundsatzentscheidung 2).
            if ($closingId && $dsfinvkToken) {
                dsfinvk_client()->cashPointClosingLoeschen($dsfinvkToken, $closingId);
            }
            // Den automatisch miterzeugten Export-Tracking-Eintrag (siehe
            // update-Handler) fuer diesen Geschaeftstag ebenfalls entfernen -
            // die Datei selbst bleibt bei Fiskaly bestehen (nicht loeschbar),
            // aber unsere lokale "Meine Exports"-Liste soll nicht mit
            // Testdaten zumuellen.
            $geschaeftsdatum = changedateformat($datumRoh, 'dd.mm.yyyy', 'yyyy-mm-dd');
            $db->query_params("DELETE FROM vs_dsfinvk_export WHERE date_start = $1 AND date_end = $1", [$geschaeftsdatum]);
            $db->free_result();
            foreach ([$sollistId, $anfangId] as $kassebId) {
                if (empty($kassebId)) continue;
                $db->query_params("DELETE FROM vs_transaction WHERE tse_rnr = $1", [(string)$kassebId]);
                $db->free_result();
                $db->query_params("DELETE FROM vs_kasseb WHERE kasseb_id = $1", [$kassebId]);
                $db->free_result();
            }
            $db->query_params("DELETE FROM vs_kasse WHERE kasse_id = $1", [$kasseId]);
            $db->free_result();
        }
        echo json_encode(['success' => true, 'removed' => count($rows)]);
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (\Vetsoft\Kasse\KasseFehler $e) {
    api_fail($e->status, $e->getMessage());
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
