<?php
/*
 *      standardbehandlung-config.php
 *      Feldkonfiguration fuer die Seite Standardbehandlungen
 *      (standardbehandlung.php / -api.php). 1:1 aus dem Original
 *      (stamm/standard.php, vs_standard-Tabelle).
 */

function standard_fields()
{
    return [
        'bezeichnung'   => ['type' => 'text', 'label' => 'Bezeichnung', 'maxlength' => 120, 'required' => true],
        'kurz'          => ['type' => 'text', 'label' => 'Kürzel', 'maxlength' => 12],
        'rang'          => ['type' => 'int', 'label' => 'Rang'],
        'barcode'       => ['type' => 'text', 'label' => 'Barcode', 'maxlength' => 20],
        'faktor'        => ['type' => 'float', 'label' => 'Faktor'],
        'faktor_typ'    => ['type' => 'select', 'label' => 'Faktor gilt als', 'options' => ['i' => 'Immer', 'o' => 'Obergrenze', 'u' => 'Untergrenze'], 'default' => 'i'],
        'ins_kommentar' => ['type' => 'bool', 'label' => 'Kommentar in Behandlungstext einfügen'],
        'kommentar'     => ['type' => 'longtext', 'label' => 'Kommentar (wird bei Verwendung ggf. in die Behandlung übernommen)'],
        'memo'          => ['type' => 'longtext', 'label' => 'Bemerkung'],
    ];
}

// Quelltabellen fuer die 8 Positions-Typen einer Standardbehandlung
// (vs_stapos.typ). 1:1 aus anylyze_kurz()/vs_office_stapos_form() im
// Original. 'tp' = Tabelle unterstuetzt Teilpackung/Teilabgabe (eigene
// t_bezeichnung-Spalte, fuer die manuelle Katalog-Auswahl); 'tp_kurz' =
// zusaetzlich eine eigene t_kurz-Spalte vorhanden, UND das Original
// unterstuetzt dafuer die Kurz-Schnelleingabe (anylyze_kurz(): nur bei
// M/A der Fall - vs_futter hat zwar t_bezeichnung, aber keine t_kurz-Spalte
// und im Original auch keinen entsprechenden Fallback-Zweig, deshalb hier
// bewusst false). 'filter' wird bei Katalogsuche, Kurz-Schnelleingabe und
// beim tatsaechlichen Einfuegen angewendet (can_stapos_insert im Original:
// nicht verfuegbare Artikel duerfen nicht mehr zugefuegt werden).
function standard_katalog_tabellen()
{
    return [
        'leistung'           => ['label' => 'Leistungen', 'typ' => 'L', 'table' => 'vs_leistung', 'idCol' => 'leistung_id', 'tp' => false, 'tp_kurz' => false, 'filter' => null],
        'medikament'         => ['label' => 'Medikamente (angewendet)', 'typ' => 'M', 'table' => 'vs_medikament', 'idCol' => 'medikament_id', 'tp' => true, 'tp_kurz' => true, 'filter' => "verfuegbar = '1' AND bezeichnung IS NOT NULL AND btrim(bezeichnung) <> ''"],
        'abgabe'             => ['label' => 'Medikamente (Abgabe)', 'typ' => 'A', 'table' => 'vs_medikament', 'idCol' => 'medikament_id', 'tp' => true, 'tp_kurz' => true, 'filter' => "verfuegbar = '1' AND bezeichnung IS NOT NULL AND btrim(bezeichnung) <> ''"],
        'impfung'            => ['label' => 'Impfungen', 'typ' => 'I', 'table' => 'vs_impfung', 'idCol' => 'impfung_id', 'tp' => false, 'tp_kurz' => false, 'filter' => "verfuegbar = '1' AND bezeichnung IS NOT NULL AND btrim(bezeichnung) <> ''"],
        'futter'             => ['label' => 'Futter', 'typ' => 'F', 'table' => 'vs_futter', 'idCol' => 'futter_id', 'tp' => true, 'tp_kurz' => false, 'filter' => "verfuegbar = '1'"],
        'fremdleistung'      => ['label' => 'Fremdleistungen', 'typ' => 'R', 'table' => 'vs_fremdleistung', 'idCol' => 'fremdleistung_id', 'tp' => false, 'tp_kurz' => false, 'filter' => null],
        'verbrauchsmaterial' => ['label' => 'Verbrauchsmaterial', 'typ' => 'V', 'table' => 'vs_verbrauchsmaterial', 'idCol' => 'verbrauchsmaterial_id', 'tp' => false, 'tp_kurz' => false, 'filter' => null],
        'waren'              => ['label' => 'Waren', 'typ' => 'W', 'table' => 'vs_waren', 'idCol' => 'waren_id', 'tp' => false, 'tp_kurz' => false, 'filter' => null],
    ];
}

// Kurzbezeichnung -> Kategorie-Key, fuer die Anzeige des typ-Buchstabens
// in der Positionsliste und die Aufloesung des Kurz-Schnelleingabe-Felds
// (analyze_standard_kurz() in standardbehandlung-api.php).
function standard_typ_label($typ)
{
    $labels = ['L' => 'Leistung', 'M' => 'Medikament', 'A' => 'Med. Abgabe', 'I' => 'Impfung', 'F' => 'Futter', 'R' => 'Fremdleistung', 'V' => 'Verbrauchsmaterial', 'W' => 'Ware'];
    return $labels[$typ] ?? $typ;
}
