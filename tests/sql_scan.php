<?php
// sql_scan.php - findet $db->query(...)-Aufrufe, deren Argument Variablen enthaelt
// (String-Interpolation oder Verkettung) statt query_params() mit Platzhaltern zu nutzen.
// Tokenizer-basiert: Kommentare und auskommentierter Code zaehlen nicht.
// Aufruf:  php tests/sql_scan.php <wurzel>           -> JSON {datei: [zeilen...]}
//          php tests/sql_scan.php <wurzel> --liste   -> menschenlesbar
$root = rtrim($argv[1] ?? '.', '/');
$liste = in_array('--liste', $argv, true);
$skip = ['vendor', 'node_modules', 'Roentgen-Export_2026-11-14', 'int_data', 'vsdata', '.git'];
$it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    function ($f) use ($skip) { return !in_array($f->getFilename(), $skip, true); }
));
$ergebnis = [];
foreach ($it as $f) {
    if (!$f->isFile() || substr($f->getFilename(), -4) !== '.php') continue;
    $tokens = token_get_all(file_get_contents($f->getPathname()));
    $n = count($tokens);
    for ($i = 0; $i < $n; $i++) {
        $t = $tokens[$i];
        if (!is_array($t) || $t[0] !== T_OBJECT_OPERATOR) continue;
        // ->query (
        $j = $i + 1;
        while ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) $j++;
        if (!isset($tokens[$j]) || !is_array($tokens[$j]) || $tokens[$j][1] !== 'query') continue;
        $k = $j + 1;
        while ($k < $n && is_array($tokens[$k]) && $tokens[$k][0] === T_WHITESPACE) $k++;
        if (!isset($tokens[$k]) || $tokens[$k] !== '(') continue;
        $depth = 0; $hatVar = false; $line = $tokens[$j][2];
        for ($m = $k; $m < $n; $m++) {
            $x = $tokens[$m];
            if ($x === '(') $depth++;
            elseif ($x === ')') { $depth--; if ($depth === 0) break; }
            elseif (is_array($x) && in_array($x[0], [T_VARIABLE, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)) $hatVar = true;
        }
        if ($hatVar) $ergebnis[substr($f->getPathname(), strlen($root) + 1)][] = $line;
    }
}
ksort($ergebnis);
if ($liste) {
    $sum = 0;
    foreach ($ergebnis as $d => $z) { printf("%4d  %s  (Zeilen %s)\n", count($z), $d, implode(',', array_slice($z, 0, 12))); $sum += count($z); }
    echo "Gesamt: $sum Stellen in " . count($ergebnis) . " Dateien\n";
} else {
    echo json_encode($ergebnis, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
}
