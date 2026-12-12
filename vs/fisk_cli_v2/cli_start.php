<?php
/*
 * Gemeinsamer Start der Wartungsskripte in fisk_cli_v2/: nur per
 * Kommandozeile, Datenbank ausdruecklich waehlen (--db=neu fuer die
 * Praxisdatenbank, --db=demo fuer die Lernversion), dann vs_config laden
 * wie die Web-Oberflaeche (Konstanten tse_id, client_id, tse_stichtag ...).
 */
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Nur per Kommandozeile aufrufbar.\n");
}

function cli_option(string $name): ?string
{
    global $argv;
    foreach ($argv as $a) {
        if ($a === "--$name") return '';
        if (str_starts_with($a, "--$name=")) return substr($a, strlen($name) + 3);
    }
    return null;
}

function cli_db_waehlen(): string
{
    $db = cli_option('db');
    if (!in_array($db, ['neu', 'demo'], true)) {
        fwrite(STDERR, "Bitte die Datenbank angeben: --db=neu (Praxisdatenbank) oder --db=demo (Lernversion).\n");
        exit(2);
    }
    // vs_active_constring() liest die Session (siehe vs_db_objects_inc.php).
    @session_start();
    $_SESSION['vs_active_db'] = $db;
    return $db;
}

$cli_db = cli_db_waehlen();
include_once __DIR__ . '/../vs_lib/vs_db_objects.php';
include_once __DIR__ . '/../vs_office_inc/config.inc.php';
include_once __DIR__ . '/../vs_lib/tse_lib.php';
include_once __DIR__ . '/../vs_lib/dsfinvk_lib.php';
$db = new vs_db();
$db->connect();
