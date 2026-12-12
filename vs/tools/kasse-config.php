<?php
/*
 *      kasse-config.php
 *      Feldkonfiguration fuer die Seite Kassenabrechnung
 *      (kasse.php / kasse-api.php).
 */

function kasse_fields()
{
    return [
        'datum'     => ['label' => 'Datum', 'type' => 'date', 'required' => true],
        'ist'       => ['label' => 'Ist-Bestand €', 'type' => 'float', 'required' => true],
        'bemerkung' => ['label' => 'Bemerkung', 'type' => 'longtext'],
    ];
}
