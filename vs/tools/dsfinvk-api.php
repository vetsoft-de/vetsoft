<?php
/*
 *      dsfinvk-api.php
 *      REST-API fuer den DSFinV-K-Export (Neubau, siehe Plan
 *      "DSFinV-K-Export — Neubau (Phasenplan)",
 *      Plan-Datei außerhalb des Repos).
 *
 *      Modul "export":
 *      - POST export/create (date_start, date_end 'YYYY-MM-DD', format
 *        'zip'/'tar'): loest bei Fiskaly einen Export ueber die uns
 *        gehoerenden cash_point_closings im gewaehlten Geschaeftsdatums-
 *        Zeitraum aus (business_date_start/end - siehe dsfinvk_lib.php fuer
 *        die empirische Begruendung, warum NICHT start_date/end_date genutzt
 *        wird), legt sofort eine Zeile in vs_dsfinvk_export an.
 *      - GET export/list: unsere eigenen Exports aus vs_dsfinvk_export
 *        (NICHT Fiskalys globale /exports-Liste - der Sandbox-Account wird
 *        von vielen fremden Tests mitbenutzt, siehe Plan). Aktualisiert den
 *        Status nicht-terminaler Eintraege live gegen Fiskaly nach.
 *      - GET export/download/:id: Proxy-Download (Frontend braucht/bekommt
 *        nie eigene Fiskaly-Credentials).
 *      Modul "journal" (TSE Phase 3):
 *      - GET journal/waisen: bei Fiskaly signierte Belege (Journal-Zustand
 *        FINISHED), auf die keine gespeicherte Buchung verweist - weder
 *        vs_bezahlt noch vs_kasseb. Entstehen, wenn die fachliche Buchung
 *        nach dem Signieren zurueckgerollt wurde (TSE-Fehler bei einem
 *        spaeteren Schritt, Abbruch). Solche Belege fehlen im DSFinV-K-
 *        Abschluss, stehen aber im TSE-Export - zur Pruefung und
 *        Dokumentation. Nur Belege seit dem Journal mit Zustand (Phase 2).
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php"; // wg. changedateformat() - vs_kasse.datum kommt als "DD.MM.YYYY" (datestyle=german)
include_once "../vs_office_inc/config.inc.php";
include_once "../vs_lib/dsfinvk_lib.php";

function dsfinvk_export_row_to_item($row)
{
    return [
        'export_id' => $row[0],
        'date_start' => $row[1],
        'date_end' => $row[2],
        'format' => $row[3],
        'state' => $row[4],
        'time_creation' => (int)$row[5],
    ];
}

$terminaleZustaende = ['COMPLETED', 'FAILED', 'ERROR'];

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';
    $id = $path[2] ?? null;

    if ($module === 'journal' && $method === 'GET' && $action === 'waisen') {
        if (!$perm['can_view_umsatz']) api_fail(403, 'Keine Berechtigung für die Kassenprüfung');
        if (!dsfinvk_closing_builder($db)->spalteVorhanden('vs_transaction', 'state')) {
            echo json_encode([]);
            exit;
        }
        $mitForderung = dsfinvk_closing_builder($db)->spalteVorhanden('vs_bezahlt', 'transaction_id_forderung')
            ? " OR b.transaction_id_forderung = t.transaction_id" : "";
        $ohneAusbuchung = dsfinvk_closing_builder($db)->spalteVorhanden('vs_ausbuchung', 'transaction_id')
            ? "AND NOT EXISTS (SELECT 1 FROM vs_ausbuchung a WHERE a.transaction_id = t.transaction_id) " : "";
        $db->query_params(
            "SELECT t.transaction_id, t.gv_typ, t.tse_rnr, t.ref_typ, t.ref_id, t.behandlung_id, t.json::text " .
            "FROM vs_transaction t WHERE t.state = 'FINISHED' AND t.gv_typ NOT IN ('Init','Abbruch') " .
            "AND NOT EXISTS (SELECT 1 FROM vs_bezahlt b WHERE b.transaction_id = t.transaction_id$mitForderung) " .
            "AND NOT EXISTS (SELECT 1 FROM vs_kasseb k WHERE k.transaction_id = t.transaction_id OR k.transaction_id_storno = t.transaction_id) " .
            $ohneAusbuchung .
            "ORDER BY t.id DESC LIMIT 500",
            []
        );
        $liste = [];
        while ($row = $db->fetch_row()) {
            $data = json_decode((string)$row[6], true) ?: [];
            $receipt = $data['schema']['standard_v1']['receipt'] ?? [];
            $zahlung = 0.0;
            foreach ($receipt['amounts_per_payment_type'] ?? [] as $p) $zahlung += (float)$p['amount'];
            $umsatz = 0.0;
            foreach ($receipt['amounts_per_vat_rate'] ?? [] as $v) $umsatz += (float)$v['amount'];
            $liste[] = [
                'transaction_id' => $row[0],
                'gv_typ' => $row[1],
                'tse_rnr' => $row[2],
                'ref_typ' => $row[3],
                'ref_id' => $row[4],
                'behandlung_id' => $row[5] !== null ? (int)$row[5] : null,
                'nummer' => $data['number'] ?? null,
                'zeit' => isset($data['time_end']) ? date('Y-m-d H:i:s', (int)$data['time_end']) : null,
                'zahlung' => round($zahlung, 2),
                'betrag' => round($umsatz, 2),
            ];
        }
        $db->free_result();
        echo json_encode($liste, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($module !== 'export') {
        api_fail(400, 'Unbekannte Ressource');
    }

    if ($method === 'POST' && $action === 'create') {
        if (!$perm['can_view_umsatz']) api_fail(403, 'Keine Berechtigung für DSFinV-K-Exporte');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $dateStart = trim((string)($data['date_start'] ?? ''));
        $dateEnd = trim((string)($data['date_end'] ?? ''));
        $format = ($data['format'] ?? 'zip') === 'tar' ? 'tar' : 'zip';

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStart) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateEnd)) {
            api_fail(422, 'date_start/date_end müssen im Format YYYY-MM-DD angegeben werden');
        }
        if ($dateStart > $dateEnd) {
            api_fail(422, 'date_start darf nicht nach date_end liegen');
        }

        [$token, $tokenError] = dsfinvk_client()->token();
        if ($tokenError) api_fail(502, $tokenError);

        [$exportId, $state, $error] = dsfinvk_client()->exportAusloesen($token, $dateStart, $dateEnd, $format);
        if ($error) api_fail(422, $error);

        $db->query_params(
            "INSERT INTO vs_dsfinvk_export (export_id, date_start, date_end, format, state, user_id, time_creation) VALUES ($1,$2,$3,$4,$5,$6,$7)",
            [$exportId, $dateStart, $dateEnd, $format, $state, $perm['user_id'], time()]
        );
        $db->free_result();

        http_response_code(201);
        echo json_encode(['export_id' => $exportId, 'state' => $state, 'success' => true]);
    } elseif ($method === 'GET' && $action === 'list') {
        if (!$perm['can_view_umsatz']) api_fail(403, 'Keine Berechtigung für DSFinV-K-Exporte');
        $db->query("SELECT export_id, date_start, date_end, format, state, time_creation FROM vs_dsfinvk_export ORDER BY time_creation DESC");
        $rows = [];
        while ($row = $db->fetch_row()) $rows[] = $row;
        $db->free_result();

        $nichtTerminal = array_filter($rows, fn($r) => !in_array($r[4], $terminaleZustaende, true));
        if (!empty($nichtTerminal)) {
            [$token, $tokenError] = dsfinvk_client()->token();
            if (!$tokenError) {
                foreach ($nichtTerminal as $r) {
                    [$state, $err] = dsfinvk_client()->exportStatus($token, $r[0]);
                    if (!$err && $state && $state !== $r[4]) {
                        $db->query_params("UPDATE vs_dsfinvk_export SET state = $1 WHERE export_id = $2", [$state, $r[0]]);
                        $db->free_result();
                        $r[4] = $state;
                    }
                }
            }
        }

        echo json_encode(array_map('dsfinvk_export_row_to_item', $rows), JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'download' && $id) {
        if (!$perm['can_view_umsatz']) api_fail(403, 'Keine Berechtigung für DSFinV-K-Exporte');
        $db->query_params("SELECT format FROM vs_dsfinvk_export WHERE export_id = $1", [$id]);
        $row = $db->fetch_row();
        $db->free_result();
        if (!$row) api_fail(404, 'Export nicht gefunden');
        $format = $row[0];

        [$token, $tokenError] = dsfinvk_client()->token();
        if ($tokenError) api_fail(502, $tokenError);

        [$content, $error] = dsfinvk_client()->exportHerunterladen($token, $id);
        if ($error) api_fail(502, $error);

        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="dsfinvk_export_' . $id . '.' . $format . '"');
        header('Content-Length: ' . strlen($content));
        echo $content;
        $db->close();
        exit;
    } elseif ($method === 'POST' && $action === 'bulk_recorrect') {
        // Phase D: Zeitraum-Massenkorrektur (siehe Plan). Setzt alle in
        // diesem Zeitraum bereits eingereichten cash_point_closings ungueltig
        // und ersetzt sie durch neu berechnete (z.B. nach einem nachtraeglich
        // entdeckten Aggregationsfehler wie dem MwSt-Split-Bug, Grundsatz-
        // entscheidung 1). Wenn der angefragte Zeitraum weiter zurueckreicht
        // als Daten vorhanden sind, liefert die WHERE-Bedingung unten einfach
        // nur die tatsaechlich vorhandene (kleinere) Teilmenge - kein
        // Sonderfall noetig, siehe "actual_date_start" in der Antwort.
        if (!$perm['can_view_umsatz']) api_fail(403, 'Keine Berechtigung für DSFinV-K-Exporte');
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $dateStart = trim((string)($data['date_start'] ?? ''));
        $dateEnd = trim((string)($data['date_end'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStart) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateEnd)) {
            api_fail(422, 'date_start/date_end müssen im Format YYYY-MM-DD angegeben werden');
        }
        if ($dateStart > $dateEnd) {
            api_fail(422, 'date_start darf nicht nach date_end liegen');
        }

        [$token, $tokenError] = dsfinvk_client()->token();
        if ($tokenError) api_fail(502, $tokenError);

        // Neuester zuerst (siehe Plan: nur der jeweils neueste, nicht
        // geloeschte cash_point_closing ist bei Fiskaly loeschbar - analog zu
        // unserer eigenen KassenbuchungService::stornoStatus()-Regel).
        $db->query_params(
            "SELECT kasse_id, time_id, datum, dsfinvk_closing_id FROM vs_kasse " .
            "WHERE datum BETWEEN $1 AND $2 AND dsfinvk_closing_id IS NOT NULL AND storno <> '1' " .
            "ORDER BY kasse_id DESC",
            [$dateStart, $dateEnd]
        );
        $betroffene = [];
        while ($row = $db->fetch_row()) $betroffene[] = $row;
        $db->free_result();

        // Abschluesse der frueheren Oberflaeche enthalten die Einzelaufzeichnungen
        // und werden nie ersetzt. Erst alle
        // pruefen, dann loeschen.
        foreach ($betroffene as [$kasseId, , $datumRoh, $alterClosingId]) {
            [$alt, $pruefFehler] = dsfinvk_client()->istAltAbschluss($token, $alterClosingId);
            if ($pruefFehler) api_fail(502, "Kasse $kasseId: $pruefFehler");
            if ($alt) api_fail(422, "Der Kassenabschluss vom $datumRoh stammt von der früheren Oberfläche und wird nicht ersetzt. Bitte einen späteren Zeitraum wählen. Es wurde nichts geändert.");
        }

        $fehler = [];
        $korrigiert = 0;
        $actualDateStart = null;

        foreach ($betroffene as [$kasseId, $zeit, $datumRoh, $alterClosingId]) {
            // vs_kasse.datum kommt roh als "DD.MM.YYYY" (datestyle=german,
            // siehe vs_db_objects.php) - fuer Vergleiche/Ausgabe nach ISO
            // (YYYY-MM-DD) umwandeln, wie ueberall sonst in den *-
            // api.php-Dateien (field_to_json()).
            $datum = changedateformat($datumRoh, 'dd.mm.yyyy', 'yyyy-mm-dd');
            if ($actualDateStart === null || $datum < $actualDateStart) $actualDateStart = $datum;

            // Nur löschen, wenn der Ersatz für diesen Client bereits vorliegt.
            $closing = dsfinvk_closing_builder($db);
            [$vonTimeId, $bisTimeId] = $closing->fensterFuer((int)$zeit, $datum);
            [$ersatz, $bauFehler] = $closing->bauen((int)$kasseId, $vonTimeId, $bisTimeId, $datum, dsfinvk_client()->clientId());
            if ($ersatz === null) {
                $fehler[] = "Kasse $kasseId: $bauFehler";
                continue;
            }

            $loeschFehler = dsfinvk_client()->cashPointClosingLoeschen($token, $alterClosingId);
            if ($loeschFehler) {
                $fehler[] = "Kasse $kasseId: $loeschFehler";
                continue;
            }

            [$neuerClosingId, $submitFehler] = dsfinvk_client()->cashPointClosingEinreichen($token, $ersatz);
            if ($submitFehler) {
                $fehler[] = "Kasse $kasseId: $submitFehler";
                continue;
            }

            $db->query_params("UPDATE vs_kasse SET dsfinvk_closing_id = $1 WHERE kasse_id = $2", [$neuerClosingId, $kasseId]);
            $db->free_result();
            $korrigiert++;
        }

        $exportId = null;
        $exportState = null;
        if ($korrigiert > 0) {
            [$exportId, $exportState, $exportFehler] = dsfinvk_client()->exportAusloesenMitRetry($token, $actualDateStart, $dateEnd, 'zip');
            if ($exportFehler) {
                $fehler[] = 'Automatischer Export: ' . $exportFehler;
            } else {
                $db->query_params(
                    "INSERT INTO vs_dsfinvk_export (export_id, date_start, date_end, format, state, user_id, time_creation) VALUES ($1,$2,$3,'zip',$4,$5,$6)",
                    [$exportId, $actualDateStart, $dateEnd, $exportState, $perm['user_id'], time()]
                );
                $db->free_result();
            }
        }

        echo json_encode([
            'success' => true,
            'anzahl_gefunden' => count($betroffene),
            'anzahl_korrigiert' => $korrigiert,
            'actual_date_start' => $actualDateStart,
            'export_id' => $exportId,
            'fehler' => $fehler ?: null,
        ], JSON_UNESCAPED_UNICODE);
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
