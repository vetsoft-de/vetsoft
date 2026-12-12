<?php
/*
 *      kassenbewegung-config.php
 *      Feldkonfiguration fuer die Seite Kassenbewegung
 *      (kassenbewegung.php / kassenbewegung-api.php).
 */

function kassenbewegung_fields()
{
    return [
        'datum'         => ['label' => 'Datum', 'type' => 'date', 'required' => true],
        'bewegungsart'  => ['label' => 'Bewegung', 'type' => 'select', 'options' => 'bewegungsart', 'required' => true],
        'betrag'        => ['label' => 'Betrag €', 'type' => 'float', 'required' => true],
        'beschreibung'  => ['label' => 'Beschreibung', 'type' => 'longtext'],
    ];
}

// 1:1 aus kassenbewegung.php (zeige_kasse()/neuer_kasse(), bs_listbox
// "bewegung"). "Geldtransit zu"/"ab" werden intern einheitlich als
// gv_typ='Geldtransit' gespeichert (Vorzeichen kodiert die Richtung), hier
// aber als zwei getrennte Auswahlmoeglichkeiten angeboten wie im Original.
function bewegungsart_options()
{
    return ['Privatentnahme', 'Privateinlage', 'Geldtransit zu', 'Geldtransit ab', 'Auszahlung'];
}
