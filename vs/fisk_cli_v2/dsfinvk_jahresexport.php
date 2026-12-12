<?php
/*
 * DSFinV-K-Exporte je Kalenderjahr bei Fiskaly ausloesen (z. B. nach der
 * Nachreichung, docs/tse-nachreichen.md Schritt 6). Jeder Export wird wie
 * von der Seite DSFinV-K-Export in vs_dsfinvk_export eingetragen, der
 * Status bis zur Fertigstellung abgefragt und die Datei optional
 * heruntergeladen.
 *
 *   Vorschau:   docker compose exec php-fpm-praxis php /var/www/html/vs/fisk_cli_v2/dsfinvk_jahresexport.php --db=neu
 *   Ausfuehren: ... dsfinvk_jahresexport.php --db=neu --ausfuehren [--jahre=2021-2026] [--herunterladen]
 *
 * Ohne --jahre: alle Jahre mit eingereichten Kassenabschluessen. Das
 * laufende Jahr endet am heutigen Tag. --herunterladen legt die Dateien
 * unter vs/vsdata/dsfinvk-export/ ab (per Web gesperrt).
 */
require __DIR__ . '/cli_start.php';

$db->query("SELECT DISTINCT extract(year FROM datum)::int FROM vs_kasse WHERE dsfinvk_closing_id IS NOT NULL ORDER BY 1");
$mitAbschluss = [];
while ($row = $db->fetch_row()) $mitAbschluss[] = (int)$row[0];
$db->free_result();

$jahre = $mitAbschluss;
if (($opt = cli_option('jahre')) !== null) {
    if (!preg_match('/^(\d{4})(?:-(\d{4}))?$/', $opt, $m)) {
        fwrite(STDERR, "--jahre=JJJJ oder --jahre=JJJJ-JJJJ\n");
        exit(2);
    }
    $jahre = range((int)$m[1], (int)($m[2] ?? $m[1]));
}
$heute = date('Y-m-d');
$zeitraeume = [];
foreach ($jahre as $j) {
    $bis = min("$j-12-31", $heute);
    if ("$j-01-01" > $heute) continue;
    $zeitraeume[$j] = ["$j-01-01", $bis];
}

echo "Datenbank: $cli_db\nJahre mit eingereichten Kassenabschlüssen: " . (implode(', ', $mitAbschluss) ?: 'keine') . "\n";
foreach ($zeitraeume as $j => [$von, $bis]) echo "  Export $j: $von bis $bis\n";
if (cli_option('ausfuehren') === null) {
    echo "\nNur Vorschau, nichts ausgelöst. Zum Ausführen --ausfuehren anhängen.\n";
    exit(0);
}

$client = dsfinvk_client();
[$token, $fehler] = $client->token();
if ($fehler) {
    fwrite(STDERR, "Anmeldung bei Fiskaly fehlgeschlagen: $fehler\n");
    exit(1);
}

$exporte = [];
$fehlerZahl = 0;
echo "\nLöse aus ...\n";
foreach ($zeitraeume as $j => [$von, $bis]) {
    [$exportId, $state, $fehler] = $client->exportAusloesenMitRetry($token, $von, $bis, 'zip');
    if ($fehler) {
        echo "  $j: FEHLER $fehler\n";
        $fehlerZahl++;
        continue;
    }
    $db->query_params(
        "INSERT INTO vs_dsfinvk_export (export_id, date_start, date_end, format, state, user_id, time_creation) VALUES ($1,$2,$3,'zip',$4,NULL,$5)",
        [$exportId, $von, $bis, $state, time()]
    );
    $db->free_result();
    $exporte[$j] = $exportId;
    echo "  $j: ausgelöst ($exportId, $state)\n";
}

// Status abfragen, bis alle fertig sind (Fiskaly braucht je nach Umfang einige Minuten)
$ende = time() + (int)(cli_option('wartezeit') ?? 1800);
$offen = $exporte;
$stand = [];
echo "\nWarte auf Fertigstellung ...\n";
while ($offen && time() < $ende) {
    foreach ($offen as $j => $exportId) {
        [$state, $fehler] = $client->exportStatus($token, $exportId);
        if ($fehler) {
            // Token kann waehrend langer Wartezeit ablaufen
            [$token] = $client->token();
            continue;
        }
        $stand[$j] = $state;
        if ($state !== null && $state !== 'PENDING' && $state !== 'WORKING') {
            $db->query_params("UPDATE vs_dsfinvk_export SET state = $1 WHERE export_id = $2", [$state, $exportId]);
            $db->free_result();
            echo "  $j: $state\n";
            unset($offen[$j]);
        }
    }
    if ($offen) sleep(10);
}
foreach ($offen as $j => $exportId) {
    echo "  $j: noch nicht fertig (" . ($stand[$j] ?? '?') . ") - Status später auf der Seite DSFinV-K-Export ansehen\n";
}

if (cli_option('herunterladen') !== null) {
    $ziel = __DIR__ . '/../vsdata/dsfinvk-export';
    if (!is_dir($ziel)) mkdir($ziel, 0770, true);
    echo "\nLade herunter nach vs/vsdata/dsfinvk-export/ ...\n";
    foreach ($exporte as $j => $exportId) {
        if (($stand[$j] ?? '') !== 'COMPLETED') continue;
        [$inhalt, $fehler] = $client->exportHerunterladen($token, $exportId);
        if ($fehler) {
            echo "  $j: $fehler\n";
            $fehlerZahl++;
            continue;
        }
        $datei = "$ziel/dsfinvk_{$j}_{$zeitraeume[$j][0]}_{$zeitraeume[$j][1]}.zip";
        file_put_contents($datei, $inhalt);
        echo "  $j: " . basename($datei) . " (" . round(strlen($inhalt) / 1024) . " KB)\n";
    }
}

$fertig = count(array_filter($stand, fn($s) => $s === 'COMPLETED'));
echo "\nFertig: $fertig von " . count($zeitraeume) . " Exporten abgeschlossen.\n";
exit($fehlerZahl || $fertig < count($zeitraeume) ? 1 : 0);
