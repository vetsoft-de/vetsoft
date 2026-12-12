<?php
/*
 *      karteikarte-config.php
 *
 *      Modul-/Feldkonfiguration fuer die Verwaltung der Lookup-
 *      Tabellen der Karteikarte (aktuell: Behandlungs-/Wartezimmer-Status).
 *      Wird wie stamm-config.php sowohl von zentral-api.php (Whitelist fuer
 *      Tabellen-/Spaltennamen) als auch vom Frontend genutzt.
 */

function karteikarte_modules()
{
    return [
        'status' => [
            'table' => 'vs_status',
            'id' => 'status_id',
            'label' => 'Status',
            'icon' => 'flag',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung' => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 60, 'required' => true],
            ],
        ],
    ];
}
