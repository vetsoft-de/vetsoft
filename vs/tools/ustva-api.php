<?php
/*
 *      ustva-api.php
 *      JSON- und CSV-Ausgabe fuer die vorbereitende Umsatzsteueruebersicht.
 *      Die Versteuerungsart wird aus der Praxiseinstellung gelesen und nicht
 *      je Abfrage gewaehlt. Eine amtliche UStVA wird nicht uebermittelt.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php";
include_once "../vs_lib/Steuer/Umsatzsteuer.php";
include_once "../vs_office_inc/config.inc.php";

use Vetsoft\Steuer\Umsatzsteuer;

function ustva_gueltiges_datum(string $datum): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum)) return false;
    $d = DateTime::createFromFormat('!Y-m-d', $datum);
    return $d && $d->format('Y-m-d') === $datum;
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

    $konfigurationswert = defined('versteuerung') ? (string)constant('versteuerung') : '';
    $modus = Umsatzsteuer::versteuerungAusConfig($konfigurationswert);
    if ($modus === null) {
        api_fail(409, 'Die Versteuerungsart ist in den Einstellungen nicht eindeutig festgelegt');
    }

    $von = (string)($_GET['von'] ?? '');
    $bis = (string)($_GET['bis'] ?? '');
    if (!ustva_gueltiges_datum($von) || !ustva_gueltiges_datum($bis)) {
        api_fail(422, 'von und bis müssen gültige Datumswerte im Format YYYY-MM-DD sein');
    }
    if ($von > $bis) {
        api_fail(422, 'Das Enddatum liegt vor dem Startdatum');
    }

    $satzA = round((float)ctp(defined('A') ? constant('A') : '19'), 2);
    $satzB = round((float)ctp(defined('B') ? constant('B') : '7'), 2);
    $werte = Umsatzsteuer::werteAusDb($db, $modus, $von, $bis);
    $ergebnis = Umsatzsteuer::aufbereiten($modus, $werte['brutto_a'], $werte['brutto_b'], $satzA, $satzB);

    if ($action === 'uebersicht') {
        echo json_encode([
            'von' => $von,
            'bis' => $bis,
            'modus' => $ergebnis['modus'],
            'modus_label' => $ergebnis['modus_label'],
            'grundlage' => $ergebnis['grundlage'],
            'grundlage_label' => $ergebnis['grundlage_label'],
            'hinweis' => $ergebnis['hinweis'],
            'zeilen' => $ergebnis['zeilen'],
            'summe' => $ergebnis['summe'],
        ], JSON_UNESCAPED_UNICODE);
    } elseif ($action === 'export') {
        $db->close();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="UStVA-' . $von . '-bis-' . $bis . '.csv"');
        $fp = fopen('php://output', 'w');
        fputs($fp, "\xEF\xBB\xBF");
        fputcsv($fp, [
            'Zeitraum von', 'Zeitraum bis', 'Versteuerungsart', 'Grundlage',
            'Steuersatz', 'Bezeichnung', 'Brutto', 'Netto', 'Umsatzsteuer',
        ], ';', '"', '');
        foreach ($ergebnis['zeilen'] as $zeile) {
            fputcsv($fp, [
                $von,
                $bis,
                $ergebnis['modus_label'],
                $ergebnis['grundlage_label'],
                str_replace('.', ',', (string)$zeile['satz']),
                $zeile['label'],
                str_replace('.', ',', number_format($zeile['brutto'], 2, '.', '')),
                str_replace('.', ',', number_format($zeile['netto'], 2, '.', '')),
                str_replace('.', ',', number_format($zeile['steuer'], 2, '.', '')),
            ], ';', '"', '');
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
