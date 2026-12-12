 <?php
/*
 *      besitzer_info.php
 *      
 *      Copyright (C)  2005 - 2012 © Dr. Norbert Klumpp
 *      
 *      Copyright (C)  2013 - 2015 © Vetsoft Office Projekt <http://www.http://www.vetsoft.de/>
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

//2015-02-26 Klaus Munsteiner: Neues Design Version 1.8


// include Dateien
include_once "../vs_lib/bs_visual_objects.php";
include_once "../vs_lib/vs_db_visual_objects.php";
include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/bs_form_objects.php";

include_once "../vs_office_inc/config.inc.php";

//Login Formular (zum Wiedereinloggen nach Ablauf des SESSION_COOKIES
include_once "../home/login_function.php";


//auf jeden Fall die Datenbankverbindung
$db = new vs_db();
$db->connect();

function b2text($b)
	{
	if ($b == 0)
		return "nein";
		
	else
		return "ja";
	}

office_login($db);

//$_GET und $_POST entpacken
extract($_REQUEST, EXTR_PREFIX_ALL | EXTR_REFS, 'vso');
if (function_exists('vs_request_ids_normalisieren')) { vs_request_ids_normalisieren(); }


//++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++	
$b = new bs_page_begin("Besitzerinfo", "../vs_office_inc/", "../vs_office_inc/head_kartei.inc", "../vs_office_inc/body.inc");
$b->write();
//2026-07-08 DW: Kategorien (gruppe1-5), Zahlungsverhalten (zahl_typ/standard_zahlweise/rechnungnach/zahlfrist/maxoffen) und Telefax entfernt
$db->query_params("Select telefon_1,telefon_2,telefon_mobil,mail,www," .
			"faktor,rabatt,impferinnerung," .
			"erstbesuch,letzterbesuch,konto,blz,einzug,messagetext,offen," .
			"rechnungoffen,lebenspartner,memo " .
			" from  vs_besitzer where besitzer_id=$1", array($vso_besitzer_id));
$bes_row = $db->fetch_row();
$db->free_result();
//Gesamtumsatz
$db->query_params("select sum(brutto) from vs_behandlung b,  vs_patient p where b.patient_id=p.patient_id and " . "p.besitzer_id=$1", array($vso_besitzer_id));
$row1 = $db->fetch_row();
$db->free_result();
//Zahl der Behandlungen
$db->query_params("select count(*) from vs_behandlung b,  vs_patient p where b.patient_id=p.patient_id and " . "p.besitzer_id=$1", array($vso_besitzer_id));
$row2 = $db->fetch_row();
$db->free_result();
//Umsatz/Behandlung
if ($row2[0] == 0)
	$upb = 0;
else
	$upb = round($row1[0] / $row2[0], 2);


$p_div = new bs_div("", "","","","bes_info");
$p_div->add(new bs_text("<b>" . "ANGABEN ZUM BESITZER</b><br><br>"));
$p_div->add(new bs_text("<b> Telefon 1: </b>"));
$p_div->add(new bs_text($bes_row[0] . "<br>"));
$p_div->add(new bs_text("<b> Telefon 2: </b>"));
$p_div->add(new bs_text($bes_row[1] . "<br>"));
$p_div->add(new bs_text("<b> mobil: </b>"));
$p_div->add(new bs_text($bes_row[2] . "<br>"));
$p_div->add(new bs_text("<b> mail: </b>"));
$p_div->add(new bs_text($bes_row[3] . "<br>"));
$p_div->add(new bs_text("<b> www: </b>"));
$p_div->add(new bs_text($bes_row[4] . "<br>"));
$p_div->add(new bs_text("<b> Erster Besuch: </b>"));
$p_div->add(new bs_text(d_db2dis($bes_row[8]) . "<br>"));
$p_div->add(new bs_text("<b> Letzter Besuch: </b>"));
$p_div->add(new bs_text(d_db2dis($bes_row[9]) . "<br>"));
$p_div->add(new bs_text("<b> Kontonummer: </b>"));
$p_div->add(new bs_text($bes_row[10] . "<br>"));
$p_div->add(new bs_text("<b> BLZ: </b>"));
$p_div->add(new bs_text($bes_row[11] . "<br>"));
$p_div->add(new bs_text("<b> Einzugserm&auml;chtigung: </b>"));
$p_div->add(new bs_text(b2text($bes_row[12]) . "<br>"));
$p_div->add(new bs_text("<b> Lebenspartner: </b>"));
$p_div->add(new bs_text($bes_row[16] . "<br><br>"));

//Steuerzeichen fueZeilenumbruch durch <br> ersetzen
$bes_row[17] = str_replace("\n", "<br>", $bes_row[17]);
$bes_row[17] = str_replace("\r", "", $bes_row[17]);

$p_div->add(new bs_text("<b> Memo</b><br>"));
$p_div->add(new bs_text($bes_row[17] . "<br><br>"));

$p_div->add(new bs_text(" <nl>"));
$p_div->add(new bs_text(" <br> <br><b>" . "STATISTIK </b><br><br>"));
$p_div->add(new bs_text("<b>" . "Gesamtumsatz : </b>"));
$p_div->add(new bs_text($row1[0] = ptc($row1[0]) . currency_string . "<br>"));
$p_div->add(new bs_text("<b>" . "Zahl der Behandlungen : </b>"));
$p_div->add(new bs_text($row2[0] = ptc($row2[0]) . "<br>"));
$p_div->add(new bs_text("<b>" . "Umsatz/Behandlung : </b>"));
$p_div->add(new bs_text($upb = ptc($upb) . " " . currency_string . "<br>"));



$p_div->write();
$e = new bs_page_end("../vs_office_inc/", "../vs_office_inc/foot_kartei.inc");
$e->write();

//______________________________________________________________________________________________________

$db->free_result();
$db->close();

?> 
