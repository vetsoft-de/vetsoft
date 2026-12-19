<?php
// Lokale Bestandsaufnahme. Nur --online fragt Fiskaly ab, ohne Schreibzugriff.
require __DIR__ . '/cli_start.php';

use Vetsoft\Tse\CurlHttpClient;
use Vetsoft\Tse\TseConfig;
use Vetsoft\Dsfinvk\DsfinvkClient;

function abbrechen(string $text): never
{
    fwrite(STDERR, "$text\n");
    exit(1);
}

$db->query("SELECT json->>'_env', json->>'tss_id', json->>'client_id',
    min(to_timestamp((json->>'time_start')::bigint)::date),
    max(to_timestamp((json->>'time_start')::bigint)::date), count(*)
    FROM vs_transaction WHERE json->>'state'='FINISHED' GROUP BY 1,2,3 ORDER BY 4");
$paare = [];
while ($r = $db->fetch_row()) {
    [$env, $tss, $client, $von, $bis, $anzahl] = $r;
    $rolle = $client === dsfinvk_client()->clientId() ? 'aktuell' : 'früher';
    echo "$rolle $env  TSS $tss  Client $client  $von bis $bis  $anzahl Belege\n";
    if ($client === cli_option('client')) $paare[] = [$env, $tss, $client];
}
$db->free_result();
$db->query("SELECT min(datum), max(datum), count(*) FROM vs_kasse
    WHERE storno <> '1' AND kasseb_id_anfangsbestand IS NOT NULL AND dsfinvk_closing_id IS NULL");
[$von, $bis, $anzahl] = $db->fetch_row();
$db->free_result();
echo "Gesamte Datenbank $cli_db, Abschlüsse ohne lokale ID: $anzahl" . ($anzahl ? " ($von bis $bis)" : '') . ".\n";
if (cli_option('client') === null && cli_option('online') === null) exit(0);
if (count($paare) !== 1) abbrechen('Bitte einen eindeutigen Journal-Client mit --client=UUID auswählen.');
[$env, $tss, $client] = $paare[0];
foreach ([$client, $tss] as $id) {
    if (!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $id)) abbrechen('Ungültige Kennung.');
}
// Nur lokal fehlende IDs untersuchen. Die aktive Kasse bleibt unverändert.
$db->query("SELECT kasse_id, to_char(datum, 'YYYY-MM-DD'), time_id FROM vs_kasse
    WHERE storno <> '1' AND kasseb_id_anfangsbestand IS NOT NULL AND dsfinvk_closing_id IS NULL
    ORDER BY time_id, kasse_id");
$offen = [];
while ($r = $db->fetch_row()) $offen[] = $r;
$db->free_result();
$builder = dsfinvk_closing_builder($db);
$tage = [];
foreach ($offen as [$id, $datum, $zeit]) {
    [$start, $ende] = $builder->fensterFuer((int)$zeit, $datum);
    [$payload, $hinweis] = $builder->bauen((int)$id, $start, $ende, $datum, $client);
    if ($payload !== null) $tage[$id] = $datum;
    if (cli_option('details') !== null) echo "$datum Kasse $id: " . ($hinweis ?? 'Vorschau möglich') . "\n";
}
echo 'Lokal ohne ID, Vorschau für diesen Client möglich: ' . count($tage) . " von $anzahl.\n";
if (cli_option('online') === null) exit(0);
$cfg = TseConfig::fromEnvironment();
if (!in_array($env, ['TEST', 'LIVE'], true) || ($cli_db === 'demo' && $env !== 'TEST')
    || !str_starts_with($cfg->apiKey, strtolower($env) . '_')) {
    abbrechen('Journal und API-Umgebung passen nicht zusammen. Keine Anfrage gesendet.');
}
$http = new CurlHttpClient();
foreach ([TseConfig::API_URL, DsfinvkClient::API_URL] as $url) {
    $auth = $http->request('POST', "$url/auth", json_encode(['api_key'=>$cfg->apiKey, 'api_secret'=>$cfg->apiSecret]));
    $data = $auth->json();
    if (!$auth->ok() || empty($data['access_token']) || ($data['access_token_claims']['env'] ?? '') !== $env) {
        abbrechen('Fiskaly hat die Journal-Umgebung nicht bestätigt.');
    }
    $token = $data['access_token'];
    $tse = $url === TseConfig::API_URL;
    $pfad = $tse ? "/tss/$tss/client/$client" : "/cash_registers/$client";
    $res = $http->request('GET', $url . $pfad, null, $token);
    $obj = $res->json();
    if (!$res->ok()) abbrechen("$pfad HTTP $res->code. Zuordnung im Konto nicht bestätigt.");
    if (($obj['_env'] ?? '') !== $env || ($obj['tss_id'] ?? '') !== $tss || ($obj[$tse ? '_id' : 'client_id'] ?? '') !== $client) {
        abbrechen('Abweichende TSS, Umgebung oder Client-ID.');
    }
    if ($tse) {
        echo "TSE-Client: " . ($obj['state'] ?? 'unbekannt') . "\n";
        continue;
    }
    echo "DSFinV-K-Kasse bestätigt.\n";
    $offset = $aktiv = $geloescht = 0;
    $gesehen = [];
    do {
        $res = $http->request('GET', "$url/cash_point_closings?client_id=$client&limit=100&offset=$offset", null, $token);
        $seite = $res->json();
        if (!$res->ok() || !is_array($seite['data'] ?? null)) abbrechen("Abschlussliste unvollständig (HTTP $res->code).");
        foreach ($seite['data'] as $abschluss) {
            if (($abschluss['client_id'] ?? '') !== $client || empty($abschluss['state'])) abbrechen('Unerwartete Abschlussdaten.');
            $closingId = $abschluss['closing_id'] ?? '';
            if ($closingId === '' || isset($gesehen[$closingId])) abbrechen('Abschlussliste nicht eindeutig.');
            $gesehen[$closingId] = true;
            if ($abschluss['state'] === 'DELETED') $geloescht++;
            else {
                $aktiv++;
                $id = $abschluss['cash_point_closing_export_id'] ?? '';
                if (isset($tage[$id])) echo "Kasse $id ($tage[$id]): Export-ID bei Fiskaly bereits vorhanden.\n";
            }
        }
        $offset += count($seite['data']);
        if (!$seite['data'] && !empty($seite['_next'])) abbrechen('Ungültige Folgeseite.');
    } while (!empty($seite['_next']));
    echo "Fiskaly-Abschlüsse dieses Clients: $aktiv nicht gelöscht, $geloescht gelöscht.\n";
}
