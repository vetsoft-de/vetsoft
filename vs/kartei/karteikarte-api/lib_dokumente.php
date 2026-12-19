<?php
// Hilfsfunktionen fuer die Module behdoc und roentgen.
// Eingebunden von ../karteikarte-api.php.
if (!defined('KARTEI26_API')) { http_response_code(404); exit; }

function behdoc_row_to_item($row)
{
    $filename = $row[5];
    $ext = $filename ? strtolower(pathinfo($filename, PATHINFO_EXTENSION)) : null;
    return [
        'id' => (int)$row[0],
        'behandlung_id' => (int)$row[1],
        'patient_id' => (int)$row[2],
        'bezeichnung' => $row[3] ?? '',
        'memo' => $row[4] ?? '',
        'has_file' => $filename !== null && $filename !== '',
        'ext' => $ext,
        'previewable' => $ext && in_array($ext, behdoc_previewable_extensions(), true),
    ];
}

// Wie behdoc_row_to_item(), aber ueber die generische Feldkonfiguration
// (roentgen_fields() hat - anders als behdoc - mehrere typisierte Felder:
// kv/mas als Zahl, format/raster/qualitaet als Auswahl).
function roentgen_row_to_item($named, $idValue)
{
    $item = row_to_item($named, $idValue, roentgen_fields());
    $filename = $named['filename'];
    $ext = $filename ? strtolower(pathinfo($filename, PATHINFO_EXTENSION)) : null;
    $item['has_file'] = $filename !== null && $filename !== '';
    $item['ext'] = $ext;
    $item['previewable'] = $ext && in_array($ext, behdoc_previewable_extensions(), true);
    // Aus ImagePilot uebernommene Bilder (integrationen/roentgen/import.py): die Original-DICOM liegt auf dem
    // Server, das Memo nennt sie in einer Zeile "DICOM: <pfad>". Die Karteikarte bietet dafuer
    // einen weasis://-Link an (nur am Server selbst sinnvoll, dort ist Weasis installiert).
    // Das Memo ist editierbar. Nur einen lokalen Dateipfad als einzelnes
    // Argument an Weasis übergeben, keine Steuerzeichen oder Befehlszusätze.
    $item['dicom_pfad'] = null;
    if (preg_match('~^DICOM: (/[^\r\n]+\.dcm)[ \t]*\r?$~imu', (string)($named['memo'] ?? ''), $m)
        && preg_match('~^/[\p{L}\p{M}\p{N} _.,()/+-]+$~uD', $m[1])
        && !preg_match('~/(?:\.{1,2})?/|^/ ~', $m[1])) {
        $item['dicom_pfad'] = $m[1];
    }
    return $item;
}

// qualitaet ist als 'select' konfiguriert (Wert kommt/geht als String '1'..'6',
// damit das <select> im Frontend unabhaengig von JS-Zahl/String-Aequivalenz
// bindet), die Spalte vs_roentgen.qualitaet ist aber smallint - ein leerer
// String ist dort ungueltig, wo field_from_request() sonst '' liefern wuerde.
function roentgen_field_value($name, $def, $data)
{
    $value = field_from_request($data[$name] ?? null, $def);
    return ($name === 'qualitaet' && $value === '') ? null : $value;
}
