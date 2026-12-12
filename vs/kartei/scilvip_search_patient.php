<?php
/*
 *      scilvip_search_patient.php
 *
 *      AJAX-Endpoint fuer die manuelle Patientenzuordnung nicht automatisch
 *      matchbarer scil vIP Ergebnisse (siehe scilvip_result_verteilen()):
 *      Patientensuche per Namen, liefert Treffer inkl. Besitzer zur
 *      Unterscheidung gleichnamiger Tiere als JSON.
 *
 *      Copyright (C) 2026 Vetsoft Office Projekt <http://www.vetsoft.de/>
 *
 *      This program is free software; you can redistribute it and/or modify
 *      it under the terms of the GNU General Public License as published by
 *      the Free Software Foundation; either version 2 of the License, or
 *      (at your option) any later version.
 */

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";

// 2026-10: Login-Pflicht (lieferte vorher ohne Anmeldung Patienten- und
// Besitzerdaten aus).
$db = new vs_db();
$db->connect();
api_require_login($db);

$wert = isset($_REQUEST["wert"]) ? trim($_REQUEST["wert"]) : "";

$treffer = array();
if ($wert != "")
	{
	$db->query_params("select p.patient_id, p.name, p.rasse, b.name, b.vorname, b.wohnort " .
				"from vs_patient p, vs_besitzer b " .
				"where p.name ilike $1 and p.besitzer_id = b.besitzer_id " .
				"order by p.name, b.name, b.vorname limit 30",
				array("%" . $wert . "%"));
	while ($row = $db->fetch_row())
		{
		$treffer[] = array(
			"patient_id"      => $row[0],
			"name"            => $row[1],
			"rasse"           => $row[2],
			"besitzer_name"   => $row[3],
			"besitzer_vorname" => $row[4],
			"wohnort"         => $row[5],
			);
		}
	$db->free_result();
	$db->close();
	}

header("Content-Type: application/json; charset=utf-8");
echo json_encode($treffer);
?>
