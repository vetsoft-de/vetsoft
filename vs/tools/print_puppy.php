 <?php
/*
 *      print_puppy.php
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






// include Dateien
include_once "../vs_lib/bs_visual_objects.php";
//include_once "../vs_lib/vs_db_visual_objects.php";
//include_once "../vs_lib/bs_form_objects.php";

//Login Formular (zum Wiedereinloggen nach Ablauf des SESSION_COOKIES
include_once "../home/login_function.php";
include_once "../vs_office_inc/config.inc.php";

//$_GET und $_POST entpacken
extract($_REQUEST, EXTR_PREFIX_ALL|EXTR_REFS, 'vso');
if (function_exists('vs_request_ids_normalisieren')) { vs_request_ids_normalisieren(); }
//office_login($db);
$b = new bs_page_begin("PUPPY - Welpenwachstumskurve", "../vs_office_inc/", "../vs_office_inc/head.inc", "../vs_office_inc/body.inc");
$b->write();
$praxis = absender; //config.inc.php
$t=new bs_table("seite",4,1);
$t->add(2,1,new bs_text("<h4>Gewichtsentwicklung von  $vso_name</h4>"));
$t->add(1,1,new bs_text("<h3>$praxis</h3>"));
$t->add(3,1, new bs_img("puppy","puppy.php?besname=$vso_besname&name=$vso_name&geburtstag=$vso_geburtstag&rasse=$vso_rasse&gewicht=$vso_gewicht&endgewicht=$vso_endgewicht"));	

	
// liest den Inhalt einer Datei in einen String
$filename = "puppy.txt";
$handle = fopen ($filename, "r");
$content = fread ($handle, filesize ($filename));
fclose ($handle);	
	
$t->add(4,1,new bs_text("<br><br><b>".$content."</b>"));
	

$t->write();	
	
$e = new bs_page_end("../vs_office_inc/", "../vs_office_inc/foot.inc");
$e->write();	
	
?>
