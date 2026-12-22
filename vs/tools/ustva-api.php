<?php
/*
 *      ustva-api.php
 *      JSON- und CSV-Ausgabe fuer die Vorbereitungsseite zur UStVA.
 *      Basis ist die Ist-Versteuerung: positive und negative Zahlungsbetrage
 *      aus vs_bezahlt werden nach Zahlungdatum und Praxis-Steuersatz A/B
 *      ausgewertet. Die Datei ersetzt keine amtliche UStVA.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php";
include_once "../vs_office_inc/config.inc.php";

function ustva_gueltiges_datum(string $datum): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum)) return false;
    $d = DateTime::createFromFormat('!Y-m-d', $datum);
    return $d && $d->format('Y-m-d') === $datum;
}

function ustva_satz(float $value): float
{
    return round($value, 2);
}

try {
    $db = new vs_db();
    $db->connect();
    $perm = api_require_login($db);

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? '';

    if ($module !== 'ustva') {
        api_fail(400, 'Unbekannte Ressource');
    }
    if (!$perm['can_view_umsatz']) {
        api_fail(403, 'Keine Berechtigung für Umsatzsteuervoranmeldung');
    }
    if ($method !== 'GET') {
        api_fail(405, 'Nur GET-Anfragen sind erlaubt');
    }

    $von = (string)($_GET['von'] ?? '');
    $bis = (string)($_GET['bis'] ?? '');
    if (!ustva_gueltiges_datum($von) || !ustva_gueltiges_datum($bis)) {
        api_fail(422, 'von und bis müssen gültige Datumswerte im Format YYYY-MM-DD sein');
    }
    if ($von > $bis) {
        api_fail(422, 'Das Enddatum liegt vor dem Startdatum');
    }

    $satzA = ustva_satz((float)ctp(defined('A') ? constant('A') : '19'));
    $satzB = ustva_satz((float)ctp(defined('B') ? constant('B') : '7'));

    $db->query_params(
        "SELECT COALESCE(SUM(brutto_a), 0), COALESCE(SUM(brutto_b), 0) " .
        "FROM vs_bezahlt WHERE datum >= $1 AND datum <= $2",
        [$von, $bis]
    );
    $row = $db->fetch_row();
    $db->free_result();

    $bruttoA = round((float)($row[0] ?? 0), 2);
    $bruttoB = round((float)($row[1] ?? 0), 2);

    $zeilen = [];
    foreach ([['satz' => $satzA, 'label' => "Steuersatz {$satzA}% (A)", 'brutto' => $bruttoA],
              ['satz' => $satzB, 'label' => "Steuersatz {$satzB}% (B)", 'brutto' => $bruttoB]] as $base) {
        $brutto = round($base['brutto'], 2);
        $netto = round($brutto / (1 + $base['satz'] / 100), 2);
        $steuer = round($brutto - $netto, 2);
        $zeilen[] = [
            'satz' => $base['satz'],
            'label' => $base['label'],
            'brutto' => $brutto,
            'netto' => $netto,
            'steuer' => $steuer,
        ];
    }

    $summe = [
        'brutto' => round(array_sum(array_column($zeilen, 'brutto')), 2),
        'netto' => round(array_sum(array_column($zeilen, 'netto')), 2),
        'steuer' => round(array_sum(array_column($zeilen, 'steuer')), 2),
    ];

    if ($action === 'uebersicht') {
        echo json_encode([
            'von' => $von,
            'bis' => $bis,
            'grundlage' => 'ist',
            'zeilen' => $zeilen,
            'summe' => $summe,
        ], JSON_UNESCAPED_UNICODE);
    } elseif ($action === 'export') {
        $db->close();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="UStVA-' . $von . '-bis-' . $bis . '.csv"');
        $fp = fopen('php://output', 'w');
        fputs($fp, "\xEF\xBB\xBF");
        fputcsv($fp, ['Zeitraum von', 'Zeitraum bis', 'Grundlage', 'Steuersatz', 'Bezeichnung', 'Brutto', 'Netto', 'Umsatzsteuer'], ';');
        foreach ($zeilen as $zeile) {
            fputcsv($fp, [
                $von,
                $bis,
                'Ist-Versteuerung',
                str_replace('.', ',', (string)$zeile['satz']),
                $zeile['label'],
                str_replace('.', ',', number_format($zeile['brutto'], 2, '.', '')),
                str_replace('.', ',', number_format($zeile['netto'], 2, '.', '')),
                str_replace('.', ',', number_format($zeile['steuer'], 2, '.', '')),
            ], ';');
        }
        fclose($fp);
        exit();
    } else {
        api_fail(400, 'Ungültige Aktion');
    }

    $db->close();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
