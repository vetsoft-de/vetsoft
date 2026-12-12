<?php
// 2026-10: nur per Kommandozeile - war vorher auch ueber den Webserver
// ohne Anmeldung aufrufbar.
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Nur per Kommandozeile aufrufbar.\n");
}
/**
 * Registriert unser aktuelles TSE tss_id/client_id-Paar (siehe
 * setup_new_tss.php) als "cash_register" bei der DSFinV-K-Produktlinie
 * (https://dsfinvk.fiskaly.com/api/v1) - eine andere Fiskaly-API-Familie
 * als die Kassensichv-TSE-Middleware, gleiche FISKALY_API_KEY/SECRET.
 *
 * Voraussetzung fuer POST /cash_point_closings: ohne registrierten
 * cash_register lehnt Fiskaly Einreichungen fuer dieses client_id ab.
 * Einmalig auszufuehren, idempotent (prueft vorher per GET /cash_registers,
 * ob unser client_id schon registriert ist).
 *
 * Aufruf:
 *   docker compose exec php-fpm-praxis php /var/www/html/vs/fisk_cli_v2/setup_dsfinvk_cash_register.php
 */

$url = 'https://dsfinvk.fiskaly.com/api/v1';
$api_key = getenv('FISKALY_API_KEY');
$api_secret = getenv('FISKALY_API_SECRET');

if (empty($api_key) || empty($api_secret)) {
    fwrite(STDERR, "FISKALY_API_KEY/FISKALY_API_SECRET nicht gesetzt (Env-Variablen fehlen).\n");
    exit(1);
}

function call($base_url, $method, $path, $token, $body = null) {
    $curl = curl_init();
    $opts = array(
        CURLOPT_URL => $base_url . $path,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => array_filter(array(
            'Content-Type: application/json',
            $token !== null ? 'Authorization: Bearer ' . $token : null,
        )),
    );
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($body);
    }
    curl_setopt_array($curl, $opts);
    $response = curl_exec($curl);
    if ($response === false) {
        fwrite(STDERR, "curl-Fehler bei $method $path: " . curl_error($curl) . "\n");
        exit(1);
    }
    $code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    return array($code, json_decode($response, true), $response);
}

function expect($code, $expected, $step, $raw) {
    if (!in_array($code, (array) $expected, true)) {
        fwrite(STDERR, "Schritt '$step' fehlgeschlagen (HTTP $code): $raw\n");
        exit(1);
    }
}

include_once __DIR__ . '/../vs_office_inc/config.inc.php';
include_once __DIR__ . '/../vs_lib/vs_db_objects.php';
$db = new vs_db();
$db->connect();
$db->query_params("SELECT var_name, var_value FROM vs_config WHERE var_name IN ('tse_id','client_id')", array());
$config = array();
while ($row = $db->fetch_row()) {
    $config[$row[0]] = $row[1];
}
$db->free_result();

$tss_id = $config['tse_id'] ?? null;
$client_id = $config['client_id'] ?? null;
if (empty($tss_id) || empty($client_id)) {
    fwrite(STDERR, "tse_id/client_id nicht in vs_config gefunden - erst setup_new_tss.php ausfuehren.\n");
    exit(1);
}

echo "1) Auth ...\n";
list($code, $data) = call($url, 'POST', '/auth', null, array(
    'api_key' => $api_key,
    'api_secret' => $api_secret,
));
expect($code, 200, 'auth', json_encode($data));
$token = $data['access_token'];

echo "2) Pruefe, ob unser client_id schon registriert ist ...\n";
list($code, $data, $raw) = call($url, 'GET', "/cash_registers/$client_id", $token);
if ($code === 200) {
    echo "Bereits registriert (tss_id={$data['tss_id']}). Nichts zu tun.\n";
    exit(0);
}
if ($code !== 404) {
    expect($code, 200, 'get cash_register', $raw);
}

// cash_register_type ist ein Objekt {type, ...}, nicht der blosse String
// "MASTER" (empirisch ermittelt - die Fiskaly-Doku-Seiten sind clientseitig
// gerendert und liefern die Schema-Details nicht per einfachem Fetch; ein
// erster Versuch mit dem String "MASTER" schlug mit
// E_FAILED_SCHEMA_VALIDATION fehl). client_id kommt als URL-Pfadsegment,
// nicht als Body-Feld (PUT-Semantik wie bei /tss/{id}/client/{id}).
echo "3) Registriere cash_register fuer client_id=$client_id / tss_id=$tss_id ...\n";
list($code, $data, $raw) = call($url, 'PUT', "/cash_registers/$client_id", $token, array(
    'cash_register_type' => array('type' => 'MASTER', 'tss_id' => $tss_id),
    'brand' => 'vetsoft',
    'model' => 'vetsoft Praxisverwaltung',
    'software' => array('brand' => 'vetsoft', 'version' => '1.0'),
    'base_currency_code' => 'EUR',
    'processing_flags' => array('UmsatzsteuerNichtErmittelbar' => false),
));
expect($code, array(200, 201), 'create cash_register', $raw);

echo "Fertig. cash_register fuer client_id=$client_id angelegt (tss_id={$data['tss_id']}).\n";
