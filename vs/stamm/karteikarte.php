<?php
/*
 *      karteikarte.php
 *      Verwaltung der Lookup-Tabellen der Karteikarte (Behandlungs-/
 *      Wartezimmer-Status) mit Vue.js & Bootstrap 5.
 *      Seite/Formular selbst kommen aus lookup-inc.php (gemeinsam mit
 *      besitzerkarte.php/patientenkarte.php), nur Titel/Icon/Modul-
 *      konfiguration unterscheiden sich.
 */

include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";
include_once __DIR__ . "/karteikarte-config.php";

$db = new vs_db();
$db->connect();
office_login($db);
$db->close();

$modules = karteikarte_modules();
$vs_lookup_title = 'Karteikarte';
$vs_lookup_icon = 'journal-medical';
include "lookup-inc.php";
