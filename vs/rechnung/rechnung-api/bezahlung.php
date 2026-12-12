<?php
// Modul "bezahlung" der Rechnung-API (action=bezahlung/...), eingebunden von
// ../rechnung-api.php. Login, Routing und Fehlerbehandlung liegen dort;
// $db, $perm, $method, $action, $id und $rechnungCols kommen von dort.
if (!defined('RECHNUNG26_API')) { http_response_code(404); exit; }

if ($method === 'GET' && $action === 'list') {
    $rechnungId = $_GET['rechnung_id'] ?? null;
    if (!$rechnungId) api_fail(400, 'rechnung_id ist erforderlich');

    // 'typ' bewusst aus vs_bezahlt gelesen, NICHT aus vs_rech_bez.typ:
    // das Original hat seine eigene Zahlungsliste aus demselben Grund
    // von vs_rech_bez auf vs_bezahlt umgestellt (Klassik-rechnung.php:981,
    // Kommentar "Abfrage geht jetzt auf vs_bezahlt, vorher
    // vs_rech_bez") - a_switch_bez (siehe unten switch_typ) aendert
    // ausschliesslich vs_bezahlt.typ, vs_rech_bez.typ bleibt bewusst
    // unveraendert stehen (Altlast) und waere hier sonst dauerhaft
    // falsch.
    $db->query_params(
        "SELECT rb.rech_bez_id, rb.datum, rb.bez_bemerkung, " .
        "COALESCE((SELECT typ FROM vs_bezahlt WHERE rech_bez_id = rb.rech_bez_id LIMIT 1), rb.typ), rb.quittung, " .
        "(SELECT bool_and(gebucht = '1') FROM vs_bezahlt WHERE rech_bez_id = rb.rech_bez_id), rb.betrag, " .
        "(SELECT string_agg(DISTINCT transaction_id::text, ', ') FROM vs_bezahlt WHERE rech_bez_id = rb.rech_bez_id AND transaction_id IS NOT NULL), " .
        "(SELECT string_agg(DISTINCT tse_error, '; ') FROM vs_bezahlt WHERE rech_bez_id = rb.rech_bez_id AND tse_error IS NOT NULL) " .
        "FROM vs_rech_bez rb WHERE rb.rechnung_id = $1 ORDER BY rb.datum, rb.rech_bez_id",
        [$rechnungId]
    );
    $result = [];
    while ($row = $db->fetch_row()) {
        $result[] = [
            'id' => (int)$row[0],
            'datum' => field_to_json($row[1], ['type' => 'date']),
            'bez_bemerkung' => $row[2] ?? '',
            'typ' => $row[3] ?? '',
            'quittung' => ($row[4] ?? '0') === '1',
            'gebucht' => ($row[5] ?? 'f') === 't',
            'betrag' => (float)$row[6],
            'transaction_id' => $row[7],
            'tse_error' => $row[8],
        ];
    }
    $db->free_result();
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
} elseif ($method === 'POST' && $action === 'create') {
    if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
    $rechnungId = $_GET['rechnung_id'] ?? null;
    if (!$rechnungId) api_fail(400, 'rechnung_id ist erforderlich');
    $data = json_decode(file_get_contents('php://input'), true) ?? [];

    // Verteilung ueber die Behandlungen + TSE je Behandlung, siehe
    // ZahlungService::zahlen().
    echo json_encode(rechnung_zahlung_service($db)->zahlen($rechnungId, $data, $perm['user_id']), JSON_UNESCAPED_UNICODE);
} elseif ($method === 'POST' && $action === 'switch_typ' && $id) {
    // Port von a_switch_bez (Klassik-rechnung.php:3205-3234): nachtraegliche
    // Korrektur der Zahlweise, wenn sich der Abrechner vertan hat
    // ("B" per Klick auf die Zahlweise). Aendert NUR vs_bezahlt.typ
    // (wie das Original - vs_rech_bez.typ bleibt bewusst
    // unangetastet, siehe Kommentar bei bezahlung/list oben), fuer
    // ALLE vs_bezahlt-Zeilen mit diesem rech_bez_id (eine Zahlung
    // kann ueber mehrere Behandlungen verteilt sein, siehe
    // bezahlung/create). Zyklus wie im Original nur Bar<->Karte -
    // fuer Ueberweisung gibt es dort bewusst keinen automatischen
    // Wechsel ("Für Umbuchung auf Überweisung - STORNO nutzen").
    if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');

    // Bar <-> Karte, ab dem TSE-Stichtag mit Korrekturbeleg, siehe
    // ZahlungService::zahlartUmschalten().
    echo json_encode(rechnung_zahlung_service($db)->zahlartUmschalten($id), JSON_UNESCAPED_UNICODE);
} else {
    api_fail(400, 'Ungültige Anfrage');
}
