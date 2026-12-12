<?php
// Gemeinsame Hilfsfunktionen der Rechnung-API, eingebunden von ../rechnung-api.php.
if (!defined('RECHNUNG26_API')) { http_response_code(404); exit; }

// Wie make_rechnungnummer() in Klassik-rechnung.php - hier bewusst NICHT per
// include_once aus Klassik-rechnung.php uebernommen, da diese Datei (anders als z.B.
// position_functions.php) keine reine Funktionsbibliothek ist, sondern beim
// Einbinden auch ihre eigene Top-Level-Action-Weiche ausfuehren wuerde.
// Stattdessen die (trivialen, 1:1 identischen) drei Zeilen hier dupliziert.
function make_rechnungnummer_26($pre, $offset, $int_rn, $post)
{
    return $pre . ($offset + $int_rn) . $post;
}

// Zahlungs-/TSE-Fachlogik (Zahlung, Storno, Ausbuchung, Zahlart-Umschaltung)
// liegt seit TSE Phase 4 in Vetsoft\Kasse\ZahlungService (vs_lib/Kasse/).
function rechnung_zahlung_service($db): \Vetsoft\Kasse\ZahlungService
{
    static $service = null;
    return $service ??= new \Vetsoft\Kasse\ZahlungService($db, tse_buchung($db), 'behandlung_summe');
}

// Wie im Original ($az = Anzahl vs_rech_bez-Eintraege einer Rechnung, siehe
// rechnung_position()): sobald bereits Zahlungen erfasst sind, duerfen keine
// Positionen mehr zugeordnet/entzogen werden (das wuerde die bereits
// gebuchten Betraege verfaelschen). Phase 2 fuegt den eigentlichen
// Zahlungs-Endpunkt hinzu - diese Sperre gilt aber schon jetzt, weil das
// Verhalten unabhaengig von Phase 2 aus der Tabelle ablesbar ist.
function rechnung_position_sperr_status($db, $rechnungId)
{
    $db->query_params("SELECT 1 FROM vs_rech_bez WHERE rechnung_id = $1 LIMIT 1", [$rechnungId]);
    $hatZahlung = (bool)$db->fetch_row();
    $db->free_result();
    return [
        'gesperrt' => $hatZahlung,
        'hinweis' => $hatZahlung
            ? 'Für diese Rechnung wurden bereits Zahlungen erfasst. Positionen können nicht mehr zugefügt oder entfernt werden.'
            : null,
    ];
}

function rechnung_row_to_item($row, $cols)
{
    $named = array_combine($cols, $row);
    $fields = rechnung_fields();
    $item = row_to_item($named, $named['rechnung_id'], $fields);
    $item['besitzer_id'] = (int)$named['besitzer_id'];
    $item['rechnungnummer'] = $named['rechnungnummer'] ?? '';
    $item['storno_aktiv'] = ($named['storno_aktiv'] ?? '0') === '1';
    $item['storno_datum'] = field_to_json($named['storno_datum'] ?? null, ['type' => 'date']);
    $item['_version'] = row_version($row);
    return $item;
}
