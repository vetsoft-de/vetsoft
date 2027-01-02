<?php
/*
 *      login_functions.php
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

include_once "../vs_lib/vs_db_objects.php";

function office_login($db,&$can_insert=null,&$can_edit=null,&$can_delete=null)
	{
	global $can_insert;
	global $can_edit;
	global $can_delete;
	global $can_view_umsatz;
	global $user_kurz;
	global $db_user;
	global $user_id;
	global $user_name;
	global $user_vorname;
	global $can_view_abrechnung;
	global $user_chat_color;
	global $is_sysadmin;
	vs_session_start();
	if(!isset($_SESSION['user']))
		{
		$_SESSION['user']=null;
		}
	$user=$_SESSION["user"];
	// Die Session haelt nur den Passwort-Hash der DB (pwh), nie das Klartext-Passwort.
	if(!isset($_SESSION['pwh']))
		{
		$_SESSION['pwh']=null;
		}
	$db->query_params("Select pw,can_insert,can_edit,can_delete,can_view_umsatz,kurz,db_user,user_id,name,can_view_abrechnung,user_chat_color,is_sysadmin,vorname ".
				" from vs_user where db_user=$1", array($_SESSION["user"]));
	$row=$db->fetch_row();
	$num=$db->num_rows();
	$db->free_result();
	if (($num<1) or !is_string($_SESSION['pwh']) or ($_SESSION['pwh']==='') or !hash_equals((string)($row[0] ?? ''), $_SESSION['pwh']))
		{
		// MA: Zeichensatz angepasst.
		$_SESSION['user']="oiuhzvaknlg";
		$_SESSION['pwh']=null;

		if (($_REQUEST['download'] ?? '') != "1")
			{header("Location: ../home/login_form.php");}

		exit();
		}
	$can_edit=$row[2];
	$can_insert=$row[1];
	$can_delete=$row[3];
	$can_view_umsatz=$row[4];
	$user_kurz=$row[5];
	$db_user=$row[6];
	$user_id=$row[7];
	$user_name=$row[8];
	$can_view_abrechnung=$row[9];
	$user_chat_color=$row[10];
	$is_sysadmin=$row[11];
	$user_vorname=$row[12];
	}


?>
