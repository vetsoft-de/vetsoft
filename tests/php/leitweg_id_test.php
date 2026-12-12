<?php
/*
 * Unit-Tests der Leitweg-ID-Pruefung (vs/vs_lib/leitweg_id.php), ohne DB.
 * Aufruf ueber tests/test_leitweg_id.py; Ausgabe JSON {"ok": n, "fehler": [...]}.
 */
error_reporting(E_ALL);
require __DIR__ . '/../../vs/vs_lib/leitweg_id.php';

$ok = 0;
$fehler = [];
$gueltig = ['04011000-12345-03', '04011000-1234512345-06', '991-12345-73', '991-01234-38', '04011000-ABC123-' . leitweg_id_pruefziffer('04011000ABC123'), '12-' . leitweg_id_pruefziffer('12')];
$ungueltig = ['', '04011000-12345-04', '04011000-12345', '1-12345-03', '0401100012345-03', '04011000_12345_03', '04011000-12345-3', '04011000-abc-00', '1234567890123-1-00', '04011000-' . str_repeat('1', 31) . '-00'];
foreach ($gueltig as $id) {
    if (leitweg_id_fehler($id) === null) $ok++; else $fehler[] = "gueltig abgelehnt: $id";
}
foreach ($ungueltig as $id) {
    if (leitweg_id_fehler($id) !== null) $ok++; else $fehler[] = "ungueltig akzeptiert: $id";
}
$norm = leitweg_id_normalisieren("  04011000-abc123-xx ");
if ($norm === '04011000-ABC123-XX') $ok++; else $fehler[] = "normalisieren: $norm";
echo json_encode(['ok' => $ok, 'fehler' => $fehler]) . "\n";
