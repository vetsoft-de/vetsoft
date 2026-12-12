<?php
/*
 *      patientenkarte.php
 *      Verwaltung der Lookup-Tabellen der Patientenkarte (Tierarten
 *      inkl. scil-Species-Mapping) mit Vue.js & Bootstrap 5.
 *      Seite/Formular selbst kommen aus lookup-inc.php (gemeinsam mit
 *      besitzerkarte.php/karteikarte.php), nur Titel/Icon/Modul-
 *      konfiguration unterscheiden sich.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";
include_once "patientenkarte-config.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();

$modules = patientenkarte_modules();
$vs_lookup_title = 'Patientenkarte';
$vs_lookup_icon = 'clipboard2-pulse';
include "lookup-inc.php";
