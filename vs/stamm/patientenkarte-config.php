<?php
/*
 *      patientenkarte-config.php
 *
 *      Modul-/Feldkonfiguration fuer die Verwaltung der Lookup-
 *      Tabellen der Patientenkarte (aktuell: Tierarten inkl. scil-Species-
 *      Mapping fuer die vIP-Laborschnittstelle). Wird wie stamm-config.php
 *      sowohl von zentral-api.php (Whitelist fuer Tabellen-/Spaltennamen) als
 *      auch vom Frontend genutzt.
 */

function patientenkarte_modules()
{
    return [
        'tierart' => [
            'table' => 'vs_tierart',
            'id' => 'tierart_id',
            'label' => 'Tierarten',
            'icon' => 'paw',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung'      => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 20, 'required' => true],
                'scil_species_id'  => ['type' => 'int', 'label' => 'scil Species-ID'],
                // Codeset TAMB_FORM, z.B. 111 Hund, 112 Katze, 123 Pferd -
                // siehe kartei/tamg-meldungen-api.php.
                'tam_form'         => ['type' => 'int', 'label' => 'HI-Tier Nutzungsart'],
            ],
        ],
    ];
}
