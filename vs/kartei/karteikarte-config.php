<?php
/*
 *      karteikarte-config.php
 *      Feldkonfiguration fuer die Seite Karteikarte
 *      (karteikarte.php / karteikarte-api.php).
 *
 *      Ausbaustand: Behandlungen (voll editierbar inkl. Loeschen/Kopieren,
 *      aber bewusst nur die "Stammdaten" der Behandlung selbst -
 *      Diagnose/Text/Termine/Gewicht; NICHT die Abrechnungsfelder
 *      rechnung_id/netto/brutto/offen/bezahlt/betragmwst/epreis/apotheke,
 *      die von Leistungen/Rechnung gepflegt werden, siehe behandlung_summe()
 *      in position_functions.php), Dokumente und Roentgen (beide voll
 *      editierbar inkl. Datei-Upload und Mail-Merge/Worklist-Anbindung -
 *      siehe karteikarte-api.php-Kommentar fuer Details), sowie
 *      Leistungen (voll editierbar, aber bewusst nur der manuelle
 *      Eintragspfad aus position_functions.php::neue_behposition() -
 *      NICHT die Katalog-Picker/Freitext-Analyse-Seiteneffekte fuer
 *      Medikamente/Impfungen/Futter/Verbrauchsmaterial/Waren aus dem
 *      Original-Katalog-Dialog; die eigentliche Lagerbestandsfuehrung
 *      (Zugang/Abgang-Bilanz fuer Medikamente/Impfungen) ist als eigene
 *      Seite unter tools/lagerbestand.php nachgebaut, nicht Teil der
 *      Karteikarte selbst), sowie Labor (voll editierbar, aber bewusst nur
 *      die manuelle Werteingabe aus labus_functions.php::neue_laborus() -
 *      die scil-vIP-Geraeteanbindung sowie die Vet-ABC-/Reflovet-
 *      Schnelleingabe sind ebenfalls nachgebaut (siehe karteikarte-api.php,
 *      Module "scilvip"/"geraet_labor"); NICHT der LDT-Import (ldt.php),
 *      das bleibt der klassischen Ansicht vorbehalten).
 */

function behandlung_fields()
{
    return [
        'datum'          => ['label' => 'Datum', 'type' => 'date', 'required' => true],
        'diagnose'       => ['label' => 'Diagnose', 'type' => 'text', 'maxlength' => 80],
        'tierarzt'       => ['label' => 'Tierarzt', 'type' => 'select', 'options' => 'tierarzt'],
        'wiederbestellt' => ['label' => 'Kontrolltermin', 'type' => 'date'],
        'pat_gewicht'    => ['label' => 'Gewicht (kg)', 'type' => 'float'],
        'abgeschlossen'  => ['label' => 'Abgeschlossen', 'type' => 'bool'],
        'text'           => ['label' => 'Text', 'type' => 'longtext'],
    ];
}

function behdoc_fields()
{
    return [
        'bezeichnung' => ['label' => 'Bezeichnung', 'type' => 'text', 'required' => true, 'maxlength' => 30],
        'memo'        => ['label' => 'Text', 'type' => 'longtext'],
    ];
}

// Erlaubte Datei-Endungen fuer den Dokumente-Upload (lowercase, ohne Punkt).
// Bewusst eine Positivliste statt der ungeprueften Originalendung aus dem
// Upload wie in der klassischen zeige_behdoc()/upload()-Kette - siehe
// Sicherheitshinweis in karteikarte-api.php.
function behdoc_allowed_extensions()
{
    return ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'odt', 'ods', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'mp3', 'mp4'];
}

// Dateiendungen, die inline im Browser angezeigt werden koennen (Bilder/PDF);
// alles andere wird nur als Download-Link angeboten.
function behdoc_previewable_extensions()
{
    return ['jpg', 'jpeg', 'png', 'gif', 'pdf'];
}

function roentgen_fields()
{
    return [
        'bezeichnung' => ['label' => 'Bezeichnung', 'type' => 'text', 'required' => true, 'maxlength' => 30],
        'nummer'      => ['label' => 'Nummer', 'type' => 'text', 'maxlength' => 20],
        'kv'          => ['label' => 'kV', 'type' => 'int'],
        'mas'         => ['label' => 'mAs', 'type' => 'float'],
        'format'      => ['label' => 'Format', 'type' => 'select', 'options' => 'format'],
        'raster'      => ['label' => 'Raster', 'type' => 'select', 'options' => 'raster'],
        'qualitaet'   => ['label' => 'Qualität', 'type' => 'select', 'options' => 'qualitaet'],
        'personen'    => ['label' => 'Anwesend', 'type' => 'text', 'maxlength' => 30],
        'memo'        => ['label' => 'Memo', 'type' => 'longtext'],
    ];
}

function roentgen_format_options()
{
    return ['13x18', '18x24', '24x30', '30x40', '30x45', 'digit'];
}

function roentgen_raster_options()
{
    return ['keines', 'Raster fix', 'Laufraster'];
}

function roentgen_qualitaet_options()
{
    return [
        ['value' => '1', 'label' => 'sehr gut'],
        ['value' => '2', 'label' => 'gut'],
        ['value' => '3', 'label' => 'befriedigend'],
        ['value' => '4', 'label' => 'ausreichend'],
        ['value' => '5', 'label' => 'mangelhaft'],
        ['value' => '6', 'label' => 'ungenügend'],
    ];
}

// Wie behdoc_allowed_extensions(), zusaetzlich .dcm (DICOM-Bilddateien,
// siehe zeige_behdoc()-Switch in doc_functions.php) - im Browser nicht
// darstellbar, aber als Download zulaessig.
function roentgen_allowed_extensions()
{
    return array_merge(behdoc_allowed_extensions(), ['dcm']);
}

// Manueller Eintragspfad wie position_functions.php::neue_behposition() -
// nur die 5 Arten, die dort direkt (ohne Stammdaten-Katalog/Lagerbestand)
// eintragbar sind.
//
// "faktor" (GOT-Gebuehrenordnung-Multiplikator) wurde hier urspruenglich
// bewusst NICHT gepflegt (nur relevant fuer katalogbasierte Leistungen,
// siehe die "all-confirm"-Schnellerfassung) - auf Nutzerwunsch (2026-07-23,
// "ganz wichtig") jetzt auch im manuellen Eintragspfad editierbar UND in der
// Positionsliste sichtbar/hervorgehoben, da der Faktor innerhalb einer
// Behandlung von Position zu Position variieren kann (z.B. Notdienst-
// Zuschlag nur auf eine einzelne Leistung). Gilt weiterhin nur bei
// typ='L' (berechne_position() in position_functions.php ignoriert den
// Faktor fuer alle anderen Arten ohnehin serverseitig).
function behposition_fields()
{
    return [
        'typ'             => ['label' => 'Art', 'type' => 'select', 'options' => 'typ', 'required' => true],
        'bezeichnung'     => ['label' => 'Bezeichnung', 'type' => 'text', 'required' => true, 'maxlength' => 180],
        'rechbezeichnung' => ['label' => 'Rechnungstext (optional)', 'type' => 'text', 'maxlength' => 180],
        'menge'           => ['label' => 'Menge', 'type' => 'float', 'required' => true],
        'einzelpreis'     => ['label' => 'Einzelpreis €', 'type' => 'float'],
        // Bewusst 'float' statt 'select': die Spalte ist numeric(5,2) und
        // liefert beim Lesen z.B. "19.00" zurueck - als reiner String-Select
        // wuerde das beim Bearbeiten nicht mehr zum Dropdown-Wert "19"
        // passen. Als Zahl behandelt bleibt der Vergleich unabhaengig von
        // Nachkommastellen-Formatierung korrekt.
        'mwst'            => ['label' => 'MwSt %', 'type' => 'float'],
        'epreis'          => ['label' => 'Einkaufspreis € (gesamt)', 'type' => 'float'],
        'faktor'          => ['label' => 'GOT-Faktor', 'type' => 'float'],
    ];
}

// Vollstaendige Liste aller in vs_behposition.typ tatsaechlich vorkommenden
// Werte (1:1 aus der Anzeige-Listbox in position_functions.php::
// zeige_behposition(), Zweig "gesperrt" - dort IMMER als 'disabled'
// gerendert, egal ob schon abgerechnet: das Original erlaubt an keiner
// Stelle, den Typ einer bestehenden Position nachtraeglich zu aendern
// ("wegen Bilanz", siehe Kommentar dort). M/A/I (Medikament/Medikament zur
// Abgabe/Impfung) koennen nur ueber den Katalog-Dialog entstehen, siehe
// Kopfkommentar dieser Datei - werden hier trotzdem mitgeliefert, damit eine
// bereits bestehende Position mit einem dieser Typen beim Bearbeiten
// weiterhin korrekt angezeigt wird (siehe karteikarte.php,
// editBehposition() deaktiviert das Auswahlfeld zusaetzlich analog zum
// Original).
function behposition_typ_options()
{
    return [
        ['value' => 'L', 'label' => 'Leistung'],
        ['value' => 'A', 'label' => 'Medikament (Abgabe)'],
        ['value' => 'M', 'label' => 'Medikament'],
        ['value' => 'I', 'label' => 'Impfung'],
        ['value' => 'F', 'label' => 'Futter'],
        ['value' => 'R', 'label' => 'Fremdleistung'],
        ['value' => 'V', 'label' => 'Verbrauchsmaterial'],
        ['value' => 'W', 'label' => 'Waren'],
    ];
}

// Teilmenge, die beim manuellen NEU-Anlegen einer Position waehlbar ist -
// 1:1 aus position_functions.php::neue_behposition() (M/A/I fehlen dort
// bewusst, siehe Kommentar oben).
function behposition_typ_options_neu()
{
    return array_values(array_filter(behposition_typ_options(), fn($o) => in_array($o['value'], ['L', 'F', 'R', 'V', 'W'], true)));
}

// MwSt-Saetze kommen aus den App-weiten Konstanten A (Regelsatz)/B (erm.
// Satz, z.B. Futter), definiert in config.inc.php aus vs_config.
function behposition_mwst_options()
{
    return [
        ['value' => (float)A, 'label' => A . ' %'],
        ['value' => (float)B, 'label' => B . ' %'],
    ];
}

// bezeichnung/einheit/bewertung sind serverseitig aus dem gewaehlten
// laborwert_id + der Tierart abgeleitet (siehe labor_before_save() in
// labus_functions.php, hier parametrisiert statt roh interpoliert neu
// gebaut), deshalb hier keine eigenen Formularfelder.
function laborus_fields()
{
    return [
        'datum'        => ['label' => 'Datum', 'type' => 'date', 'required' => true],
        // 'int' statt 'select': laborwert_id ist eine echte Ganzzahl-Spalte
        // (kein Formatierungs-Mismatch wie bei behposition.mwst moeglich),
        // das Dropdown im Frontend nutzt die separate laborwert-Lookup-Liste.
        'laborwert_id' => ['label' => 'Laborwert', 'type' => 'int', 'required' => true],
        'ergebnistext' => ['label' => 'Text', 'type' => 'text', 'maxlength' => 70],
        'wert'         => ['label' => 'Wert', 'type' => 'float'],
        'labor'        => ['label' => 'Labor', 'type' => 'select', 'options' => 'labor'],
        'bemerkung'    => ['label' => 'Bemerkung', 'type' => 'longtext'],
    ];
}
