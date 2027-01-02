<?php
/*
 *      login_form.php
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

// 2018 ob_start();
// Function to get the client IP address
function get_client_ip() {
    $ipaddress = '';
    if (isset($_SERVER['HTTP_CLIENT_IP']))
        $ipaddress = $_SERVER['HTTP_CLIENT_IP'];
    else if(isset($_SERVER['HTTP_X_FORWARDED_FOR']))
        $ipaddress = $_SERVER['HTTP_X_FORWARDED_FOR'];
    else if(isset($_SERVER['HTTP_X_FORWARDED']))
        $ipaddress = $_SERVER['HTTP_X_FORWARDED'];
    else if(isset($_SERVER['HTTP_FORWARDED_FOR']))
        $ipaddress = $_SERVER['HTTP_FORWARDED_FOR'];
    else if(isset($_SERVER['HTTP_FORWARDED']))
        $ipaddress = $_SERVER['HTTP_FORWARDED'];
    else if(isset($_SERVER['REMOTE_ADDR']))
        $ipaddress = $_SERVER['REMOTE_ADDR'];
    else
        $ipaddress = 'UNKNOWN';
    return $ipaddress;
}


include_once "../vs_lib/bs_visual_objects.php";
include_once "../vs_lib/bs_form_objects.php";
include_once "../vs_office_inc/config.inc.php";

// Vorschalt-Logik: solange in dieser Browser-Session noch nie
// zwischen Lernversion/Neuer Praxis gewaehlt wurde, zum Auswahl-
// Bildschirm leiten (nur relevant, wenn die Zwei-DB-Funktion ueberhaupt
// verfuegbar ist). Hat die aktive Datenbank (ob durch Auswahl oder als
// einzige DB einer Einzel-DB-Installation) keinen einzigen Benutzer,
// direkt zum Ersteinrichtungs-Assistenten statt zum Login-Formular.
require_once "../vs_lib/session_init.php";
require_once "../vs_lib/login_throttle.php";
vs_session_start();
if (function_exists('vs_active_constring') && !isset($_SESSION['vs_active_db'])) {
    header("Location: ../home/welcome.php");
    exit();
}

$vs_precheck_db = new vs_db();
$vs_precheck_db->connect();
$vs_precheck_db->query("SELECT count(*) FROM vs_user");
$vs_precheck_row = $vs_precheck_db->fetch_row();
$vs_precheck_db->free_result();
$vs_precheck_db->close();
if ($vs_precheck_row !== null && (int)$vs_precheck_row[0] === 0) {
    header("Location: ../home/setup_wizard.php");
    exit();
}
unset($vs_precheck_db, $vs_precheck_row);

// KM: 2013-12-12 Alten auskommentierten Code geloescht, damit es uebersichtlicher wird.

//$_GET und $_POST entpacken
// import_request_variables("gp","vso_");
// MA: import_request_variables wird nicht mehr unterstützt

extract($_REQUEST, EXTR_PREFIX_ALL|EXTR_REFS, 'vso');
if (function_exists('vs_request_ids_normalisieren')) { vs_request_ids_normalisieren(); }

//DW: 2013-08-20 Bugfix wg. undefined $db


function seite($db=null,$message=null)
	{
	$seite=new bs_div("","","","","","vs_entry_page_inner","vs_entry_page_inner");
	$card=new bs_div("","","","","","vs_entry_card","vs_entry_card");

	$card->add(new bs_text(
		'<div class="vs_entry_mark">' . bs_lucide_icon("paw-print.svg", "vs_entry_mark_icon") . '</div>' .
		'<h1 class="vs_entry_title vs_entry_display">Vetsoft Office</h1>' .
		'<p class="vs_entry_subtitle">Anmelden, um loszulegen</p>'
	));

	if ($message !== null) {
		$card->add(new bs_text($message));
	}

	$login=new bs_form_x("login",3);
	$login->set_bg_color("");
	$login->add_control(1, new bs_text(
		'<div class="form-floating"><input type="text" class="form-control" id="vs_login_user" ' .
		'name="user" placeholder="Benutzer" autocomplete="username" autofocus>' .
		'<label for="vs_login_user">Benutzer</label></div>'
	));
	$login->add_control(2, new bs_text(
		'<div class="form-floating"><input type="password" class="form-control" id="vs_login_pw" ' .
		'name="pwort" placeholder="Passwort" autocomplete="current-password">' .
		'<label for="vs_login_pw">Passwort</label></div>'
	));
	$login->add_control(3,new bs_hidden("action","a_control_pw"));
	$login->add_control(3, new bs_text('<button type="submit" name="submit" class="btn vs_entry_btn">Anmelden</button>'));

	$card->add($login);
	$card->add(new bs_text('<p class="vs_entry_foot">' . bs_lucide_icon("shield-check.svg", "vs_entry_foot_icon") . ' Gesicherte Verbindung</p>'));

	$seite->add($card);
	$seite->write();
	}

$b = new bs_page_begin("VS-Office[Login] ","../vs_office_inc/","../vs_office_inc/head.inc","../vs_office_inc/body_login.inc");
$b->write();


//DW: wie ueblich die Beseitigung eines undefined variable $vso_action
if (!isset ($vso_action))
	{$vso_action = "";}
	
	switch ($vso_action)
		{
			case "a_control_pw" : //Passwortkontrolle und Weiterleitung
			$db = new vs_db();
			$db->connect();
			$vs_login_user = isset($vso_user) && is_scalar($vso_user) ? (string)$vso_user : '';
			$vs_login_pw = isset($vso_pwort) && is_scalar($vso_pwort) ? (string)$vso_pwort : '';
			// Schutz gegen Passwort-Raten (siehe vs_lib/login_throttle.php): waehrend einer
			// Sperre wird das Passwort gar nicht erst geprueft.
			$vs_ip = vs_client_ip();
			$vs_sperre = vs_login_gesperrt($vs_login_user, $vs_ip);
			if ($vs_sperre > 0)
				{
				if (!headers_sent())
					{
					http_response_code(429);
					header("Retry-After: " . $vs_sperre);
					}
				seite($db,'<div class="vs_entry_message vs_entry_message-error">' . bs_lucide_icon("circle-alert.svg", "vs_entry_message_icon") . ' Zu viele Fehlversuche. Bitte in ' . max(1, (int)ceil($vs_sperre / 60)) . ' Minute(n) erneut versuchen.</div>');
				break;
				}
			$db->query_params("Select pw from vs_user where db_user=$1", array($vs_login_user));
			$row=$db->fetch_row();
			$num=$db->num_rows();
			vs_session_start();
			// 01.02.2017 EW: Anpassung wg. verschluesselter PWs in DB
			//if (($num<1) or ($vso_pwort!=$row[0]))  // Eingabe ungueltig
			if (($num<1) or (password_verify ($vs_login_pw, $row[0]) != 1))  // Eingabe ungueltig
				{
				// MA: Zeichensatz angepasst
				$_SESSION['user']="oiuhzvaknlg";
				$_SESSION['pwh']=null;
				vs_login_fehlschlag($vs_login_user, $vs_ip);
				
				seite($db,'<div class="vs_entry_message vs_entry_message-error">' . bs_lucide_icon("circle-alert.svg", "vs_entry_message_icon") . ' Falsche Eingabe. Noch einmal versuchen.</div>');
				//-----------------------------------------------------------
				}
			else //hat klappt
				{
				vs_session_regenerate();   // neue Session-ID nach dem Login (Session Fixation)
				vs_login_erfolg($vs_login_user, $vs_ip);
				$_SESSION['user']=$vs_login_user;
				$_SESSION['pwh']=$row[0];   // nur der Hash der DB, nie das Klartext-Passwort
				unset($_SESSION['pw']);
				// KM: 2013-12-12 Bugfix
				// Muessen hier stehen, sonst: PHP Fatal error:  Call to a member function free_result() on a non-object in
				
				$db->free_result();
				$db->close();
				
				//2015-03-04 KM: Startseite direkt aufrufen
				//echo"<script language=\"javascript\">opener.location.reload();window.close();</script>";
				// 2026-08-10: home/start.php (Klassik) geloescht, es gibt
				// nur noch das Dashboard.
				header("Location: ../home/start.php");
				}
				break;
			
			default:
			// KM: 2013-12-12 Bugfix ($db=null) wg. undefined Variable beim Login
			seite($db=null,null);
				break;
		}


$e = new bs_page_end("../vs_office_inc/","../vs_office_inc/foot_kartei.inc");
$e->write();

?>
