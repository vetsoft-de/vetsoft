<?php
/*
 *      umsatzbilanz-api.php
 *      REST-API fuer die Seite "Umsätze - Bilanzierung". Portiert die
 *      Geschaeftslogik aus dem klassischen tools/umsatz_bilanz_2026.php
 *      (Tagesuebersicht + Soll/Haben-Bilanzierungsexport "ab 2026") 1:1 in
 *      die neue Vue3/REST-Architektur. Neben, nicht anstelle des klassischen
 *      Skripts. Gate wie im Original: can_view_umsatz.
 *
 *      Die Bilanz-Exportquery (UNION aus generierten 19%/7%-Umsaetzen, den
 *      tatsaechlich bezahlten Transaktionen aus vs_v_umsatz und den
 *      Kassenbuch-Bewegungen) ist bewusst unveraendert aus dem Original
 *      uebernommen - das ist Buchhaltungsdaten fuer den Steuerberater, hier
 *      wird nichts an der Fachlogik "verbessert".
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php";
include_once "../vs_office_inc/config.inc.php";

// Baut die Soll/Haben-Bilanzierungsquery fuer den Zeitraum $von/$bis auf -
// identisch zur UNION-Query aus tools/umsatz_bilanz_2026.php::tagesumsaetze().
// Wird sowohl fuer die JSON-Vorschau (Aktion "bilanz") als auch den
// CSV-Export (Aktion "export") verwendet, damit beide garantiert dieselben
// Zeilen liefern.
function umsatzbilanz_query()
{
    return "select Umsatz::numeric, SollHaben::text, Konto::integer, GegenKonto::integer, behandlung_id::integer, datum::date, transaction::text, bezahlt_id::text, rechnungnummer::text, besitzer::text
from
(
--- Generierung der Transaktion durch Behandlungspositionen in der Behandlung. Dabei werden auch die zu zahlenden Preise eingetragen
--- 19%
    select brutto_a as Umsatz, 'S' as SollHaben, 4400 as Konto, bes.besitzer_id as GegenKonto, b.behandlung_id, b.datum, 'generiert_19' as transaction, 'unbezahlt_19' as bezahlt_id, r.rechnungnummer, bes.vorname || ' ' || bes.name as besitzer
from vs_behandlung b left join vs_rechnung r on b.rechnung_id = r.rechnung_id
JOIN vs_patient p ON b.patient_id = p.patient_id
JOIN vs_besitzer bes ON p.besitzer_id = bes.besitzer_id
    and exists (
        select 1
from vs_behposition pos
where pos.behandlung_id = b.behandlung_id)
        and b.brutto_a > 0
        and b.datum >= $1 and b.datum <= $2
union
--- 7%
    select brutto_b as Umsatz, 'S' as SollHaben, 4300 as Konto, bes.besitzer_id as GegenKonto, b.behandlung_id, b.datum, 'generiert_7' as transaction, 'unbezahlt_7' as bezahlt_id, r.rechnungnummer, bes.vorname || ' ' || bes.name as besitzer
from vs_behandlung b left join vs_rechnung r on b.rechnung_id = r.rechnung_id
JOIN vs_patient p ON b.patient_id = p.patient_id
JOIN vs_besitzer bes ON p.besitzer_id = bes.besitzer_id
    and exists (
        select 1
from vs_behposition pos
where pos.behandlung_id = b.behandlung_id)
        and b.brutto_b > 0
        and b.datum >= $1 and b.datum <= $2
union
--- aus der vvu die bezahlten Transaktionen ohne Ueberweisungen
--- 19%
    select abs(vvu.brutto_a) as Umsatz, case
            when vvu.brutto_a > 0 then 'S'
            when vvu.brutto_a < 0 then 'H'
        end
   as SollHaben, vvu.besitzer_id as Konto, case
            when vvu.typ = 'B' then 1600
            when vvu.typ = 'K' then 1461
        end
   as GegenKonto, vvu.behandlung_id, vvu.datum, vvu.transaction_id::text as transaction, vvu.bezahlt_id::text as bezahlt_id, vvu.rechnungnummer, vvu.besitzer
from vs_v_umsatz vvu
   where abs(vvu.brutto_a) > 0
        and vvu.typ != 'U'
        and vvu.datum >= $1 and vvu.datum <= $2
union
--- 7%
    select abs(vvu.brutto_b) as Umsatz, case
            when vvu.brutto_b > 0 then 'S'
            when vvu.brutto_b < 0 then 'H'
        end
   as SollHaben, vvu.besitzer_id as Konto, case
            when vvu.typ = 'B' then 1600
            when vvu.typ = 'K' then 1461
        end
   as GegenKonto, vvu.behandlung_id, vvu.datum, vvu.transaction_id::text as transaction, vvu.bezahlt_id::text as bezahlt_id, vvu.rechnungnummer, vvu.besitzer
from vs_v_umsatz vvu
   where abs(vvu.brutto_b) > 0
        and vvu.typ != 'U'
        and vvu.datum >= $1 and vvu.datum <= $2
union
--- zuletzt das aus den Kassenbewegungen
select abs(kb.betrag) as Umsatz, case
            when kb.betrag > 0 then 'S'
            when kb.betrag  < 0 then 'H'
        end
   as SollHaben,
   case
            when kb.gv_typ = 'Privatentnahme' then 2100
            when kb.gv_typ = 'Geldtransit' then 1460
            when kb.gv_typ = 'Auszahlung' then 6300
            when kb.gv_typ = 'Privateinlage' then 2180
        end
   as Konto,
    1461 as GegenKonto,
   '000' as behandlung_id, kb.datum, z.transaction_id::text as transaction, z.bezahlt_id::text, 'KASSENBUCH' as rechnungnummer, kb.gv_typ as besitzer
   from vs_kasseb kb left join vs_bezahlt z on kb.transaction_id = z.transaction_id
    where
    kb.datum >= $1 and kb.datum <= $2
    and kb.gv_typ in ('Privatentnahme', 'Geldtransit', 'Auszahlung', 'Privateinlage')
) as alles
order by
    6,9,8 desc";
}

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? '';

    if ($module !== 'umsatzbilanz') {
        api_fail(400, 'Unbekannte Ressource');
    }

    if (!$perm['can_view_umsatz']) {
        api_fail(403, 'Keine Berechtigung für Umsätze - Bilanzierung');
    }

    if ($method === 'GET' && $action === 'tagesliste') {
        $von = $_GET['von'] ?? date('Y-m-d');
        $bis = $_GET['bis'] ?? date('Y-m-d');

        $db->query_params(
            "Select datum, sum(brutto) brutto, sum(ta_leistung) as leistung, sum(brutto_b) as brutto_b, " .
            "sum(brutto_abgabemed) as brutto_abgabemed, sum(bar) as bar, sum(karte) as karte, sum(offen) as offen " .
            "from vs_v_umsatz where datum >= $1 and datum <= $2 group by datum order by datum desc",
            [$von, $bis]
        );
        $items = [];
        while ($row = $db->fetch_row()) {
            $items[] = [
                'datum' => field_to_json($row[0], ['type' => 'date']),
                'brutto' => round((float)$row[1], 2),
                'leistung' => round((float)$row[2], 2),
                'brutto_b' => round((float)$row[3], 2),
                'brutto_abgabemed' => round((float)($row[4] ?? 0), 2),
                'bar' => round((float)($row[5] ?? 0), 2),
                'karte' => round((float)($row[6] ?? 0), 2),
                'offen' => round((float)$row[7], 2),
            ];
        }
        $db->free_result();

        $db->query_params(
            "Select sum(brutto), sum(offen), sum(brutto)-sum(offen) from vs_v_umsatz where datum >= $1 and datum <= $2",
            [$von, $bis]
        );
        $srow = $db->fetch_row();
        $db->free_result();

        echo json_encode([
            'items' => $items,
            'von' => $von,
            'bis' => $bis,
            'summe' => round((float)($srow[0] ?? 0), 2),
            'offen' => round((float)($srow[1] ?? 0), 2),
            'bezahlt' => round((float)($srow[2] ?? 0), 2),
        ], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'detail') {
        $datum = $_GET['datum'] ?? '';
        if ($datum === '') {
            api_fail(422, 'datum erforderlich');
        }

        $db->query_params(
            "Select behandlung_id, datum, brutto, ta_leistung, brutto_b, brutto_abgabemed, bar, karte, offen, " .
            "diagnose, patient, besitzer, besitzer_id from vs_v_umsatz where datum = $1",
            [$datum]
        );
        $items = [];
        while ($row = $db->fetch_row()) {
            $items[] = [
                'behandlung_id' => (int)$row[0],
                'datum' => field_to_json($row[1], ['type' => 'date']),
                'brutto' => round((float)$row[2], 2),
                'ta_leistung' => round((float)($row[3] ?? 0), 2),
                'brutto_b' => round((float)($row[4] ?? 0), 2),
                'brutto_abgabemed' => round((float)($row[5] ?? 0), 2),
                'bar' => round((float)($row[6] ?? 0), 2),
                'karte' => round((float)($row[7] ?? 0), 2),
                'offen' => round((float)($row[8] ?? 0), 2),
                'diagnose' => $row[9] ?? '',
                'patient' => $row[10],
                'besitzer' => $row[11],
                'besitzer_id' => (int)$row[12],
            ];
        }
        $db->free_result();
        echo json_encode(['items' => $items], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'bilanz') {
        $von = $_GET['von'] ?? date('Y-m-d');
        $bis = $_GET['bis'] ?? date('Y-m-d');

        $db->query_params(umsatzbilanz_query(), [$von, $bis]);
        $items = [];
        while ($row = $db->fetch_row()) {
            $items[] = [
                'umsatz' => round((float)$row[0], 2),
                'soll_haben' => $row[1],
                'konto' => $row[2] !== null ? (int)$row[2] : null,
                'gegenkonto' => $row[3] !== null ? (int)$row[3] : null,
                'behandlung_id' => $row[4],
                'datum' => field_to_json($row[5], ['type' => 'date']),
                'transaction' => $row[6],
                'bezahlt_id' => $row[7],
                'rechnungnummer' => $row[8] ?? '',
                'besitzer' => $row[9],
            ];
        }
        $db->free_result();
        echo json_encode(['items' => $items], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'export') {
        $von = $_GET['von'] ?? date('Y-m-d');
        $bis = $_GET['bis'] ?? date('Y-m-d');

        $db->query_params(umsatzbilanz_query(), [$von, $bis]);
        $rows = [];
        while ($row = $db->fetch_row()) {
            $rows[] = [
                ptc($row[0]),
                $row[1],
                $row[2],
                $row[3],
                ptc($row[4]),
                d_db2dis($row[5]),
                $row[6],
                ptc($row[7]),
                $row[8],
                $row[9],
            ];
        }
        $db->free_result();
        $db->close();

        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"Bilanz" . date('Y-m-d') . ".csv\"");
        $fp = fopen('php://output', 'w');
        fputcsv($fp, ['Umsatz', 'Soll/Haben', 'Konto', 'Gegenkonto', 'Behandlung_Id', 'Datum', 'Transaction', 'Bezahlt_Id', 'ReNr', 'Besitzer'], ';', '"', '');
        foreach ($rows as $row) {
            fputcsv($fp, $row, ';', '"', '');
        }
        fclose($fp);
        exit();
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
