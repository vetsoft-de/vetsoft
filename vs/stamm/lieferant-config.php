<?php
/*
 *      lieferant-config.php
 *      Feldkonfiguration fuer die Seite Lieferanten
 *      (lieferant.php / lieferant-api.php). 1:1 aus dem
 *      Original (stamm/lieferant.php) - zwei Spalten bewusst NICHT
 *      uebernommen: "bestelltelfon" (Tippfehler-Spalte, im Original
 *      nirgends verwendet) und "barsoi_vernr" (im Original in beiden
 *      Formularen nur als bs_hidden durchgereicht, nie ueber die UI
 *      editierbar - der Insert-Pfad schreibt dort sogar buggy den
 *      woertlichen String 'barsoi_vernr' statt eines Werts).
 */

function lieferant_fields()
{
    return [
        'name'           => ['type' => 'text', 'label' => 'Name', 'maxlength' => 30, 'required' => true],
        'strasse'        => ['type' => 'text', 'label' => 'Straße', 'maxlength' => 50],
        'plz'            => ['type' => 'text', 'label' => 'PLZ', 'maxlength' => 5],
        'ort'            => ['type' => 'text', 'label' => 'Ort', 'maxlength' => 50],
        'telefax'        => ['type' => 'text', 'label' => 'Fax', 'maxlength' => 50],
        'bestelltelefon' => ['type' => 'text', 'label' => 'Bestelltelefon', 'maxlength' => 50],
        'email'          => ['type' => 'text', 'label' => 'E-Mail', 'maxlength' => 80],
        'aussendienst'   => ['type' => 'longtext', 'label' => 'Außendienst'],
        'portofrei'      => ['type' => 'float', 'label' => 'Portofrei ab (€)'],
        'kundennummer'   => ['type' => 'text', 'label' => 'Kundennummer', 'maxlength' => 20],
        'memo'           => ['type' => 'longtext', 'label' => 'Memo'],
        'www'            => ['type' => 'text', 'label' => 'Website', 'maxlength' => 40],
    ];
}

// Tabellen mit echtem DB-FK (ON DELETE RESTRICT) auf vs_lieferant.lieferant_id
// - blockieren das Loeschen, siehe lieferant-api.php::delete. Per
// "\d vs_lieferant" verifiziert (NICHT per information_schema-Join ueber
// constraint_name - Postgres vergibt den Default-Namen "$1" mehrfach an
// verschiedene Tabellen, das fuehrte in einer frueheren Version dieser Datei
// zu einem falschen Treffer fuer vs_medikament, das GAR KEINE lieferant_id-
// Spalte hat). 'module' verweist auf den Tab-Key in stamm_modules()
// (stamm-config.php) fuer den Deep-Link aus der "verwendet"-Anzeige; null
// wenn keine Verwaltungsseite existiert.
function lieferant_dependent_tables()
{
    return [
        'futter'             => ['table' => 'vs_futter', 'label' => 'Futter', 'idCol' => 'futter_id', 'module' => 'futter'],
        'med_typ'            => ['table' => 'vs_med_typ', 'label' => 'Präparate', 'idCol' => 'med_typ_id', 'module' => 'med_typ'],
        'waren'              => ['table' => 'vs_waren', 'label' => 'Waren', 'idCol' => 'waren_id', 'module' => 'waren'],
        'fremdleistung'      => ['table' => 'vs_fremdleistung', 'label' => 'Fremdleistungen', 'idCol' => 'fremdleistung_id', 'module' => 'fremdleistung'],
        'verbrauchsmaterial' => ['table' => 'vs_verbrauchsmaterial', 'label' => 'Verbrauchsmaterial', 'idCol' => 'verbrauchsmaterial_id', 'module' => 'verbrauch'],
    ];
}

// vs_impfung.lieferant_id existiert, ist aber KEIN echter DB-FK (kein
// ON DELETE RESTRICT) - taucht im Original trotzdem in der "verwendet"-
// Anzeige auf (zeige_lieferant(), Zeile 182-187), blockiert dort aber das
// Loeschen nicht. Hier bewusst getrennt von lieferant_dependent_tables().
function lieferant_soft_ref_tables()
{
    return [
        'impfung' => ['table' => 'vs_impfung', 'label' => 'Impfungen', 'idCol' => 'impfung_id', 'module' => 'impfung'],
    ];
}
