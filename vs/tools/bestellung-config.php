<?php
/*
 *      bestellung-config.php
 *      Feldkonfiguration + "Katalog"-Tabellen fuer die
 *      Bestellungen (bestellung.php / -api.php).
 */

function bestellung_fields()
{
    return [
        'datum_ziel' => ['type' => 'date', 'label' => 'Ziel'],
        'bestellart' => ['type' => 'select', 'label' => 'Bestellart', 'options' => ['Außendienst' => 'Außendienst', 'Telefon' => 'Telefon', 'email' => 'E-Mail', 'online' => 'Online'], 'default' => 'Telefon'],
        'bestelltext' => ['type' => 'longtext', 'label' => 'Bestellung'],
        'bemerkung' => ['type' => 'text', 'label' => 'Bemerkung', 'maxlength' => 255],
    ];
}

// Katalogtabellen fuer "Schnell hinzufügen" (Original: a_insert_impfung/
// a_insert_med/a_insert_verbrauchsmaterial/a_insert_futter in bestellung.php).
// Medikamente haengen nicht direkt an lieferant_id, sondern indirekt ueber
// vs_med_typ (wie bei lieferant-api.php::lieferant_verwendet_medikamente())
// - deshalb 'join' statt 'table' fuer diesen einen Fall.
function bestellung_katalog_tabellen()
{
    return [
        'impfung' => ['label' => 'Impfstoffe', 'kuerzel' => 'I', 'table' => 'vs_impfung', 'idCol' => 'impfung_id'],
        'medikament' => ['label' => 'Medikamente', 'kuerzel' => 'M', 'join' => 'vs_medikament m JOIN vs_med_typ t ON m.med_typ_id = t.med_typ_id', 'idCol' => 'm.medikament_id', 'bezCol' => 'm.bezeichnung', 'lieferantCol' => 't.lieferant_id'],
        'verbrauchsmaterial' => ['label' => 'Verbrauchsmaterial', 'kuerzel' => 'V', 'table' => 'vs_verbrauchsmaterial', 'idCol' => 'verbrauchsmaterial_id'],
        'futter' => ['label' => 'Futter', 'kuerzel' => 'F', 'table' => 'vs_futter', 'idCol' => 'futter_id'],
    ];
}
