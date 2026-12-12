<?php
/*
 *      bs_form_objects.php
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

// 2014-09-11 KM: Fuer PHP 5.5.9 angepasst.



require_once 'vs_db_objects.php';
require_once 'bs_visual_objects.php';

define("onchange","onchange=\"javascript:{this.form.submit.disabled = false;this.form.reset.disabled = false;}\" ");
define("onKeyPress","onKeyPress=\"javascript:{this.form.submit.disabled = false;this.form.reset.disabled = false;}\" ");

// Aufgeteilt am 22.11.2026, Inhalt unveraendert. Reihenfolge wegen der Vererbung beibehalten.
define('BS_FORM_OBJECTS', true);
require_once __DIR__ . '/bs_form/hilfsfunktionen.php';
require_once __DIR__ . '/bs_form/control.php';
require_once __DIR__ . '/bs_form/schaltflaechen.php';
require_once __DIR__ . '/bs_form/eingabe.php';
require_once __DIR__ . '/bs_form/listbox.php';
require_once __DIR__ . '/bs_form/formular.php';



?>
