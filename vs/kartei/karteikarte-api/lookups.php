<?php
// Modul "lookups" der Karteikarte-API (action=lookups/...), eingebunden von
// ../karteikarte-api.php. Login, Routing und Fehlerbehandlung liegen dort;
// $db, $perm, $user_id, $method, $action und $id kommen von dort.
if (!defined('KARTEI26_API')) { http_response_code(404); exit; }

// ========== LOOKUPS ==========

$db->query("SELECT kurz FROM vs_user WHERE is_tierarzt = '1' AND aktiv = '1' ORDER BY kurz");
$tierarzt = [];
while ($row = $db->fetch_row()) $tierarzt[] = $row[0];
$db->free_result();

$db->query("SELECT laborwert_id, bezeichnung, einheit FROM vs_laborwert ORDER BY bezeichnung");
$laborwert = [];
while ($row = $db->fetch_row()) {
    $laborwert[] = ['value' => (int)$row[0], 'label' => $row[1] . ($row[2] !== '' && $row[2] !== null ? " ($row[2])" : '')];
}
$db->free_result();

$db->query("SELECT bezeichnung FROM vs_labor ORDER BY labor_id");
$labor = [];
while ($row = $db->fetch_row()) $labor[] = $row[0];
$db->free_result();

$db->query("SELECT bezeichnung FROM vs_status ORDER BY bezeichnung");
$status = [];
while ($row = $db->fetch_row()) $status[] = $row[0];
$db->free_result();

// Wie behandlung_functions.php's "vorlage"-Dropdown: nur Textbausteine
// vom Typ 'Behandlung' oder 'Allgemein' (Labor/Roentgen-spezifische
// bleiben aussen vor).
$db->query("SELECT textbaustein_id, bezeichnung FROM vs_textbaustein WHERE typ = 'Behandlung' OR typ = 'Allgemein' ORDER BY bezeichnung");
$textbaustein = [];
while ($row = $db->fetch_row()) $textbaustein[] = ['value' => (int)$row[0], 'label' => $row[1]];
$db->free_result();

// Wie doc_functions.php's "vorlage"-Dropdown: alle Mustertexte, ohne
// Typ-Filter.
$db->query("SELECT mustertext_id, bezeichnung FROM vs_mustertext ORDER BY bezeichnung");
$mustertext = [];
while ($row = $db->fetch_row()) $mustertext[] = ['value' => (int)$row[0], 'label' => $row[1]];
$db->free_result();

echo json_encode([
    'tierarzt' => $tierarzt,
    'format' => roentgen_format_options(),
    'raster' => roentgen_raster_options(),
    'qualitaet' => roentgen_qualitaet_options(),
    'typ' => behposition_typ_options(),
    'typ_neu' => behposition_typ_options_neu(),
    'mwst' => behposition_mwst_options(),
    'laborwert' => $laborwert,
    'labor' => $labor,
    'status' => $status,
    'textbaustein' => $textbaustein,
    'mustertext' => $mustertext,
    // Praxisweiter GOT-Standard-Faktor (vs_config.faktor, wie in der
    // Klassik make_pos_kurz()/make_pos_all() - dort mit dem
    // Besitzer-eigenen Faktor multipliziert vorbelegt, siehe
    // besitzer.faktor in besitzer/get bzw. patient/get::besitzer).
    // ctp(): Komma- statt Punkt-Dezimaltrennzeichen in vs_config.
    'faktor_global' => (float)ctp(faktor),
], JSON_UNESCAPED_UNICODE);
