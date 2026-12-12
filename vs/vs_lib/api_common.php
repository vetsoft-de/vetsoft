<?php
/*
 *      api_common.php
 *      Gemeinsame Helfer fuer die JSON-REST-APIs der "26"-Seiten
 *      (vs/stamm/zentral-api.php und vs/kartei/kartei-api.php).
 *      Vorher in beiden Dateien wortgleich dupliziert - hier zusammengefasst,
 *      damit z.B. eine Aenderung an der Login-Pruefung nur an einer Stelle
 *      gemacht werden muss.
 */

require_once __DIR__ . '/session_init.php';

function api_fail($code, $message)
{
    http_response_code($code);
    echo json_encode(['error' => $message]);
    exit();
}

// Eigene, JSON-taugliche Login-Pruefung nach demselben Schema wie
// office_login() (vs_user.pw per password_verify gegen Session-Passwort),
// aber ohne dessen Redirect-auf-Login-Seite-Verhalten (fuer eine JSON-API
// ungeeignet).
// CSRF-Schutz fuer die JSON-APIs: zustandsaendernde Anfragen (alles ausser
// GET/HEAD/OPTIONS) muessen von der eigenen Seite kommen. Browser senden bei
// fetch()/Formularen "Origin" und "Sec-Fetch-Site"; fehlen beide (curl, Tests,
// Server-zu-Server), wird nicht geblockt - dort gibt es keine fremde Seite, die
// das Cookie des Opfers missbrauchen koennte. Zusaetzlich traegt das
// Session-Cookie SameSite=Lax (siehe session_init.php).
function api_authority($url)
{
    $p = parse_url((string)$url);
    if (!$p || empty($p['host'])) {
        return null;
    }
    $scheme = strtolower($p['scheme'] ?? 'http');
    $port = $p['port'] ?? ($scheme === 'https' ? 443 : 80);
    return strtolower($p['host']) . ':' . $port;
}

function api_check_origin()
{
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
        return;
    }
    if (strtolower((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')) === 'cross-site') {
        api_fail(403, 'Anfrage von fremder Seite abgelehnt');
    }
    $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin === '') {
        return;
    }
    $scheme = vs_request_is_https() ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? '');
    $erwartet = api_authority($scheme . '://' . $host);
    if ($erwartet === null || api_authority($origin) !== $erwartet) {
        api_fail(403, 'Anfrage von fremder Seite abgelehnt');
    }
}

function api_require_login($db)
{
    api_check_origin();
    vs_session_start();
    $user = $_SESSION['user'] ?? null;
    $pwh = $_SESSION['pwh'] ?? null;
    if (!$user) {
        api_fail(401, 'Nicht angemeldet');
    }
    $db->query_params("SELECT pw, can_insert, can_edit, can_delete, user_id, name, can_view_umsatz, is_sysadmin, kurz, can_view_abrechnung FROM vs_user WHERE db_user = $1", [$user]);
    $row = $db->fetch_row();
    $num = $db->num_rows();
    $db->free_result();
    // Die Session haelt nur den Passwort-Hash (nicht das Klartext-Passwort). Aendert sich
    // das Passwort in der DB, oder wird der Benutzer entfernt, endet die Sitzung sofort.
    if ($num < 1 || !is_string($pwh) || $pwh === '' || !hash_equals((string)$row[0], $pwh)) {
        api_fail(401, 'Sitzung abgelaufen, bitte neu anmelden');
    }
    return [
        'can_insert' => $row[1] === '1',
        'can_edit' => $row[2] === '1',
        'can_delete' => $row[3] === '1',
        'user_id' => (int)$row[4],
        'user_name' => $row[5],
        // Gate fuer die Kassenabrechnung (kasse-api.php) - Tagesabschluss
        // abschliessen/stornieren erfordert dieses Recht, reines Ansehen des
        // Soll-Kassenstands nicht (wie im Original tools/Klassik-kasse.php).
        'can_view_umsatz' => $row[6] === '1',
        // Gate fuer sicherheitskritische Admin-Werkzeuge (z.B.
        // migrationstool-api.php) - gleiche Spalte wie in der Klassik
        // (admin/admin.php, stamm/user.php: "$is_sysadmin == '1'").
        'is_sysadmin' => $row[7] === '1',
        // 2-stelliges Benutzerkuerzel (vs_user.kurz, character(2)) - im
        // Original die Kennzeichnung "wer hat's angelegt/erledigt/bestellt"
        // in mehreren Tabellen (vs_todo.eingetragen_von/erledigt_durch,
        // vs_bestellung.bestellt_durch), dort char(2) NOT NULL/DEFAULT -
        // absichtlich getrimmt, da Postgres bei char(n) mit zu langem Wert
        // einen Fehler wirft (nicht nur abschneidet).
        'kurz' => trim((string)($row[8] ?? '')),
        // Gate fuer die Kosten-Ampel je Behandlung (behandlung_bwa.php-Link) -
        // gleiche Spalte wie in der Klassik (position_functions.php:
        // "if ($can_view_abrechnung == 1)").
        'can_view_abrechnung' => ($row[9] ?? null) === '1',
    ];
}

// $def ist die Feldkonfiguration aus *-config.php (mindestens ['type'=>...]).
function field_to_json($value, $def)
{
    $type = $def['type'];
    if ($type === 'bool') return $value === '1';
    if ($type === 'float' || $type === 'int') return $value === null ? 0 : (float)$value;
    // select_ref mit store='id' (Fremdschluessel, z.B. vs_rasse.tierart_id) -
    // wie 'int', als Zahl an den Client. store='text' (z.B.
    // vs_laborwert.einheit, kein echter DB-FK) faellt unten als String durch.
    if ($type === 'select_ref' && ($def['store'] ?? 'text') === 'id') {
        return $value === null ? null : (int)$value;
    }
    if ($type === 'date') {
        // Verbindung laeuft mit "set datestyle to german" (vs_db_objects.php),
        // Postgres liefert Datumswerte also als "DD.MM.YYYY" - fuer <input
        // type="date"> im Frontend nach ISO (YYYY-MM-DD) umwandeln, ueber
        // dieselbe Konvertierungsfunktion, die der Rest der App benutzt.
        if ($value === null || $value === '') return '';
        return changedateformat($value, 'dd.mm.yyyy', 'yyyy-mm-dd');
    }
    if ($type === 'time') {
        // 'time without time zone'-Spalte - anders als 'date' von
        // datestyle=german NICHT betroffen, Postgres liefert immer
        // "HH:MM:SS". Fuer <input type="time"> auf "HH:MM" kuerzen.
        if ($value === null || $value === '') return '';
        return substr((string)$value, 0, 5);
    }
    return $value === null ? '' : $value;
}

function field_from_request($value, $def)
{
    $type = $def['type'];
    if ($type === 'bool') return $value ? '1' : '0';
    if ($type === 'float' || $type === 'int') {
        if ($value === null || $value === '') return 0;
        return $type === 'float' ? (float)$value : (int)$value;
    }
    if ($type === 'select_ref' && ($def['store'] ?? 'text') === 'id') {
        return ($value === null || $value === '') ? null : (int)$value;
    }
    if ($type === 'date') return ($value === null || $value === '') ? null : (string)$value;
    if ($value === null) {
        return $def['default'] ?? '';
    }
    return (string)$value;
}

function require_fields($fields, $data)
{
    foreach ($fields as $name => $def) {
        if (!empty($def['required']) && trim((string)($data[$name] ?? '')) === '') {
            api_fail(422, ($def['label'] ?? $name) . ' ist erforderlich');
        }
    }
}

// Erlaubt einem Feld einen abweichenden Spaltennamen zuzuordnen (z.B.
// Patientenkarte "chip" -> Spalte "id", die sonst mit der API-eigenen
// id-Konvention kollidieren wuerde).
function field_column($name, $def)
{
    return $def['column'] ?? $name;
}

// Wandelt eine per array_combine($cols, $row) benannte DB-Zeile in ein
// JSON-taugliches Item um (inkl. numerischer "id").
function row_to_item($row, $idValue, $fields)
{
    $item = ['id' => (int)$idValue];
    foreach ($fields as $name => $def) {
        $item[$name] = field_to_json($row[field_column($name, $def)] ?? null, $def);
    }
    return $item;
}

// Verifiziert $_FILES[$field], prueft Endung gegen die uebergebene Positiv-
// liste und legt die Datei unter einem zufaelligen, serverseitig vergebenen
// Namen in datadir ab. Gibt den neuen Dateinamen zurueck, oder null wenn
// kein/kein gueltiges Upload-Feld gesendet wurde. Wirft per api_fail() ab bei
// ungueltiger Endung oder Schreibfehler. Gemeinsam fuer behdoc/roentgen/Patient-
// Foto genutzt (jeweils: Bezeichnung/Stammdatensatz + optionale Anhangsdatei).
function handle_file_upload($field, $allowedExtensions, $prefix)
{
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
        api_fail(422, 'Fehler beim Hochladen der Datei');
    }
    $origName = $_FILES[$field]['name'];
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExtensions, true)) {
        api_fail(422, 'Dateityp nicht erlaubt (.' . $ext . ')');
    }
    $stored = $prefix . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!is_uploaded_file($_FILES[$field]['tmp_name']) ||
        !move_uploaded_file($_FILES[$field]['tmp_name'], datadir . $stored)) {
        api_fail(500, 'Datei konnte nicht gespeichert werden');
    }
    return $stored;
}

function delete_stored_file($filename)
{
    if ($filename) {
        $path = datadir . $filename;
        if (file_exists($path)) @unlink($path);
    }
}

// Optimistic-Concurrency-Fingerabdruck ueber eine rohe (numerisch indizierte)
// DB-Zeile - wird dem Client als "_version" mitgegeben und beim Update wieder
// eingefordert (Entsprechung zu kartei.php's $newdata==$vso_olddata-Vergleich).
function row_version($row)
{
    return md5(implode("\x1f", array_map(fn($v) => $v === null ? "\x00" : $v, $row)));
}
