<?php
// Modul "lookups" der Rechnung-API (action=lookups/...), eingebunden von
// ../rechnung-api.php. Login, Routing und Fehlerbehandlung liegen dort;
// $db, $perm, $method, $action, $id und $rechnungCols kommen von dort.
if (!defined('RECHNUNG26_API')) { http_response_code(404); exit; }

$db->query("SELECT kurz, bezeichnung FROM vs_zahlweise ORDER BY reihenfolge");
$zahlweise = [];
while ($row = $db->fetch_row()) {
    $zahlweise[] = ['value' => $row[0], 'label' => $row[1]];
}
$db->free_result();

echo json_encode([
    'ausgabeart' => ausgabeart_options(),
    'zahlweise' => $zahlweise,
], JSON_UNESCAPED_UNICODE);
