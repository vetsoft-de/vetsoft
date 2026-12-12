<?php
/*
 *      kartei-config.php
 *      Feldkonfiguration fuer Besitzerkarte und Patientenkarte
 *      Entwuerfe (besitzerkarte.php, patientenkarte.php) und
 *      die zugehoerige kartei-api.php. Tabellen-/Spaltennamen kommen
 *      ausschliesslich aus dieser festen Konfiguration, nie direkt aus der
 *      Anfrage (Schutz vor SQL-Injection ueber Feldnamen).
 *
 *      "group" ordnet jedes Feld einem Themenblock zu (analog zu den
 *      vs_fieldset-Bloecken in besitzer_functions.php/patient_functions.php),
 *      "options" verweist auf einen Schluessel der von kartei-api.php
 *      gelieferten Lookup-Listen (Anrede/Titel/... aus den Stammdaten-Tabellen).
 */

function besitzerkarte_fields()
{
    return [
        'anrede'         => ['label' => 'Anrede', 'type' => 'select', 'options' => 'anrede', 'group' => 'Person'],
        'titel'          => ['label' => 'Titel', 'type' => 'select', 'options' => 'titel', 'group' => 'Person'],
        'briefanrede'    => ['label' => 'Briefanrede', 'type' => 'select', 'options' => 'briefanrede', 'group' => 'Person'],
        'name'           => ['label' => 'Name', 'type' => 'text', 'required' => true, 'maxlength' => 30, 'group' => 'Person'],
        'vorname'        => ['label' => 'Vorname', 'type' => 'text', 'maxlength' => 20, 'group' => 'Person'],
        'lebenspartner'  => ['label' => 'Lebenspartner', 'type' => 'text', 'maxlength' => 200, 'group' => 'Person'],

        'strasse'        => ['label' => 'Straße', 'type' => 'text', 'maxlength' => 30, 'group' => 'Adresse & Kontakt'],
        'plz'            => ['label' => 'PLZ', 'type' => 'text', 'maxlength' => 5, 'group' => 'Adresse & Kontakt'],
        'wohnort'        => ['label' => 'Wohnort', 'type' => 'text', 'maxlength' => 30, 'group' => 'Adresse & Kontakt'],
        'telefon_1'      => ['label' => 'Telefon 1', 'type' => 'text', 'maxlength' => 25, 'group' => 'Adresse & Kontakt'],
        'telefon_2'      => ['label' => 'Telefon 2', 'type' => 'text', 'maxlength' => 25, 'group' => 'Adresse & Kontakt'],
        'telefon_mobil'  => ['label' => 'Mobiltelefon', 'type' => 'text', 'maxlength' => 25, 'group' => 'Adresse & Kontakt'],
        'mail'           => ['label' => 'E-Mail', 'type' => 'text', 'maxlength' => 125, 'group' => 'Adresse & Kontakt'],
        'www'            => ['label' => 'Website', 'type' => 'text', 'maxlength' => 25, 'group' => 'Adresse & Kontakt'],
        'erstbesuch'     => ['label' => 'Erster Besuch', 'type' => 'date', 'group' => 'Adresse & Kontakt'],
        'letzterbesuch'  => ['label' => 'Letzter Besuch', 'type' => 'date', 'group' => 'Adresse & Kontakt'],

        'faktor'         => ['label' => 'Faktor', 'type' => 'float', 'default' => 1, 'group' => 'Zahlung'],
        'rabatt'         => ['label' => 'Rabatt %', 'type' => 'float', 'group' => 'Zahlung'],
        'konto'          => ['label' => 'Konto (IBAN)', 'type' => 'text', 'maxlength' => 15, 'group' => 'Zahlung'],
        'blz'            => ['label' => 'BLZ', 'type' => 'text', 'maxlength' => 8, 'group' => 'Zahlung'],
        'rechnungoffen'  => ['label' => 'Unbezahlte Rechnungen €', 'type' => 'float', 'group' => 'Zahlung'],
        'einzug'         => ['label' => 'Einzugsermächtigung', 'type' => 'bool', 'group' => 'Zahlung'],
        'impferinnerung' => ['label' => 'Impferinnerungen', 'type' => 'bool', 'group' => 'Zahlung'],

        'e_rechnung_typ' => ['label' => 'Rechnungsart', 'type' => 'select', 'options' => 'e_rechnung_typ', 'default' => '0', 'group' => 'Digitale Rechnungsstellung'],
        'leitweg_id'     => ['label' => 'Leitweg-ID', 'type' => 'text', 'maxlength' => 50, 'group' => 'Digitale Rechnungsstellung'],

        'messagetext'    => ['label' => 'Messagetext für die Karteikarte', 'type' => 'text', 'maxlength' => 200, 'group' => 'Notizen'],
        'memo'           => ['label' => 'Memo', 'type' => 'longtext', 'group' => 'Notizen'],
    ];
}

function besitzerkarte_groups()
{
    return [
        'Person'                     => 'bi-person',
        'Adresse & Kontakt'          => 'bi-geo-alt',
        'Zahlung'                    => 'bi-cash-coin',
        'Digitale Rechnungsstellung' => 'bi-receipt',
        'Notizen'                    => 'bi-journal-text',
    ];
}

function patientenkarte_fields()
{
    return [
        'name'            => ['label' => 'Name', 'type' => 'text', 'required' => true, 'maxlength' => 30, 'group' => 'Patient'],
        'tierart'         => ['label' => 'Tierart', 'type' => 'select', 'options' => 'tierart', 'group' => 'Patient'],
        'rasse'           => ['label' => 'Rasse', 'type' => 'select', 'options' => 'rasse', 'group' => 'Patient'],
        'farbe'           => ['label' => 'Farbe', 'type' => 'text', 'maxlength' => 60, 'group' => 'Patient'],
        'geschlecht'      => ['label' => 'Geschlecht', 'type' => 'select', 'options' => 'geschlecht', 'group' => 'Patient'],
        'geburtstag'      => ['label' => 'Geburtstag', 'type' => 'date', 'group' => 'Patient'],
        'gewicht'         => ['label' => 'Gewicht (kg)', 'type' => 'float', 'group' => 'Patient'],

        'chip'            => ['label' => 'Chip/Täto-ID', 'type' => 'text', 'column' => 'id', 'maxlength' => 25, 'group' => 'Kennzeichnung'],
        'eupass'          => ['label' => 'EU-Pass', 'type' => 'text', 'maxlength' => 25, 'group' => 'Kennzeichnung'],
        'pat_ident'       => ['label' => 'IDENT', 'type' => 'text', 'maxlength' => 40, 'group' => 'Kennzeichnung'],

        'auslauf'         => ['label' => 'Freier Auslauf', 'type' => 'bool', 'group' => 'Status'],
        'vorsicht'        => ['label' => 'Vorsicht, Cave Canem', 'type' => 'bool', 'group' => 'Status'],
        'tot'             => ['label' => 'Verstorben', 'type' => 'bool', 'group' => 'Status'],
        'anzeigetext'     => ['label' => 'Anzeigetext (Warnhinweis Karteikarte)', 'type' => 'text', 'maxlength' => 200, 'group' => 'Status'],
        'offen'           => ['label' => 'Offen €', 'type' => 'float', 'group' => 'Status'],

        'erstbesuch'      => ['label' => 'Erster Besuch', 'type' => 'date', 'group' => 'Termine'],
        'letzterbesuch'   => ['label' => 'Letzter Besuch', 'type' => 'date', 'group' => 'Termine'],

        'memo'            => ['label' => 'Memo', 'type' => 'longtext', 'group' => 'Notizen'],
        'geschichte'      => ['label' => 'Geschichte', 'type' => 'longtext', 'group' => 'Notizen'],
        'dauerbehandlung' => ['label' => 'Dauerbehandlung', 'type' => 'longtext', 'group' => 'Notizen'],
    ];
}

function patientenkarte_groups()
{
    return [
        'Patient'       => 'bi-paw',
        'Kennzeichnung' => 'bi-fingerprint',
        'Status'        => 'bi-shield-exclamation',
        'Termine'       => 'bi-calendar3',
        'Notizen'       => 'bi-journal-text',
    ];
}

// Anders als bei Dokumenten/Roentgen (behdoc_allowed_extensions()) bewusst nur
// echte Bildformate, da das Patientenfoto direkt als <img> dargestellt wird.
function patient_foto_allowed_extensions()
{
    return ['jpg', 'jpeg', 'png', 'gif'];
}

// Feste Auswahllisten, die (anders als Anrede/Titel/... ) nicht in einer
// eigenen Stammdaten-Tabelle liegen, siehe patient_functions.php::patient_form().
function patientenkarte_geschlecht_options()
{
    return ['männlich', 'weiblich', 'männlich kastriert', 'weiblich kastriert',
            'männlich sterilis.', 'weiblich sterilis.', 'Zwitter', 'sonstiges', 'unbekannt'];
}

function besitzerkarte_e_rechnung_typ_options()
{
    // Als value/label-Paare statt '0'=>'...'-Assoziativ-Array: PHP wuerde rein
    // numerische String-Keys beim json_encode() sonst stillschweigend zu einer
    // neu durchnummerierten Liste umbauen und die Codes '0'/'1'/'2' verlieren.
    return [
        ['value' => '0', 'label' => 'Normal (PDF)'],
        ['value' => '1', 'label' => 'ZUGFeRD Comfort'],
        ['value' => '2', 'label' => 'XRechnung (Behörde, Leitweg-ID nötig)'],
    ];
}
