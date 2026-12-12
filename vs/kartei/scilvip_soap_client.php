<?php
/*
 *      scilvip_soap_client.php
 *
 *      Client fuer den scil-vIP-Webdienst "LabService", genutzt fuer die
 *      Profil-Liste beim Anlegen eines Laborauftrags (Kartei -> scil-vIP-
 *      Formular, Klassik wie -26).
 *
 *      WICHTIG: Kap. 6 der offiziellen scil-vIP-Interface-Doku (v1.18)
 *      beschreibt dafuer einen REST/JSON-Endpoint (GET {host}/api/lab/
 *      device-infos). Die real installierte scil-vIP-Version bei der Praxis
 *      bietet das nicht an - stattdessen laeuft unter {host}/scilvip ein
 *      WCF-SOAP-Dienst ("LabService", WSDL unter {host}/scilvip?wsdl) mit
 *      u.a. den Operationen GetActiveDevices/GetProfiles/GetParamList/
 *      GetSpecies/RequestOrder/RequestOrderLab (empirisch ermittelt
 *      2026-08-18, gegen die echte Praxis-Freigabe getestet). Dieser Client
 *      spricht deshalb SOAP statt REST, liefert aber weiterhin dieselbe
 *      ["DeviceName"=>.., "DeviceDescription"=>.., "Profiles"=>[["Name"=>..,
 *      "Description"=>..]]]-Struktur wie der fruehere REST-Client, damit
 *      labus_functions.php/karteikarte-api.php unveraendert bleiben.
 *      Species/Parameter (GetSpecies/GetParamList) werden hier bewusst nicht
 *      abgefragt - beide Aufrufer zeigen bislang nur die Profile an.
 *
 *      Nutzt PHP's eingebauten SoapClient (WSDL-basiert, ext-soap seit
 *      2026-08-22 im php-fpm-Image installiert). Ein erster Anlauf ohne
 *      ext-soap (handgebaute Envelopes per Guzzle) funktionierte fuer die
 *      lesenden Operationen (GetActiveDevices/GetProfiles), scheiterte aber
 *      an RequestOrder/RequestOrderLab (sofortiges HTTP 400 ohne Fehlertext,
 *      vermutlich falsches Envelope-Detail) - SoapClient serialisiert die
 *      Parameter WSDL-konform und umgeht das Rateproblem.
 *
 *      Benoetigt die Konstante scilviphost aus config.inc.php (Basis-URL des
 *      scil-vIP-Rechners, z.B. "http://<scil-vIP-Rechner>", OHNE Pfad - der Pfad
 *      "/scilvip" des LabService-Diensts wird hier fest angehaengt).
 *
 *      Copyright (C) 2026 Vetsoft Office Projekt <http://www.vetsoft.de/>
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
 */


//baut den SoapClient fuer den LabService, oder null bei Fehler (dann steht
//die Fehlermeldung in &$error). cache_wsdl=NONE, weil sich die Praxis-
//Installation (Geraete/Profile) aendern kann und ein Server-Neustart hier
//selten genug vorkommt, dass WSDL-Caching keinen messbaren Vorteil bringt
function scilvip_soap_client(&$error)
	{
	$error = "";
	$host  = trim(scilviphost);
	if ($host == "")
		{
		$error = "scil vIP Host ist nicht konfiguriert (vs_config -> scilviphost).";
		return null;
		}
	$wsdl = rtrim($host, "/") . "/scilvip?wsdl";

	try
		{
		return new SoapClient($wsdl, array(
			"connection_timeout" => 5,
			"cache_wsdl"         => WSDL_CACHE_NONE,
			"exceptions"         => true,
		));
		}
	catch (SoapFault $e)
		{
		$error = "Fehler beim Laden des WSDL von " . $wsdl . ": " . $e->getMessage();
		return null;
		}
	}


//SOAP-Arrays mit genau einem Element werden von PHP's SoapClient nicht als
//Array, sondern als einzelnes stdClass-Objekt geliefert - hier vereinheitlicht
function scilvip_soap_as_array($x)
	{
	if ($x === null)
		return array();
	return is_array($x) ? $x : array($x);
	}


//liefert die Geraete-/Profilliste von scil vIP als PHP-Array (Struktur wie
//beim fruehereren REST-Client, siehe Kopfkommentar), oder null bei Fehler
//(dann steht die Fehlermeldung in &$error)
function scilvip_get_device_infos(&$error)
	{
	$client = scilvip_soap_client($error);
	if ($client === null)
		return null;

	try
		{
		$devicesResult  = $client->GetActiveDevices()->GetActiveDevicesResult ?? null;
		$profilesResult = $client->GetProfiles()->GetProfilesResult ?? null;
		}
	catch (SoapFault $e)
		{
		$error = "Fehler beim Abruf von scil vIP (GetActiveDevices/GetProfiles): " . $e->getMessage();
		return null;
		}

	$devices  = scilvip_soap_as_array($devicesResult->ActiveDeviceInfo ?? null);
	$profiles = scilvip_soap_as_array($profilesResult->ProfileInfo ?? null);

	$out = array();
	foreach ($devices as $d)
		{
		$deviceId       = (int)($d->DeviceId ?? 0);
		$deviceProfiles = array();
		foreach ($profiles as $p)
			{
			if ((int)($p->DeviceId ?? -1) === $deviceId)
				$deviceProfiles[] = array("Name" => (string)($p->ProfileName ?? ""), "Description" => (string)($p->ProfileDesc ?? ""));
			}
		$out[] = array(
			"DeviceName"        => (string)($d->DeviceName ?? ""),
			"DeviceDescription" => (string)($d->DeviceDescr ?? ""),
			"Profiles"          => $deviceProfiles,
		);
		}
	return $out;
	}


//sucht den Eintrag eines einzelnen Geraets in der device-infos-Antwort
function scilvip_device_info($device_infos, $device_name)
	{
	if (!is_array($device_infos))
		return null;
	foreach ($device_infos as $d)
		{
		if (($d["DeviceName"] ?? "") == $device_name)
			return $d;
		}
	return null;
	}


//RequestOrder/RequestOrderLab sind zwei per WSDL-Introspektion entdeckte
//LabService-Operationen (siehe Kopfkommentar) - anders als der Datei-Import
//(kartei/scilvip.php::scilvip_build_request_xml(), Kap. 5.2.2 der offiziellen
//Doku, kennt nur order-no/species-id/profile-name/params) nimmt OrderData
//zusaetzlich echte Patient-/PatientOwner-Objekte (Name/Id/Breed/SpeciesId
//bzw. FirstName/LastName/Id) entgegen. Ob das am Geraet tatsaechlich etwas
//an der Zuordnung aendert (oder nur scil-vIPs eigene Reports/PDF-
//Beschriftung betrifft), ist unbekannt - dafuer ist ein echter Testauftrag
//noetig, siehe scilvip_soap_test_order.php (Scratchpad, nicht im Repo).
//
//$order: array mit den Schluesseln order_no, device_name, profile_name,
//description (alle string), patient (array: id/name/breed/species_id) und
//patient_owner (array: id/first_name/last_name) - beide optional (leer zum
//Weglassen). Rueckgabe: array("error_code"=>int, "error_message"=>string)
//oder null bei Transport-/Verbindungsfehler (dann steht die Meldung in &$error)
function scilvip_soap_request_order($operation, $order, &$error)
	{
	$client = scilvip_soap_client($error);
	if ($client === null)
		return null;

	$order_data = array(
		"Description" => (string)($order["description"] ?? ""),
		"DeviceName"  => (string)($order["device_name"] ?? ""),
		"OrderNo"     => (string)($order["order_no"] ?? ""),
		"OrderType"   => "New",
	);
	if (!empty($order["patient"]))
		{
		$p = $order["patient"];
		$order_data["Patient"] = array(
			"Breed"     => (string)($p["breed"] ?? ""),
			"Id"        => (int)($p["id"] ?? 0),
			"Name"      => (string)($p["name"] ?? ""),
			"SpeciesId" => (int)($p["species_id"] ?? 0),
		);
		}
	if (!empty($order["patient_owner"]))
		{
		$o = $order["patient_owner"];
		$order_data["PatientOwner"] = array(
			"FirstName" => (string)($o["first_name"] ?? ""),
			"Id"        => (int)($o["id"] ?? 0),
			"LastName"  => (string)($o["last_name"] ?? ""),
		);
		}
	$order_data["ProfileName"] = (string)($order["profile_name"] ?? "");

	try
		{
		$response = $client->$operation(array("order" => $order_data));
		}
	catch (SoapFault $e)
		{
		$error = "Fehler beim Aufruf von scil vIP (" . $operation . "): " . $e->getMessage();
		return null;
		}

	$result = $response->{$operation . "Result"} ?? null;
	if ($result === null)
		{
		$error = "Keine Ergebnisdaten in der Antwort von scil vIP (" . $operation . ").";
		return null;
		}

	return array(
		"error_code"    => (int)($result->ErrorCode ?? 0),
		"error_message" => (string)($result->ErrorMessage ?? ""),
	);
	}

?>
