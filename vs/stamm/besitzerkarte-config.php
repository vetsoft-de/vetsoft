<?php
/*
 *      besitzerkarte-config.php
 *
 *      Modul-/Feldkonfiguration fuer die Verwaltung der Lookup-
 *      Tabellen der Besitzerkarte (Anreden, Titel, Briefanreden, Ereignis-
 *      Typen). Wird wie stamm-config.php sowohl von zentral-api.php (Whitelist
 *      fuer Tabellen-/Spaltennamen) als auch vom Frontend genutzt.
 */

function besitzerkarte_modules()
{
    return [
        'anrede' => [
            'table' => 'vs_anrede',
            'id' => 'anrede_id',
            'label' => 'Anreden',
            'icon' => 'person-badge',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung' => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 20, 'required' => true],
            ],
        ],
        'titel' => [
            'table' => 'vs_titel',
            'id' => 'titel_id',
            'label' => 'Titel',
            'icon' => 'award',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung' => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 20, 'required' => true],
            ],
        ],
        'briefanrede' => [
            'table' => 'vs_briefanrede',
            'id' => 'briefanrede_id',
            'label' => 'Briefanreden',
            'icon' => 'envelope',
            'order' => 'bezeichnung',
            'fields' => [
                'bezeichnung' => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 50, 'required' => true],
            ],
        ],
        'bes_event_typ' => [
            'table' => 'vs_bes_event_typ',
            'id' => 'bes_event_typ_id',
            'label' => 'Ereignis-Typen',
            'icon' => 'calendar-event',
            'order' => 'name',
            'fields' => [
                'name'   => ['type' => 'text', 'label' => 'Name', 'maxlength' => 30, 'required' => true],
                'e_typ'  => ['type' => 'int', 'label' => 'Menüoption (e_typ)', 'required' => true],
            ],
        ],
    ];
}
