<?php
include_once "../vs_lib/bs_visual_objects.php";
include_once "../vs_lib/vs_db_objects.php";
include_once "../home/login_function.php";

// 2026-10: phpinfo() zeigt u.a. Umgebungsvariablen (API-Keys) - vorher ohne
// Anmeldung abrufbar, jetzt nur fuer Sysadmins.
$db = new vs_db();
$db->connect();
office_login($db);
if (!$is_sysadmin) {
	http_response_code(403);
	die('Nur fuer Sysadmins.');
}

function navliste()
{
  //Balken unten
  echo "<br><br>";
  $d= new bs_div( "", "", "", "", "", "phpinfo");
  $d->add(new bs_text("Home ->","../home/start.php"));
  $d->add(new bs_text(" Info ->"));
  $d->add(new bs_text("<b> Datenbank</b>"));
  $d->write();		
}	
	
$b = new bs_page_begin("VS-Office[Info zu PHP]","../vs_office_inc/","../vs_office_inc/head.inc","../vs_office_inc/body.inc");
$b->write();
//********************************************************************

phpinfo();



//****************************************************************************************
$e = new bs_page_end("../vs_office_inc/","../vs_office_inc/foot.inc");
$e->write();
?> 
