<?php
/*
 *      config_check_lib.php
 *
 *      Gemeinsame Logik fuer den Abgleich einer (alten, statischen)
 *      config.inc.php gegen die Eintraege in vs_config - genutzt sowohl von
 *      check_config_vs_config.php (CLI) als auch vom "Konfig pruefen"-
 *      Reiter im Migrationstool (migrationstool-api.php). Rein
 *      lesend, keine Schreibaktion.
 *
 *      Hintergrund siehe Kopfkommentar von check_config_vs_config.php.
 */

include_once __DIR__ . "/../vs_lib/config_wert.php";

// Wandelt den PHP-Ausdruck hinter dem Komma eines define()-Aufrufs in den
// String um, den vs_config (var_value ist immer text) dafuer speichern
// wuerde. Nur die in einer statischen config.inc.php ueblichen Faelle
// (String-Literal, Zahl, true/false/null) werden unterstuetzt - bewusst
// kein eval(), auch nicht fuer eine lokale, vertrauenswuerdige Datei.
function config_check_parse_define_value($expr)
{
    $expr = trim($expr);
    if (preg_match('/^\'((?:\\\\.|[^\'\\\\])*)\'$/s', $expr, $m)) {
        return strtr($m[1], ['\\\'' => '\'', '\\\\' => '\\']);
    }
    if (preg_match('/^"((?:\\\\.|[^"\\\\])*)"$/s', $expr, $m)) {
        return strtr($m[1], ['\\"' => '"', '\\\\' => '\\', '\\n' => "\n", '\\t' => "\t"]);
    }
    if (preg_match('/^-?\d+(\.\d+)?$/', $expr)) {
        return $expr;
    }
    $lower = strtolower($expr);
    if ($lower === 'true') return '1';
    if ($lower === 'false' || $lower === 'null') return '';
    return null; // nicht automatisch auswertbar (z.B. eine Ausdrucks-/Variablen-Referenz)
}

// Liefert ['name' => ['raw' => Ausdruckstext, 'value' => geparster Wert|null]]
// fuer jeden define()-Aufruf im uebergebenen Dateiinhalt.
function config_check_parse_file($content)
{
    preg_match_all(
        '/define\s*\(\s*[\'"]([A-Za-z_][A-Za-z0-9_]*)[\'"]\s*,\s*(.+?)\s*\)\s*;/s',
        $content,
        $matches,
        PREG_SET_ORDER
    );
    $fileValues = [];
    foreach ($matches as $m) {
        $fileValues[$m[1]] = ['raw' => $m[2], 'value' => config_check_parse_define_value($m[2])];
    }
    return $fileValues;
}

// Vergleicht die geparsten Datei-Werte gegen ['var_name' => 'var_value', ...]
// aus vs_config. Liefert ['ok' => int, 'fehlend' => [...], 'abweichend' =>
// [...], 'nicht_auswertbar' => [...]] - die drei Listen enthalten Eintraege
// der Form ['name' => ..., 'raw' => ..., 'file_value' => ..., 'db_value' => ...].
function config_check_compare($fileValues, $dbValues)
{
    $result = ['ok' => 0, 'fehlend' => [], 'abweichend' => [], 'nicht_auswertbar' => []];
    ksort($fileValues);
    foreach ($fileValues as $name => $info) {
        if (!array_key_exists($name, $dbValues)) {
            $result['fehlend'][] = ['name' => $name, 'raw' => $info['raw'], 'file_value' => $info['value']];
        } elseif ($info['value'] === null) {
            $result['nicht_auswertbar'][] = ['name' => $name, 'raw' => $info['raw'], 'db_value' => $dbValues[$name]];
        } elseif ($info['value'] !== vs_config_wert_dekodieren($dbValues[$name])) {
            // DB-Wert so, wie ihn der Loader als Konstante setzt (\n, \" aufgeloest)
            $result['abweichend'][] = ['name' => $name, 'raw' => $info['raw'], 'file_value' => $info['value'], 'db_value' => $dbValues[$name]];
        } else {
            $result['ok']++;
        }
    }
    return $result;
}

// Liest alle vs_config-Zeilen der uebergebenen (bereits verbundenen) vs_db-
// Instanz als ['var_name' => 'var_value', ...].
function config_check_load_db_values($db)
{
    $db->query("SELECT var_name, var_value FROM vs_config");
    $dbValues = [];
    while ($row = $db->fetch_row()) {
        $dbValues[$row[0]] = $row[1];
    }
    $db->free_result();
    return $dbValues;
}
