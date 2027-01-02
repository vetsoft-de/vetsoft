<?php
/*
 *      newconfigobject_process.php
 *			Abspeichern einer neuen Variablen in DB
 *			Aufruf von NewConfigObject.js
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
	//POST konnte (theoretisch) neue vs_config-Variablen anlegen.
	$login_db = new vs_db();
	$login_db->connect();
	global $is_sysadmin;
	office_login($login_db);
	if (!$is_sysadmin) {
		http_response_code(403);
		die('Nur fuer Sysadmins.');
	}

	$msg="nco_process: <BR>";
	$varct=0;

	$config = new vs_config();

	foreach($_POST as $idx=>$value) {
		if (property_exists("vs_config",$idx)) {
			$config->$idx=$value;
			$varct++;
		}
	}
	if ($config->protected != "protected") {
		$config->protected = "FALSE";
		$varct++;
	} else {
		$config->protected = "TRUE";
	}
	
	if ($varct != 10){
		$msg="FEHLER: Nicht alle Werte wurden gesetzt: $varct";
	} else {
		$db = new vs_db();
		$db->connect();

		//2026-08-02 DW: statt num_count() mit String-Interpolation (SQLi ueber
		//var_name) - query_params() mit Platzhalter.
		$db->query_params("select * from vs_config where var_name = $1", array($config->var_name));
		$ct = $db->num_rows();
		$db->free_result();
		if ( $ct == 0 ) {
			//$config->dbinsert();
			$msg="Datensatz erfasst";
		} else {
			$msg="Variable $config->var_name exisitert bereits";
		}
		
	}
	echo "$msg";
?>
