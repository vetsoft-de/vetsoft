<?php
/*
 *      roe_worklist.php
 *      
 *      Copyright (C)  2005 - 2012 © Dr. Norbert Klumpp
 *      
 *      Copyright (C)  2013 - 2015 © Vetsoft Office Projekt <http://www.http://www.vetsoft.de/>
 *                     Dirk Walter (DW),
 *                     Klaus Munsteiner (KM), 
 *                     Markus Angeli (MA),
 * 					   Eric Walter (EW)
 *      
 *      This program is free software; you can redistribute it and/or modify
 *      it under the terms of the GNU General Public License as published by
 *      the Free Software Foundation; either version 2 of the License, or
 *      (at your option) any later version.
 *      
 *      This program is distributed in the hope that it will be useful,
 *      but WITHOUT ANY WARRANTY; without even the implied warranty of
 *      MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *      GNU General Public License for more details.
 *      
 *      You should have received a copy of the GNU General Public License
 *      along with this program; if not, write to the Free Software
 *      Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston,
 *      MA 02110-1301, USA.
 */

// include Dateien
include_once "../vs_lib/bs_visual_objects.php";
include_once "../vs_lib/vs_db_visual_objects.php";
include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/bs_form_objects.php";


include_once "../vs_office_inc/config.inc.php";

//Verzeichnis für GDT Dateien
// Altwert "../../vsdata/gdt/" zeigt (von vs/kartei/ aus) ein Verzeichnis zu hoch
define("gdtdir", is_dir(__DIR__ . "/../vsdata") ? __DIR__ . "/../vsdata/gdt/" : "../../vsdata/gdt/");

//$_GET und $_POST entpacken
extract($_REQUEST, EXTR_PREFIX_ALL|EXTR_REFS, 'vso');
if (function_exists('vs_request_ids_normalisieren')) { vs_request_ids_normalisieren(); }

// Feldkennungen sollen nur erzeugt werden, wenn Eintrag in Working List erfolgt, also auch besitzer_id und patient_id 
// übergeben werden,ansonsten Fehlermeldung beim Löschen aus Working List.

function make_gdt_satz_obj_art($besitzer_id,$patient_id,$roentgen_id,$bezeichnung) {
//	if (isset($vso_besitzer_id) && isset($vso_patient_id))	{

//	if (!isset($vso_roentgen_id))	{$vso_roentgen_id='';}
//	if (!isset($vso_bezeichnung))	{$vso_bezeichnung='';}	

	//auf jeden Fall die Datenbankverbindung
	$db = new vs_db();
	$db->connect();

	$db->query_params("SELECT vorname,name FROM vs_besitzer where besitzer_id = $1", [(string)$besitzer_id]);
	$row_b=$db->fetch_row();
	$besitzer_vorname=$row_b[0];
	$besitzer_name=$row_b[1];
	//$db->free_result();	

	$db->query_params("SELECT tierart,geburtstag,geschlecht,name FROM vs_patient where patient_id = $1", [(string)$patient_id]);
	$row_p=$db->fetch_row();
	$patient_tierart=$row_p[0];
	$patient_geburtstag=$row_p[1];
	$patient_geschlecht=$row_p[2];
	$patient_name=$row_p[3];
	$db->free_result();	

	//Satzidentifikation
	//Satzlaenge
	//1. Obj_Kopfdaten
	//2. Obj_Patient
	//3. Obj_Anforderung
	//4. Obj_ArztIdent
	//Satzende

	//Feldkennungen Ident,Objekt_Art,vetsoft Tabelle,Spalte
	define('f_satzident', array('8000','','',''));
	define('f_satzende', array('8001','','',''));
	define('f_objektident', array('8002','','',''));
	define('f_objektende', array('8003','','',''));
	define('f_satzlange', array('8004','','',''));

	define('f_empfaenger_id', array('8315','Kopfdaten','','MEDISTORE2000'));
	define('f_sender_id', array('8316','Kopfdaten','','MINE_HIS'));
	define('f_gdt_version', array('9218','Kopfdaten','','3.0'));
	
	define('f_patientennr', array('3000','Patient','',$patient_id));
	define('f_patient_name', array('3101','Patient','',$besitzer_name));	// Hier wird der Name für den Patientenbesitzernamen verwendet
	define('f_patient_vorname', array('3102','Patient','',$patient_name));	// Hier wird der Vorname für den Patientennamen verwendet
	define('f_patient_geburtsdatum', array('3103','Patient','',$patient_geburtstag));
	define('f_patient_geschlecht', array('3110','Patient','',$patient_geschlecht));
	define('f_patient_tierart', array('3199','Patient','',$patient_tierart));

	define('f_dicom', array('8402','Anforderung','','DIGITALXRAYUNIT1'));	//8401 konnte nicht gefunden werden
	define('f_test_nr', array('8410','Anforderung','',$roentgen_id));
	define('f_test_bezeichnung', array('8411','Anforderung','',$bezeichnung));

	define('f_feldkennungen', array(f_satzident,f_satzende,f_objektident,f_objektident,f_objektende,f_satzlange,f_empfaenger_id,f_sender_id,f_gdt_version,f_patientennr,f_patient_name,f_patient_vorname,f_patient_geburtsdatum,f_patient_geschlecht,f_patient_tierart,f_dicom,f_test_nr,f_test_bezeichnung));

	//Objektarten 
	define('f_gdt_satz_obj_art',array('Kopfdaten','Patient','Anforderung','Arztidentifikation'));

	$gdt_satz_art_tabelle = f_gdt_satz_obj_art;
	return $gdt_satz_art_tabelle;
//	}
}

class gdt_obj_feld {

var $length;
var $feld_ident;
var $feld;
var $feld_end;

function __construct($f_ident,$f_value) {
	$f_zahl=3+2+4+(strlen($f_value));					// 3 für Länge, 4 für feld ident, 2 für CRLF line break
	$this->length=sprintf('%03d', $f_zahl);
	$this->feld_ident=$f_ident;
	$this->feld=$f_value;
	$this->feld_end=chr(13) . chr(10);			// CR LF ASCII DEC 13 und DEC 10
}

function make_obj_feld_str() {
	$feld_string='';
	foreach ($this as $value) {
           $feld_string = $feld_string . $value;
       }
	return $feld_string;
}
}

class gdt_obj {

var $gdt_obj_head;	// 8002	
var $gdt_obj_body = array();	// array of gdt_feld_obj
var $gdt_obj_end;	// 8003

//$gdt_obj_art ist Objektart wie Kopfdaten, Patient,....
function __construct($gdt_obj_art) {
	$this->gdt_obj_head = new gdt_obj_feld('8002','Obj_' . $gdt_obj_art);
// for schleife array f_feldkennungen durchlaufen lassen um ob_art felder zusammen zu stellen
	$i=0;
	foreach (f_feldkennungen as $value) {
		if ($value[1]==$gdt_obj_art)	{
		$this->gdt_obj_body[$i] = new gdt_obj_feld($value[0],$value[3]);
		$i++;
		}
	}
	$this->gdt_obj_end = new gdt_obj_feld('8003','Obj_' . $gdt_obj_art . '_Ende');
}

public function make_gdt_obj_str() {
	$gdt_obj_str = '';
	foreach ($this as $value) {
		if (is_array($value)) {
			foreach ($value as $value_feld)	{
			$gdt_obj_str = $gdt_obj_str . $value_feld->make_obj_feld_str();
			}
		}
		else	{
			$gdt_obj_str = $gdt_obj_str . $value->make_obj_feld_str();		
		}
		
    }
	return $gdt_obj_str;
}

}


class gdt_satz {
	var $gdt_satz_art;	// 8000 Bsp 6302 für Auftrag
//	var $gdt_satz_length;	// 8004 Länge in bytes
	var $gdt_satz_obj = array();	// array of gdt_obj
	var $gdt_satz_end;	// 8001

	function __construct($satzart,$gdt_satz_art_tabelle) {				
	    $this->gdt_satz_art = new gdt_obj_feld(f_satzident(array(0)),$satzart);

// Hier fehlt noch Objekt für Satzlänge
// Es werden auch noch Leerobjekte erzeugt, muss evtl noch mit if Anweisungen verhindert werden

	$i=0;
		foreach ($gdt_satz_art_tabelle as $value_art) {
		$this->gdt_satz_obj[$i] = new gdt_obj($value_art);
		$i++;
		}	
		$this->gdt_satz_end = new gdt_obj_feld(f_satzende(array(0)),$satzart);
	}
	
public function make_gdt_satz_str() {
	$gdt_satz_str = '';
	foreach ($this as $value) {
		if (is_array($value)) {
			foreach ($value as $value_object)
			$gdt_satz_str = $gdt_satz_str . $value_object->make_gdt_obj_str();
		}
		else	{
			$gdt_satz_str = $gdt_satz_str . $value->make_obj_feld_str();		
		}
	}
	return $gdt_satz_str;
}
}

?>
