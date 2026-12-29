<?php
/*
 *      zahlung-abgabe-api.php
 *      REST-API fuer die Seite "Zahlungseingänge".
 *
 *      Die export-Action erzeugt die beiden Zahlungseingangs-Formate:
 *        - DATEV EXTF Zahlungseingangs-Buchungsstapel (Header 700, Version 13)
 *        - Lexware ASCII/ANSI Zahlungseingaege (Desktopprodukte)
 *      Beide enthalten nur tatsaechliche Zahlungseingaege. Offene Forderungen
 *      und Kassenbewegungen bleiben dem separaten ADDISON-Buchhaltungsjournal
 *      vorbehalten.
 *      Die Formatkennung kommt als Parameter `format` mit dem Download.
 *      Fehlt sie oder ist sie unbekannt, wird kein Format geraten. Die alten
 *      Vetsoft-Sonderformate werden nicht mehr angeboten.
 *
 *      Dazu kommen Tagesliste, Detailansicht und Buchungszeitraum. Gate wie
 *      bisher: can_view_umsatz.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php";
include_once "../vs_lib/Buchhaltung/Exportformate.php";
include_once "../vs_lib/Buchhaltung/Exporteure.php";
include_once "../vs_office_inc/config.inc.php";

// Die Formaterzeugung liegt in vs_lib/Buchhaltung/Exporteure.php. Alte
// Vetsoft-Sonderformate werden nicht mehr angeboten.

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? '';

    if ($module !== 'zahlung_abgabe') {
        api_fail(400, 'Unbekannte Ressource');
    }

    if (!$perm['can_view_umsatz']) {
        api_fail(403, 'Keine Berechtigung für Zahlungseingänge');
    }

    if ($method === 'GET' && $action === 'tagesliste') {
        $von = $_GET['von'] ?? date('Y-m-01');
        $bis = $_GET['bis'] ?? date('Y-m-d');

        $db->query_params(
            "SELECT z.datum, z.typ, w.bezeichnung, " .
            "SUM(z.brutto_a - COALESCE(z.brutto_abgabemed, 0)) AS leistung, " .
            "SUM(COALESCE(z.brutto_abgabemed, 0)) AS arznei, " .
            "SUM(z.brutto_b) AS futter, SUM(z.betrag) AS gesamt, COUNT(*) AS anzahl " .
            "FROM vs_bezahlt z LEFT JOIN vs_zahlweise w ON w.kurz = z.typ " .
            "WHERE z.datum >= $1 AND z.datum <= $2 " .
            "GROUP BY z.datum, z.typ, w.bezeichnung " .
            "ORDER BY z.datum DESC, z.typ",
            [$von, $bis]
        );
        $result = [];
        $gesamtsumme = 0.0;
        while ($row = $db->fetch_row()) {
            $gesamt = round((float)$row[6], 2);
            $gesamtsumme += $gesamt;
            $result[] = [
                'datum' => field_to_json($row[0], ['type' => 'date']),
                'typ' => $row[1],
                'typ_bezeichnung' => $row[2] ?? $row[1],
                'leistung' => round((float)$row[3], 2),
                'arznei' => round((float)$row[4], 2),
                'futter' => round((float)$row[5], 2),
                'gesamt' => $gesamt,
                'anzahl' => (int)$row[7],
            ];
        }
        $db->free_result();
        echo json_encode(['items' => $result, 'gesamtsumme' => round($gesamtsumme, 2), 'von' => $von, 'bis' => $bis], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'export') {
        $von = $_GET['von'] ?? date('Y-m-01');
        $bis = $_GET['bis'] ?? date('Y-m-d');
        // Das Format wird direkt mit dem Download gewaehlt. Eine fehlende oder
        // unbekannte Kennung darf nicht still auf ein anderes Format fallen.
        $format = trim((string)($_GET['format'] ?? ''));
        if (!\Vetsoft\Buchhaltung\Exportformate::istGueltig($format)) {
            api_fail(422, 'Bitte ein gültiges Buchhaltungsformat wählen');
        }

        try {
            if ($format === \Vetsoft\Buchhaltung\Exportformate::DATEV_EXTF) {
                $inhalt = \Vetsoft\Buchhaltung\Exporteure::cp1252(
                    \Vetsoft\Buchhaltung\Exporteure::datevExtf($db, $von, $bis)
                );
                header('Content-Type: text/csv; charset=windows-1252');
                header('Content-Disposition: attachment; filename="EXTF_Buchungsstapel.csv"');
            } else {
                $inhalt = \Vetsoft\Buchhaltung\Exporteure::cp1252(
                    \Vetsoft\Buchhaltung\Exporteure::lexwareAscii($db, $von, $bis)
                );
                header('Content-Type: text/plain; charset=windows-1252');
                header('Content-Disposition: attachment; filename="Lexware_Buchungsdaten.txt"');
            }
        } catch (InvalidArgumentException $e) {
            api_fail(422, $e->getMessage());
        }
        echo $inhalt;
        exit;
    } elseif ($method === 'GET' && $action === 'detail') {
        $datum = $_GET['datum'] ?? '';
        $typ = $_GET['typ'] ?? '';
        if ($datum === '' || $typ === '') {
            api_fail(422, 'datum und typ erforderlich');
        }

        $db->query_params(
            "SELECT z.bezahlt_id, z.datum, z.betrag, z.brutto_a, z.brutto_b, z.brutto_abgabemed, " .
            "z.gebucht, b.besitzer_id, b.name, b.vorname, p.name, h.diagnose " .
            "FROM vs_bezahlt z, vs_behandlung h, vs_patient p, vs_besitzer b " .
            "WHERE z.behandlung_id = h.behandlung_id AND h.patient_id = p.patient_id " .
            "AND p.besitzer_id = b.besitzer_id AND z.datum = $1 AND z.typ = $2 " .
            "ORDER BY z.bezahlt_id",
            [$datum, $typ]
        );
        $result = [];
        while ($row = $db->fetch_row()) {
            $result[] = [
                'bezahlt_id' => (int)$row[0],
                'datum' => field_to_json($row[1], ['type' => 'date']),
                'betrag' => round((float)$row[2], 2),
                'brutto_a' => round((float)$row[3], 2),
                'brutto_b' => round((float)$row[4], 2),
                'brutto_abgabemed' => round((float)($row[5] ?? 0), 2),
                'gebucht' => $row[6] === '1',
                'besitzer_id' => (int)$row[7],
                'besitzer_name' => $row[8],
                'besitzer_vorname' => $row[9] ?? '',
                'patient_name' => $row[10],
                'diagnose' => $row[11] ?? '',
            ];
        }
        $db->free_result();
        echo json_encode(['items' => $result], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'set_buchung') {
        $body = json_decode(file_get_contents('php://input'), true) ?? [];
        $von = $body['von'] ?? '';
        $bis = $body['bis'] ?? '';
        if ($von === '' || $bis === '' || !array_key_exists('gebucht', $body)) {
            api_fail(422, 'von, bis und gebucht sind erforderlich');
        }
        $gebucht = $body['gebucht'] ? '1' : '0';

        $db->query_params(
            "UPDATE vs_bezahlt SET gebucht = $1 WHERE datum >= $2 AND datum <= $3",
            [$gebucht, $von, $bis]
        );
        if ($db->result === false) {
            api_fail(422, 'Buchungszeitraum konnte nicht geändert werden.');
        }
        $anzahl = pg_affected_rows($db->result);
        $db->free_result();
        echo json_encode(['success' => true, 'anzahl' => $anzahl], JSON_UNESCAPED_UNICODE);
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
