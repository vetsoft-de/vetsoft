<?php
// 2026-10: nur per Kommandozeile - war vorher auch ueber den Webserver
// ohne Anmeldung aufrufbar.
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Nur per Kommandozeile aufrufbar.\n");
}
/**
 * Legt in der Fiskaly-Sandbox (Kassensichv API v2) eine neue TSS ("TSE") samt
 * Client an und traegt tse_id/client_id in vs_config ein.
 *
 * Hintergrund: die TSE/der Client, auf die vs_config.tse_id/client_id zeigten,
 * wurden irgendwann auf Fiskaly-Seite geloescht (die Zugangsdaten in .env sind
 * echte Fiskaly-Sandbox-Keys, kein Fake) - das Verfahren unten war schon
 * mehrfach noetig und ist deshalb hier persistent hinterlegt statt es aus
 * alten Session-Transkripten rekonstruieren zu muessen.
 *
 * Aufruf (im Container, wo FISKALY_API_KEY/SECRET als Env-Variablen gesetzt
 * sind und vs_db_objects_inc.php die DB-Zugangsdaten kennt):
 *
 *   docker compose exec php-fpm-praxis php /var/www/html/vs/fisk_cli_v2/setup_new_tss.php [--apply-db]
 *
 * Ohne --apply-db wird nur angelegt und ausgegeben, was in vs_config
 * einzutragen waere (SQL-Statement wird mit ausgegeben). Mit --apply-db wird
 * das UPDATE gegen die aktuell aktive DB (vs_constring_demo per Default,
 * siehe vs_db_objects_inc.php) direkt ausgefuehrt.
 *
 * WICHTIG: admin_puk (nur einmalig von Fiskaly ausgegeben) und die
 * selbstvergebene admin_pin werden NICHT auf stdout ausgegeben, sondern nur
 * lokal in tse_secrets.json (chmod 600, per .gitignore ausgeschlossen)
 * abgelegt - fuer den Fall, dass spaeter eine Admin-Aktion (z.B. TSS
 * deaktivieren) noetig wird.
 */

$url = 'https://kassensichv-middleware.fiskaly.com/api/v2';
$api_key = getenv('FISKALY_API_KEY');
$api_secret = getenv('FISKALY_API_SECRET');

if (empty($api_key) || empty($api_secret)) {
    fwrite(STDERR, "FISKALY_API_KEY/FISKALY_API_SECRET nicht gesetzt (Env-Variablen fehlen).\n");
    exit(1);
}

$apply_db = in_array('--apply-db', $argv, true);

function gen_uuid() {
    return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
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

echo "1) Auth ...\n";
list($code, $data) = call($url, 'POST', '/auth', null, array(
    'api_key' => $api_key,
    'api_secret' => $api_secret,
));
expect($code, 200, 'auth', json_encode($data));
$token = $data['access_token'];

$tss_id = gen_uuid();
echo "2) Erzeuge TSS $tss_id ...\n";
list($code, $data, $raw) = call($url, 'PUT', "/tss/$tss_id", $token, new stdClass());
expect($code, array(200, 201), 'create tss', $raw);
$admin_puk = $data['admin_puk'];

echo "3) Personalisiere TSS (state=UNINITIALIZED) ...\n";
list($code, $data, $raw) = call($url, 'PATCH', "/tss/$tss_id", $token, array('state' => 'UNINITIALIZED'));
expect($code, 200, 'state uninitialized', $raw);

$admin_pin = (string) random_int(100000, 999999);
echo "4) Setze Admin-PIN ...\n";
list($code, $data, $raw) = call($url, 'PATCH', "/tss/$tss_id/admin", $token, array(
    'admin_puk' => $admin_puk,
    'new_admin_pin' => $admin_pin,
));
expect($code, 200, 'set admin pin', $raw);

echo "5) Admin-Auth ...\n";
list($code, $data, $raw) = call($url, 'POST', "/tss/$tss_id/admin/auth", $token, array('admin_pin' => $admin_pin));
expect($code, 200, 'admin auth', $raw);

echo "6) Initialisiere TSS (state=INITIALIZED) ...\n";
list($code, $data, $raw) = call($url, 'PATCH', "/tss/$tss_id", $token, array('state' => 'INITIALIZED'));
expect($code, 200, 'state initialized', $raw);

$client_id = gen_uuid();
echo "7) Registriere Client $client_id ...\n";
list($code, $data, $raw) = call($url, 'PUT', "/tss/$tss_id/client/$client_id", $token, array(
    'serial_number' => 'ERS ' . $client_id,
    'metadata' => array('custom_field' => 'vetsoft'),
));
expect($code, array(200, 201), 'create client', $raw);

// Secrets nur lokal ablegen, nie auf stdout.
$secrets_file = __DIR__ . '/tse_secrets.json';
file_put_contents($secrets_file, json_encode(array(
    'created_at' => date('c'),
    'tss_id' => $tss_id,
    'client_id' => $client_id,
    'admin_puk' => $admin_puk,
    'admin_pin' => $admin_pin,
), JSON_PRETTY_PRINT));
chmod($secrets_file, 0600);

echo "\nFertig.\n";
echo "tse_id    = $tss_id\n";
echo "client_id = $client_id\n";
echo "admin_puk/admin_pin liegen (nicht auf stdout) in: $secrets_file\n\n";

$sql_tse = "UPDATE vs_config SET var_value = '$tss_id' WHERE var_name = 'tse_id';";
$sql_client = "UPDATE vs_config SET var_value = '$client_id' WHERE var_name = 'client_id';";

if (!$apply_db) {
    echo "vs_config wurde NICHT geaendert (--apply-db fehlt). Zum Uebernehmen:\n\n";
    echo "  $sql_tse\n  $sql_client\n\n";
    echo "oder erneut mit --apply-db aufrufen.\n";
    exit(0);
}

echo "8) Trage tse_id/client_id in vs_config ein (aktive DB, siehe vs_db_objects_inc.php) ...\n";
include_once __DIR__ . '/../vs_office_inc/config.inc.php';
include_once __DIR__ . '/../vs_lib/vs_db_objects.php';
$db = new vs_db();
$db->connect();
$db->query_params("UPDATE vs_config SET var_value = $1 WHERE var_name = 'tse_id'", array($tss_id));
$db->query_params("UPDATE vs_config SET var_value = $1 WHERE var_name = 'client_id'", array($client_id));
echo "vs_config aktualisiert.\n";
