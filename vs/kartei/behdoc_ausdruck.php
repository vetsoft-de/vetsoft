<?php
/*
 *      rech_ausdruck.php
 *      
 *      Copyright (C)  2005 - 2012 © Dr. Norbert Klumpp
 *      
 *      Copyright (C)  2013 - 2016 © Vetsoft Office Projekt <http://www.http://www.vetsoft.de/>
 *                     Dirk Walter (DW),
 *                     Klaus Munsteiner (KM), 
 *                     Markus Angeli (MA)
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

//2015-12-07 Klaus Munsteiner: DATEI ---> Rechnungsdruck fuer Praxis mit Apotheke
//                             config.inc.php ---> define("aag","0");


//2015-03-18 Klaus Munsteiner: Schriftformatierung geaendert

//2015-03-21 Klaus Munsteiner: NEU Die einzelnen Teilzahlungsbetraege mit Datum aufschluesseln

//2015-11-19 Klaus Munsteiner: NEU Die einzelnen Rechnungspositionen von Netto auf Brutto umgestellt.
//           Die Umsatzsteuer wird jeweils aus Brutto-Gesamt errechnet.

//2015-12-05 Klaus Munsteiner: NEU Fuer die einzelnen Rechnungspositionen koennen Netto oder Brutto gewaehlt werden.
//           config.inc.php: define ("rech_pos_brutto", "1"); //(1 = brutto; 0 = netto) 
//           Die Umsatzsteuer und Netto gesamt wird jeweils aus Brutto-Gesamt errechnet.

//2016-01-03 Klaus Munsteiner: Code jetzt weitgehend identisch mit rech_ausdruck_aag.php
//           Variablen NEU, damit es uebersichtlicher wird und beide Rechnungsdrucke gleich sind.




include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_office_inc/config.inc.php";
include_once "../vs_lib/bs_form_objects.php";
include_once "../home/login_function.php";

require_once "../vendor/autoload.php";
//require_once("../tcpdf/config/lang/ger.php");

//wichtig: keine Leerzeichen vor dem php Tag und keine nach dem Ende!!!!!!!
//sonst streikt fpdf
//WICHTIG: Alle Skripte, die fpdf/tcpdf benutzen muessen so enkodiert sein wie das System
//Bei den anderen Skripten ist dies nicht von Bedeutung!!!!

// KM Bugfix 2013-09-10: rech_ausdruck.php ist Vorlage fuer 
// m_1_ausdruck.php, m_2_ausdruck.php, m_3_ausdruck.php, beh_quittung.php, behbez_quittung.php

// KM Bugfix 2013-08-30: Formatierung ueberarbeitet

//$_GET und $_POST entpacken

extract($_REQUEST, EXTR_PREFIX_ALL | EXTR_REFS, 'vso');
if (function_exists('vs_request_ids_normalisieren')) { vs_request_ids_normalisieren(); }

$db = new vs_db();
$db->connect();

//2026-08-02 DW: bislang komplett ungeschuetzt - Dokument war per blosser
//behdoc_id fuer jeden ohne Login abrufbar.
office_login($db);

//2016-01-05 KM: geaendert -- function ---> public function

class rechnungsdruck extends TCPDF
	{
	//Page header
	public function Header()
		{
		//Nothing to do
		}
	
	//Page footer
	public function Footer()
		{
		// Position at 15 mm from bottom
		$this->SetY(-15);
		// Set font
		$this->SetFont('FreeSans', 'I', 7);
		//Page number
		$this->Cell(0, 10, 'Seite ' . $this->getAliasNumPage() . '/' . $this->getAliasNbPages(), 0, false, 'C', 0, '', 0, false, 'T', 'M');
		}
	}

	if ((!isset($vso_besitzer_id)) or (!isset($vso_patient_id)) or (!isset($vso_behandlung_id)) or ($vso_behandlung_id=="")) 
	{
		unset($vso_behandlung_id);
	}
	else
	{ 

	$db->query_params("SELECT d.behdoc_id,d.bezeichnung,d.memo,d.filename,
        to_char((to_jsonb(d)->>'bericht_datum')::date, 'DD.MM.YYYY')
        FROM vs_behdoc d JOIN vs_patient p USING (patient_id)
        WHERE d.behdoc_id=$1 AND d.behandlung_id=$2 AND d.patient_id=$3 AND p.besitzer_id=$4",
        [$vso_behdoc_id, $vso_behandlung_id, $vso_patient_id, $vso_besitzer_id]);
  
  $behdoc_text=$db->fetch_row();  
  $n=$db->num_rows();            
  if (!$behdoc_text) { http_response_code(404); exit; }
  $berichtDatum = $behdoc_text[4];
  $behdoc_id=$behdoc_text[0];

		$db->query_params("Select name,vorname,anrede,briefanrede,titel,strasse,plz,wohnort from vs_besitzer where besitzer_id=$1", array($vso_besitzer_id));
		$bes_row=$db->fetch_row();
		//2015-01-25 KM: Fehler Undefined property: vs_db::$free_result 
		//$db->free_result;
		$db->free_result();
		
		$db->query_params("Select name,rasse,tierart,farbe,geburtstag,geschlecht,id from vs_patient where patient_id=$1", array($vso_patient_id));
		$pat_row=$db->fetch_row();
		//2015-01-25 KM: Fehler Undefined property: vs_db::$free_result 
		//$db->free_result;
		$db->free_result();
		
		$db->query_params("Select datum,diagnose,text,brutto,netto,bezahlt from vs_behandlung where behandlung_id=$1", array($vso_behandlung_id));
		$beh_row=$db->fetch_row();
		//2015-01-25 KM: Fehler Undefined property: vs_db::$free_result 
		//$db->free_result;
		$db->free_result();
		
//		$db->query("Select bezeichnung,typ,text,datapath from vs_mustertext where mustertext_id=".$vso_mustertext_id);
//		$mustertext_row=$db->fetch_row();
//		//2015-01-25 KM: Fehler Undefined property: vs_db::$free_result 
//		//$db->free_result;
//		$db->free_result();
		//Besitzer
		$mtext = $behdoc_text[2];
		// Reine Textnotizen (ohne HTML-Tags) sonst ohne Zeilenumbrueche im PDF
		if ($mtext !== null && $mtext === strip_tags($mtext)) {
			$mtext = nl2br(htmlspecialchars($mtext, ENT_QUOTES, 'UTF-8'));
		}
/*		$mtext = str_replace ("{BESNAME}",$bes_row[0],$mtext);
		$mtext = str_replace ("{BESVORNAME}",$bes_row[1],$mtext);
		$mtext = str_replace ("{BESANREDE}",$bes_row[2],$mtext);
		$mtext = str_replace ("{BESBRIEFANREDE}",$bes_row[3],$mtext);
		$mtext = str_replace ("{BESTITEL}",$bes_row[4],$mtext);
		$mtext = str_replace ("{BESSTRASSE}",$bes_row[5],$mtext);
		$mtext = str_replace ("{BESPLZ}",$bes_row[6],$mtext);
		$mtext = str_replace ("{BESORT}",$bes_row[7],$mtext);
		//Patient
//		If ($pat_row[7] == "1") $pat_row[7] = "kastriert" else $pat_row[7] = "";
		$mtext = str_replace ("{PATNAME}",$pat_row[0],$mtext);
		$mtext = str_replace ("{PATRASSE}",$pat_row[1],$mtext);
		$mtext = str_replace ("{PATTIERART}",$pat_row[2],$mtext);
		$mtext = str_replace ("{PATFARBE}",$pat_row[3],$mtext);
		$mtext = str_replace ("{PATGEBURTSTAG}",$pat_row[4],$mtext);
		$mtext = str_replace ("{PATGESCHLECHT}",$pat_row[5],$mtext);
		$mtext = str_replace ("{PATID}",$pat_row[6],$mtext);
		
		//Behandlung
		$mtext = str_replace ("{BEHDATUM}",$beh_row[0],$mtext);
		$mtext = str_replace ("{BEHDIAGNOSE}",$beh_row[1],$mtext);
		$mtext = str_replace ("{BEHTEXT}",$beh_row[2],$mtext);
		$mtext = str_replace ("{BEHBRUTTO}",$beh_row[3]=ptc($beh_row[3]),$mtext);
		$mtext = str_replace ("{BEHNETTO}",$beh_row[4]=ptc($beh_row[4]),$mtext);
		$mtext = str_replace ("{BEHBEZAHLT}",$beh_row[5]=ptc($beh_row[5]),$mtext);
		//Heute
		$mtext = str_replace ("{HEUTE}",today(),$mtext);
		//Datenpfad (Bilddateien,etc)
		$mtext = str_replace ("{PATH}",$mustertext_row[3],$mtext);
		//echo $mtext;		      <head>".vs_ie_mail_css."</head> 
// Anzeige in HTML-Fenster
//		echo "<html><head>".vs_ie_print_css."</head><body>$mtext</body><html>"; 

*/

$db->free_result();
//$db->close();


// Ausgabe über PDF-Dokument

//$db = new vs_db();
//$db->connect();


//--------------Start Document------------------------------------------

// create new PDF document
$behdoc_druck = new rechnungsdruck(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

// set document information
$behdoc_druck->SetCreator(PDF_CREATOR);
$behdoc_druck->SetAuthor('Vetsoft');
$behdoc_druck->SetTitle('VS-Office Dokument zur Behandlung');
$behdoc_druck->SetSubject('VS-Office Dokument');
$behdoc_druck->SetKeywords('Behandlungsdokument');

// remove default header
$behdoc_druck->setPrintHeader(false);

// set default header data
$behdoc_druck->SetHeaderData(PDF_HEADER_LOGO, PDF_HEADER_LOGO_WIDTH, PDF_HEADER_TITLE, PDF_HEADER_STRING);

// set header and footer fonts
$behdoc_druck->setHeaderFont(Array(
	PDF_FONT_NAME_MAIN,
	'',
	PDF_FONT_SIZE_MAIN
));
$behdoc_druck->setFooterFont(Array(
	PDF_FONT_NAME_DATA,
	'',
	PDF_FONT_SIZE_DATA
));

// set default monospaced font
$behdoc_druck->SetDefaultMonospacedFont(PDF_FONT_MONOSPACED);

//set margins
$behdoc_druck->SetMargins(PDF_MARGIN_LEFT, PDF_MARGIN_TOP, PDF_MARGIN_RIGHT);
$behdoc_druck->SetHeaderMargin(PDF_MARGIN_HEADER);
$behdoc_druck->SetFooterMargin(PDF_MARGIN_FOOTER);

//set auto page breaks
//$behdoc_druck->SetAutoPageBreak(TRUE, PDF_MARGIN_BOTTOM);

//set image scale factor
$behdoc_druck->setImageScale(PDF_IMAGE_SCALE_RATIO);

//set some language-dependent strings
if (!isset($l)) { $l = array(); }
$behdoc_druck->setLanguageArray($l);

// set font
$behdoc_druck->SetFont('freesans', '', 10);


$behdoc_druck->getAliasNbPages();
$behdoc_druck->AddPage();


	///Logo, Titel alles weglassen
	if (logo != "")
		{
		//Logo
		$info = new SplFileInfo(logo);		// 15-04-2018 MA: SVG Dateien für Logo verwendbar
		IF ($info->getExtension()=='svg')	{
			$behdoc_druck->ImageSVG(logo, logo_left, logo_top, logo_width, logo_height);
		}
		ELSEIF ($info->getExtension()=='jpg')	{
			$behdoc_druck->Image(logo, logo_left, logo_top, logo_width, logo_height);
		}
//		$behdoc_druck->Image(logo, logo_left, logo_top, logo_width, logo_height);
		$behdoc_druck->SetFont('FreeSans', 'B', 18);
		//1.und 2. Zeile
		$behdoc_druck->Sety(first_lines_top);
		$behdoc_druck->Setx(first_lines_left);
		$behdoc_druck->cell(40, 10, zeile1, 0, 1);
		$behdoc_druck->SetFont('FreeSans', 'B', 14);
		$behdoc_druck->Setx(first_lines_left);
		$behdoc_druck->cell(40, 0, zeile2, 0, 1);
		
		}
	else
		{
		$behdoc_druck->Sety(first_lines_top);
		$behdoc_druck->Setx(first_lines_left);
		$behdoc_druck->cell(40, 10, zeile1, 0, 1);
		$behdoc_druck->SetFont('FreeSans', 'B', 14);
		$behdoc_druck->Setx(first_lines_left);
		$behdoc_druck->cell(40, 10, zeile2, 0, 1);
		}
	
	$behdoc_druck->setx(rand_links);
	$behdoc_druck->line($behdoc_druck->getx(), $behdoc_druck->gety() + 1, $behdoc_druck->getx() + 175, $behdoc_druck->gety() + 1);
	
	// Praxisdaten oben rechts
	$behdoc_druck->SetFont('FreeSans', '', 12, 'true');
	$behdoc_druck->Setxy(rand_links + 100, 31);
	$behdoc_druck->cell(40, 5, zeile3, 0, 3);
	$behdoc_druck->cell(40, 5, zeile4, 0, 3);
	$behdoc_druck->cell(40, 5, zeile5, 0, 3);
	$behdoc_druck->cell(40, 5, zeile6, 0, 3);
	$behdoc_druck->cell(40, 5, zeile7, 0, 3);
	// KM 2013-08-31: IBAN und BIC eingefuegt, ACHTUNG die folgenden Zeilennummern haben sich geaendert!
	$behdoc_druck->cell(40, 5, zeile8, 0, 3);
	$behdoc_druck->cell(40, 5, zeile9, 0, 3);
	$behdoc_druck->cell(40, 5, zeile10, 0, 3);
	// KM Bugfix 2013-07-29: UmsStID eingefuegt, fehlte in der Rechnung
	$behdoc_druck->cell(40, 5, zeile11, 0, 3);
	
	//Umschlagfenster
	$behdoc_druck->SetFont('FreeSans', 'U', 6);
	$behdoc_druck->Setxy(rand_links, 43);
	$behdoc_druck->cell(60, 12, absender, 0, 3);
	$behdoc_druck->SetFont('FreeSans', '', 10);
	
//Adressfeld
//2016-01-03 KM: Variablen NEU, damit es uebersichtlicher wird und beide Rechnungsdrucke gleich sind.

//Besitzerdaten
$besitzer_id = $vso_besitzer_id;
$anrede      = $bes_row[2];
$briefanrede = $bes_row[3];
$titel       = $bes_row[4];
$vorname     = $bes_row[1];
$name        = $bes_row[0];
$strasse     = $bes_row[5];
$plz         = $bes_row[6];
$ort         = $bes_row[7];

// Ein Bericht enthält nur die im Editor freigegebenen Adressdaten.
if (!$berichtDatum) {
//Adresse Besitzer
$behdoc_druck->cell(60, 5, $anrede, 0, 3);
if ($titel != "")
	$titel = $titel . " ";
$behdoc_druck->SetFont('FreeSans', '', 10);
$behdoc_druck->cell(60, 5, $titel . $vorname . " " . $name, 0, 3);
$behdoc_druck->cell(60, 5, $strasse, 0, 3);
$behdoc_druck->cell(60, 5, $plz . " " . $ort, 0, 3);

//Datum
$behdoc_druck->SetFont('FreeSans', '', 10);
$behdoc_druck->setxy(rand_links + 135, 96);
$behdoc_druck->cell(40, 10, $beh_row[0], 0, 1, "R");

//2015-11-03 KM: Kunden-Nr. eingefuegt.
$behdoc_druck->Setxy(rand_links, 104);
$behdoc_druck->SetFont('FreeSans', 'B', 10);
$behdoc_druck->cell(190, 12, "Kunden-Nr. " . $besitzer_id, 0, 1);

$behdoc_druck->SetFont('FreeSans', '', 10);

}
else {
    $behdoc_druck->SetFont('FreeSans', '', 10);
    $behdoc_druck->Setxy(rand_links + 135, 82);
    $behdoc_druck->cell(40, 10, $berichtDatum, 0, 1, "R");
}
//Mustertex
$behdoc_druck->Setxy(rand_links, $berichtDatum ? 96 : 120);	// Y für Mustertext setzen
$behdoc_druck->SetFont('FreeSans','',10);
//$quittung->MultiCell(175,5,convert_html_to_text($mtext),"0","L");
$behdoc_druck->writeHTMLCell(175,5,'','',$mtext);

//2016-01-06 KM:
//reset pointer to the last page
$behdoc_druck->lastPage();

// ---------------------------------------------------------------------
//Close and output PDF document

//Dateiname=Rechnungnummer
//2016-01-02 KM: kein Pfad im Dateinamen
//$f_name =       "../../vsdata/rechnungen/".$r_rechnungnummer.".pdf";
$f_name = $berichtDatum ? "Bericht_".$behdoc_id.".pdf" : "Dokument_".$bes_row[0]."_".$pat_row[0]."_".$behdoc_text[1].".pdf";
ob_start();
$behdoc_druck->Output($f_name,'I');
ob_end_flush();

//----------------Ende des Dokumentes-----------------------------------
$db->free_result();

$db->close();
}
?>
