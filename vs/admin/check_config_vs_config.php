<?php
/**
 *      check_config_vs_config.php
 *
 *      Vergleicht eine (alte, statische) config.inc.php mit den Eintraegen
 *      in vs_config - rein lesend, keine Schreibaktion (im Unterschied zum
 *      aelteren admin/ImportConfig-inc.php, das abweichende Werte
 *      automatisch in die DB uebernimmt). Nutzt dieselbe Vergleichslogik
 *      wie der "Konfig pruefen"-Reiter im Migrationstool (siehe
 *      config_check_lib.php) - hier als CLI-Variante fuer den Fall, dass
 *      kein Browser-Zugriff auf die Zielumgebung besteht.
 *
 *      Hintergrund: vs_office_inc/config.inc.php liest inzwischen alle
 *      Konstanten live aus vs_config (siehe Kopfkommentar dort statt einer
 *      generierten Datei). Bestandsinstallationen koennen aber noch eine
 *      alte, statische config.inc.php auf der Platte haben (nicht Teil von
 *      Git, siehe .gitignore) - deren Werte gehen ersatzlos verloren, sobald
 *      "Konfig aktivieren" (admin/create_config-inc.php) die Datei durch den
 *      neuen dynamischen Loader ersetzt, falls sie vorher nicht auch in
 *      vs_config stehen. Dieses Tool prueft genau das, bevor man umstellt
 *      bzw. bevor man bei einer Kunden-Echtmigration die wiederhergestellte
 *      DB als vollstaendig betrachtet.
 *
 *      Aufruf:
 *        php check_config_vs_config.php <pfad-zur-alten-config.inc.php> --db=demo|neu
 *        php check_config_vs_config.php <pfad-zur-alten-config.inc.php> --constring="host=... port=... dbname=... user=... password=..."
 *
 *      --db=demo/neu nutzen die in vs_db_objects_inc.php hinterlegten
 *      Standardverbindungen dieser Umgebung; --constring erlaubt eine
 *      beliebige andere Datenbank (z.B. bei einer Kundenmigration auf einem
 *      anderen Server) im ueblichen pg_connect()-Format. Bewusst kein
 *      stiller Default - bei einem Migrations-Check soll nie unbemerkt die
 *      falsche DB gepflegt werden.
 *
 *      Exit-Code: 0, wenn alle Werte aus der Datei unveraendert in
 *      vs_config stehen; 1 bei fehlenden/abweichenden/nicht auswertbaren
 *      Eintraegen (zur Nutzung in Skripten).
 */

if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "Nur per CLI aufrufbar.\n");
    exit(1);
}

function usage_and_exit($msg = null)
{
    if ($msg !== null) {
        fwrite(STDERR, $msg . "\n\n");
    }
    fwrite(STDERR, "Usage: php check_config_vs_config.php <config.inc.php-Pfad> (--db=demo|neu | --constring=\"...\")\n");
    exit(1);
}

$args = $argv;
array_shift($args); // Skriptname

$configFile = null;
$db_arg = null;
$constring_arg = null;

foreach ($args as $arg) {
    if (strpos($arg, '--db=') === 0) {
        $db_arg = substr($arg, 5);
    } elseif (strpos($arg, '--constring=') === 0) {
        $constring_arg = substr($arg, 12);
    } elseif (isset($arg[0]) && $arg[0] !== '-' && $configFile === null) {
        $configFile = $arg;
    } else {
        usage_and_exit("Unbekanntes Argument: $arg");
    }
}

if ($configFile === null) {
    usage_and_exit("Bitte den Pfad zur (alten) config.inc.php angeben.");
}
if (!is_file($configFile) || !is_readable($configFile)) {
    usage_and_exit("Datei nicht gefunden oder nicht lesbar: $configFile");
}

include_once __DIR__ . "/../vs_lib/vs_db_objects.php";
include_once __DIR__ . "/config_check_lib.php";

if ($constring_arg !== null) {
    $constring = $constring_arg;
} elseif ($db_arg === 'demo') {
    $constring = vs_constring_demo;
} elseif ($db_arg === 'neu') {
    $constring = vs_constring_neu;
} else {
    usage_and_exit("Bitte --db=demo, --db=neu oder --constring=\"...\" angeben - keine stille Standardauswahl bei einem Migrations-Check.");
}

$fileValues = config_check_parse_file(file_get_contents($configFile));
if (empty($fileValues)) {
    usage_and_exit("Keine define()-Aufrufe in $configFile gefunden - ist das wirklich die alte, statische config.inc.php?");
}

$db = new vs_db(vs_dbtyp, $constring);
$db->connect();
if (!$db->link) {
    fwrite(STDERR, "Datenbankverbindung fehlgeschlagen (constring pruefen): $constring\n");
    exit(1);
}
$dbValues = config_check_load_db_values($db);
$db->close();

$cmp = config_check_compare($fileValues, $dbValues);

echo "Geprueft: " . count($fileValues) . " define()-Eintraege aus $configFile gegen vs_config (" . count($dbValues) . " Zeilen)\n\n";
echo "OK (identisch): {$cmp['ok']}\n";

if ($cmp['fehlend']) {
    echo "\nFEHLT KOMPLETT in vs_config (" . count($cmp['fehlend']) . "):\n";
    foreach ($cmp['fehlend'] as $e) {
        echo "  - {$e['name']} = " . var_export($e['file_value'] ?? $e['raw'], true) . "\n";
    }
}

if ($cmp['abweichend']) {
    echo "\nWERT WEICHT AB (" . count($cmp['abweichend']) . "):\n";
    foreach ($cmp['abweichend'] as $e) {
        echo "  - {$e['name']}: Datei=" . var_export($e['file_value'], true) . "  DB=" . var_export($e['db_value'], true) . "\n";
    }
}

if ($cmp['nicht_auswertbar']) {
    echo "\nWERT NICHT AUTOMATISCH AUSWERTBAR - bitte manuell pruefen (" . count($cmp['nicht_auswertbar']) . "):\n";
    foreach ($cmp['nicht_auswertbar'] as $e) {
        $dbVal = array_key_exists($e['name'], $dbValues) ? var_export($e['db_value'], true) : '(fehlt in vs_config)';
        echo "  - {$e['name']}: Datei-Ausdruck={$e['raw']}  DB=$dbVal\n";
    }
}

echo "\n";
if (!$cmp['fehlend'] && !$cmp['abweichend'] && !$cmp['nicht_auswertbar']) {
    echo "Alle Werte aus der Datei stehen unveraendert in vs_config.\n";
    exit(0);
}
echo "=> Vor der Umstellung ('Konfig aktivieren') bzw. vor Abschluss der Migration pruefen/nachziehen, sonst gehen die obigen Werte verloren.\n";
exit(1);
