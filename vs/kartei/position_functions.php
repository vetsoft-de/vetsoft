 <?php
/*
 *      position_functions.php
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

include_once "../vs_lib/bs_visual_objects.php";
include_once "../vs_lib/vs_db_visual_objects.php";
include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/bs_form_objects.php";

include_once "../vs_office_inc/config.inc.php";
// 2026-08-10: berechne_position()/behandlung_summe()/insert_*() liegen jetzt
// dort, siehe Kopfkommentar der Datei.
include_once "behandlung_position_lib.php";


// Aufgeteilt am 22.11.2026; Klassik-Eingabe/Anzeige am 12.12.2026 entfernt.
define('POSITION_FUNCTIONS', true);
require_once __DIR__ . '/position_functions/kurzeingabe.php';


//---------------------------------------------------------------------------------------------
?> 
