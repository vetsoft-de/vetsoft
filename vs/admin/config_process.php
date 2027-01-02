<?php
/*
 *      config_process.php
 *			Abspeichern von Config-Inc geänderten Variablen in DB
 *			Aufruf über admin.js
 *
 *      Copyright (C)  2017 © Vetsoft Office Projekt <http://www.http://www.vetsoft.de/>
 *                     Dirk Walter (DW),
 *                     Klaus Munsteiner (KM), 
 *                     Markus Angeli (MA)
 *					   Eric Walter (EW)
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

//2017-03-22 V 1.0 EW
//


	include_once "../vs_lib/vs_db_objects.php";
	include_once "./include/functions.inc.php";
	include_once "./include/classes.inc.php";
	include_once "../home/login_function.php";

	//2026-08-02 DW: bislang komplett ungeschuetzt - jeder unauthentifizierte
	//POST konnte beliebige vs_config-Werte umschreiben.
	$db = new vs_db();
	$db->connect();
	global $is_sysadmin;
	office_login($db);
	if (!$is_sysadmin) {
		http_response_code(403);
		die('Nur fuer Sysadmins.');
	}

	$msg="MSG undefined";
	$name="NAME LEER";
	$rec=0;

	if (isset($_POST['rec'])){
		$rec=(int)$_POST['rec'];
	}

	if (isset($_POST['var_value'])){
		$var_value=$_POST['var_value'];
	}

	if (isset($_POST['vs_action'])){
		$vs_action=$_POST['vs_action'];
	}
	
	$config = new vs_config();
	$config->id=$rec;
	$config->dbload();

	$name=$config->var_name;
	
	$msg="Keine Aktion ausgew&auml;hlt";
	if ( $vs_action == "update" ) {
		$config->var_value=$var_value;
		$config->dbupdate_value();
		$msg="Daten wurden ge&auml;ndert";
	} elseif ($vs_action == "reset") {
		$config->var_value=$config->var_default_value;
		$config->dbupdate_value();
		$msg="Daten werden zur&uuml;ckgesetzt";
	} elseif ($vs_action == "new") {
		$msg="Daten wurden neu erfasst";
	}
	
	echo "$msg <BR> ID=$rec / Name=$name";

?>
