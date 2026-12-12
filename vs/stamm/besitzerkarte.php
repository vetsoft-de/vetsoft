<?php
/*
 *      besitzerkarte.php
 *      Verwaltung der Lookup-Tabellen der Besitzerkarte (Anreden,
 *      Titel, Briefanreden, Ereignis-Typen) mit Vue.js & Bootstrap 5.
 *      Seite/Formular selbst kommen aus lookup-inc.php (gemeinsam mit
 *      karteikarte.php/patientenkarte.php), nur Titel/Icon/Modul-
 *      konfiguration unterscheiden sich.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";
include_once "besitzerkarte-config.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();

$modules = besitzerkarte_modules();
$vs_lookup_title = 'Besitzerkarte';
$vs_lookup_icon = 'person-vcard';
include "lookup-inc.php";
