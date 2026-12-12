<?php
/*
 *      rechnung-config.php
 *      Feldkonfiguration fuer die Seite Rechnung
 *      (rechnung.php / rechnung-api.php).
 *
 *      Ausbaustand (Phase 1, siehe Plan): Rechnung-Kern (Liste/Angaben/
 *      Positionen), noch keine Zahlungen (Phase 2) oder Storno (Phase 3).
 *      Bewusst NICHT editierbar: rechnungnummer (wird bei Anlage einmalig
 *      vergeben, siehe make_rechnungnummer() in Klassik-rechnung.php) und besitzer_id
 *      (nur bei Anlage gesetzt) - beide bleiben im Original ebenfalls
 *      unveraenderlich nach dem Anlegen (a_post_edit's UPDATE-Liste enthaelt
 *      sie nicht).
 */

function rechnung_fields()
{
    return [
        'rechnungdatum'     => ['label' => 'Rechnungsdatum', 'type' => 'date', 'required' => true],
        'ausgabedatum'      => ['label' => 'Ausgabedatum', 'type' => 'date'],
        'ausgabeart'        => ['label' => 'Ausgabeart', 'type' => 'select', 'options' => 'ausgabeart', 'required' => true],
        'zahlfrist'         => ['label' => 'Zahlfrist', 'type' => 'date', 'required' => true],
        'memo'              => ['label' => 'Bemerkung', 'type' => 'longtext'],
        'zusatztext'        => ['label' => 'Zusatztext', 'type' => 'longtext'],
        'mahnung_1_datum'   => ['label' => '1. Mahnung Datum', 'type' => 'date'],
        'mahnung_1_gebuehr' => ['label' => '1. Mahnung Gebühr €', 'type' => 'float'],
        'mahnung_2_datum'   => ['label' => '2. Mahnung Datum', 'type' => 'date'],
        'mahnung_2_gebuehr' => ['label' => '2. Mahnung Gebühr €', 'type' => 'float'],
        'mahnung_3_datum'   => ['label' => '3. Mahnung Datum', 'type' => 'date'],
        'mahnung_3_gebuehr' => ['label' => '3. Mahnung Gebühr €', 'type' => 'float'],
    ];
}

// "e"/"m" fuer "per E-Mail" liefen in der Klassik je nach Formular
// auseinander (rechnung_neu() nutzte "m", rechnung_browse() beim Bearbeiten
// "e") - hier auf den in der Bearbeiten-Ansicht verwendeten (und damit fuer
// bestehende Datensaetze massgeblichen) Wert "e" vereinheitlicht.
function ausgabeart_options()
{
    return [
        ['value' => 'd', 'label' => 'direkt mitgegeben'],
        ['value' => 'p', 'label' => 'Postversand'],
        ['value' => 'e', 'label' => 'per E-Mail'],
        ['value' => 'f', 'label' => 'Telefax'],
        ['value' => 'b', 'label' => 'Eigenbedarf'],
    ];
}
