<?php
/*
 *      scilvip.php
 *
 *      Anbindung der Labormiddleware "scil vIP" (u.a. Element HT5, Element DC,
 *      Eurolyser Cube vet, Coag+) ueber deren XML-Schnittstelle.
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

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/bs_form_objects.php"; //wg. today()


class scilvip_param
	{
	var $name       = "";
	var $value      = "";
	var $valueText  = "";
	var $unit       = "";
	var $min        = "";
	var $max        = "";
	var $flag       = "";
	var $status     = "";
	}


class scilvip_result
	{
	var $id         = "";
	var $device     = "";
	var $date       = "";
	var $order_no   = "";
	var $patient_no = "";
	var $sample_no  = "";
	var $species_id = "";
	var $species    = "";
	var $params     = array();
	}


//liest ein <lab-result>-XML (scil vIP Ergebnis-Export) ein, liefert null bei ungueltigem XML
function scilvip_parse_result($xml_string)
	{
	libxml_use_internal_errors(true);
	$sx = simplexml_load_string($xml_string);
	libxml_clear_errors();
	if ($sx === false or $sx->getName() != "lab-result")
		return null;

	$r             = new scilvip_result();
	$r->id         = (string)$sx['id'];
	$r->device     = (string)$sx['device'];
	$r->date       = (string)$sx->date;
	$r->order_no   = (string)$sx->{'order-no'};
	$r->patient_no = (string)$sx->{'patient-no'};
	$r->sample_no  = (string)$sx->{'sample-no'};
	$r->species_id = (string)$sx->{'species-id'};
	$r->species    = (string)$sx->species;

	if (isset($sx->results->param))
		{
		foreach ($sx->results->param as $p)
			{
			$param            = new scilvip_param();
			$param->name      = (string)$p->name;
			$param->value     = (string)$p->value;
			$param->valueText = (string)$p->valueText;
			$param->unit      = (string)$p->unit;
			$param->min       = (string)$p->min;
			$param->max       = (string)$p->max;
			$param->flag      = (string)$p->flag;
			$param->status    = (string)$p->status;
			$r->params[]      = $param;
			}
		}
	return $r;
	}


//deutsche Tierart-Bezeichnung ueber die scil-Species-ID ermitteln (vs_tierart.scil_species_id)
function scilvip_species_tierart($db, $species_id)
	{
	if ($species_id == "")
		return null;
	$db->query_params("select bezeichnung from vs_tierart where scil_species_id = $1", array($species_id));
	$row = $db->fetch_row();
	$db->free_result();
	if ($row)
		return $row[0];
	return null;
	}


//vs_laborwert per kurz nachschlagen, bei Unbekanntheit mit den von scil vIP mitgelieferten
//Referenzwerten neu anlegen (Hund/Katze in die vorhandenen tierartspezifischen Spalten,
//andere Tierarten als Text in die Bemerkung - konsistent mit der bestehenden Hund/Katze-
//Beschraenkung des Schemas)
function scilvip_ensure_laborwert($db, $kurz, $bezeichnung, $einheit, $tierart, $min, $max, $labor)
	{
	$db->query_params("select laborwert_id from vs_laborwert where kurz = $1", array($kurz));
	$row = $db->fetch_row();
	$num = $db->num_rows();
	$db->free_result();
	if ($num > 0)
		return $row[0];

	$normaltext_hund   = "unbekannt";
	$normaltext_katze  = "unbekannt";
	$untergrenze_hund  = null;
	$obergrenze_hund   = null;
	$untergrenze_katze = null;
	$obergrenze_katze  = null;
	$bemerkung         = "automatisch angelegt aus scil vIP (" . $labor . ") am " . today();

	$hat_referenz = ($min !== "") and ($max !== "") and is_numeric($min) and is_numeric($max);

	if ($hat_referenz and $tierart == "Hund")
		{
		$normaltext_hund  = "";
		$untergrenze_hund = $min;
		$obergrenze_hund  = $max;
		}
	else if ($hat_referenz and $tierart == "Katze")
		{
		$normaltext_katze  = "";
		$untergrenze_katze = $min;
		$obergrenze_katze  = $max;
		}
	else if ($hat_referenz)
		{
		$bemerkung = $bemerkung . "; Referenzbereich (" . $tierart . "): " . $min . "-" . $max;
		}

	$db->query_params("insert into vs_laborwert (bezeichnung,kurz,einheit,normaltext_hund,normaltext_katze," .
				"untergrenze_hund,obergrenze_hund,untergrenze_katze,obergrenze_katze,bemerkung) " .
				"values ($1,$2,$3,$4,$5,$6,$7,$8,$9,$10)",
				array($bezeichnung, $kurz, $einheit, $normaltext_hund, $normaltext_katze,
					$untergrenze_hund, $obergrenze_hund, $untergrenze_katze, $obergrenze_katze, $bemerkung));
	$db->free_result();

	$db->query_params("select laborwert_id from vs_laborwert where kurz = $1", array($kurz));
	$row = $db->fetch_row();
	$db->free_result();
	return $row[0];
	}


//liefert die numerische Patient-ID aus einer scil vIP patient-no, oder null bei ungueltigem Format.
//das Geraet schickt "<Patientenname>_<ID>" (z.B. "Gizmo_17"); rein numerische patient-no wird
//ebenfalls akzeptiert (z.B. fuer manuell erstellte Test-Dateien). in der Praxis wird das Trennzeichen
//uneinheitlich eingegeben (z.B. "BELLO-12345" oder "BELLO 12345"/"BELLO   12345" statt "BELLO_12345") -
//"_", "-" und Leerraum (auch mehrfach) werden daher gleichermassen als Trenner vor der Ziffernfolge
//am Ende akzeptiert
function scilvip_extract_patient_id($patient_no)
	{
	if ($patient_no == "")
		return null;
	if (is_numeric($patient_no))
		return $patient_no;
	if (!preg_match('/[_\-\s]+(\d+)$/', $patient_no, $treffer))
		return null;
	return $treffer[1];
	}


//Fallback, wenn die patient-no keine ID enthaelt (scilvip_extract_patient_id liefert null) -
//z.B. weil am Geraet aus Platzgruenden nur der Tiername eingegeben wurde. Sucht Patienten mit
//exakt diesem Namen (Gross-/Kleinschreibung und Leerraum am Rand werden ignoriert) und liefert
//die Patient-ID nur bei GENAU EINEM Treffer zurueck - bei 0 oder mehreren Treffern null, damit
//der Aufrufer nicht versehentlich das falsche gleichnamige Tier erwischt. $anzahl_treffer wird
//immer gesetzt (auch bei 0/vielen Treffern), damit der Aufrufer die Fehlermeldung unterscheiden kann.
function scilvip_resolve_patient_by_name($db, $name, &$anzahl_treffer)
	{
	$db->query_params("select patient_id from vs_patient where lower(trim(name)) = lower(trim($1))", array($name));
	$anzahl_treffer = $db->num_rows();
	if ($anzahl_treffer != 1)
		{
		$db->free_result();
		return null;
		}
	$row = $db->fetch_row();
	$db->free_result();
	return $row[0];
	}


//liefert "<Patientenname>_<ID>" zu einer Patient-ID (Umkehrung von scilvip_extract_patient_id,
//identisch zum patient-no Format von scil vIP) fuer Protokollmeldungen, damit man in der
//Kartei-Suche (Kriterium "Patientenname / -ID") direkt danach suchen kann
function scilvip_patient_name_id($db, $patient_id)
	{
	$db->query_params("select name from vs_patient where patient_id = $1", array($patient_id));
	$row = $db->fetch_row();
	$db->free_result();
	if (!$row)
		return $patient_id;
	return $row[0] . "_" . $patient_id;
	}


//sucht die passende Behandlung fuer ein Ergebnis ohne Auftragsbezug (unidirektionale Geraete):
//zuerst eine Behandlung des Patienten am Ergebnisdatum, sonst die zuletzt angelegte
function scilvip_find_behandlung_for_result($db, $patient_id, $datum_db, &$hinweis)
	{
	$hinweis = "";
	$db->query_params("select behandlung_id from vs_behandlung where patient_id = $1 and datum = $2 order by behandlung_id desc limit 1",
				array($patient_id, $datum_db));
	$row = $db->fetch_row();
	$num = $db->num_rows();
	$db->free_result();
	if ($num > 0)
		return $row[0];

	$db->query_params("select behandlung_id, datum from vs_behandlung where patient_id = $1 order by datum desc, behandlung_id desc limit 1",
				array($patient_id));
	$row = $db->fetch_row();
	$num = $db->num_rows();
	$db->free_result();
	if ($num > 0)
		{
		$hinweis = " (keine Behandlung am Ergebnisdatum " . $datum_db . " gefunden, letzter Behandlung vom " . $row[1] . " zugeordnet)";
		return $row[0];
		}
	return null;
	}


//liest alle XML-Dateien aus scilresultsdir ein und verteilt sie (Dedup ueber scil_result_id
//sorgt dafuer, dass bereits eingelesene Ergebnisse uebersprungen werden), liefert ein
//zusammengefasstes Protokoll (HTML-Fragment)
function scilvip_reload_alle($db)
	{
	$verzeichnis = @dir(scilresultsdir);
	if (!$verzeichnis)
		return "Verzeichnis " . scilresultsdir . " konnte nicht geoeffnet werden.<br>";

	$files = array();
	while ($dateiname = $verzeichnis->read())
		{
		if ((!is_dir(scilresultsdir . $dateiname)) and (strtolower(substr($dateiname, -4)) == ".xml"))
			$files[] = $dateiname;
		}
	sort($files);

	if (empty($files))
		return "Keine XML-Dateien in " . scilresultsdir . " gefunden.<br>";

	$proto  = "";
	$ok     = 0;
	foreach ($files as $fn)
		{
		$xml      = file_get_contents(scilresultsdir . $fn);
		$r        = scilvip_parse_result($xml);
		$ergebnis = scilvip_result_verteilen($db, $r, $fn);
		//scilvip_result_verteilen() beginnt alle Fehlerfaelle konsistent mit "Fehler:" (siehe
		//Kopfkommentar dort) - darueber laesst sich das Gesamtergebnis (ok/fehlerhaft) zaehlen
		if (!str_starts_with($ergebnis, "Fehler:"))
			$ok++;
		$proto = $proto . "<b>" . $fn . "</b><br>" . $ergebnis . "<br>";
		}
	$fehler = count($files) - $ok;
	$proto  = "<b>Gesamtergebnis: " . $ok . " ok, " . $fehler . " fehlerhaft (von " . count($files) . " Dateien)</b><br><br>" . $proto;
	return $proto;
	}


//baut ein kleines Such-/Auswahlfeld (JS, scilvip_assign.js), um ein scil vIP Ergebnis
//manuell einem Patienten zuzuordnen, wenn die automatische Zuordnung ueber patient-no
//nicht moeglich war (z.B. gleichnamige Tiere, oder das Geraet kennt gar keine ID -
//automatisches Matching allein ueber den Namen waere hier zu unsicher)
function scilvip_assign_widget($filename)
	{
	if ($filename == "")
		return "";
	$id = md5($filename);
	return "<div class=\"scilvip_assign\">" .
				"<input type=\"text\" class=\"small\" placeholder=\"Patient suchen und zuordnen...\" " .
				"oninput=\"scilvip_search_patient(this, '" . $id . "', '" . htmlspecialchars($filename, ENT_QUOTES) . "')\">" .
				"<div id=\"scilvip_result_" . $id . "\" class=\"scilvip_search_results\"></div>" .
				"</div>";
	}


//verteilt ein geparstes scil vIP Ergebnis in vs_laborus/vs_laborwert, liefert ein
//Protokoll (HTML-Fragment) analog zu vs_ldt::ldt_verteilen(). $filename wird fuer das
//manuelle Zuordnungs-Widget bei nicht aufloesbarer patient-no gebraucht,
//$override_patient_id ueberspringt die patient-no Aufloesung (manuelle Zuordnung)
function scilvip_result_verteilen($db, $result, $filename = "", $override_patient_id = null)
	{
	if ($result === null)
		return "Fehler: Datei ist kein gueltiges scil vIP Ergebnis-XML (lab-result).<br>";

	//Dedup: dieses Ergebnis wurde schon einmal verteilt?
	if ($result->id != "")
		{
		$db->query_params("select laborus_id, patient_id from vs_laborus where scil_result_id = $1 limit 1", array($result->id));
		$row = $db->fetch_row();
		$num = $db->num_rows();
		$db->free_result();
		if ($num > 0)
			return "Ergebnis " . $result->id . " (" . $result->device . ") wurde bereits eingelesen (Patient " .
						scilvip_patient_name_id($db, $row[1]) . ") und wird uebersprungen.<br>";
		}

	$tierart = scilvip_species_tierart($db, $result->species_id);
	if ($tierart === null)
		$tierart = $result->species; //Fallback: Text-Bezeichnung vom Geraet

	$datum_db = substr($result->date, 0, 10);
	if ($datum_db == "")
		$datum_db = today("yyyy-mm-dd");

	//Element DC (SamsungPT10V) liefert kein <order-no> im Ergebnis zurueck (live
	//beobachtet 2026-08-21, Ergebnis 2547/VS12466) - stattdessen taucht unsere
	//selbst vergebene order-no (rein numerisch, siehe scilvip_send_order())
	//unveraendert in <patient-no> und/oder <sample-no> auf, weil das Geraet
	//ausser dieser beim Request mitgegebenen Kennung keine eigene Patienten-ID
	//kennt. Deshalb dort zusaetzlich nach unserem eigenen order-no-Format
	//suchen, bevor auf die (fuer echte Patienten-Kennungen gedachte)
	//patient-no-Aufloesung zurueckgefallen wird - ABER nur wenn 1) das Geraet
	//ueberhaupt kein order-no geliefert hat (sonst wuerde ein echtes, nur nicht
	//mehr offenes order-no faelschlich durch eine Patient-ID ersetzt) und 2) der
	//Kandidat tatsaechlich zu einem offenen Auftrag passt - eine rein zufaellig
	//numerische patient-no eines echten unidirektionalen Geraets (unsere
	//order-no sind ebenfalls nur kleine Zahlen, seit dem Wegfall des
	//"VS"-Praefixes von Patient-IDs nicht mehr unterscheidbar) soll dabei NICHT
	//als "Auftrag nicht gefunden" protokolliert werden, sondern ganz normal
	//ueber patient-no aufgeloest werden (siehe scilvip_extract_patient_id()).
	$order_no_effektiv = $result->order_no;
	$protokoll          = "";
	$marker             = null;
	if ($order_no_effektiv != "")
		{
		$db->query_params("select laborus_id, behandlung_id, patient_id, bezeichnung from vs_laborus where scil_order_no = $1", array($order_no_effektiv));
		$marker = $db->fetch_row();
		$db->free_result();
		}
	else
		{
		foreach (array($result->patient_no, $result->sample_no) as $kandidat)
			{
			if ($kandidat == "" or !preg_match('/^\d+$/', $kandidat))
				continue;
			$db->query_params("select laborus_id, behandlung_id, patient_id, bezeichnung from vs_laborus where scil_order_no = $1", array($kandidat));
			$marker = $db->fetch_row();
			$db->free_result();
			if ($marker)
				{
				$order_no_effektiv = $kandidat;
				$protokoll = $protokoll . "Hinweis: order-no " . $kandidat . " aus patient-no/sample-no uebernommen (Geraet liefert kein order-no-Feld).<br>";
				break;
				}
			}
		}

	if ($marker)
		{
		$behandlung_id = $marker[1];
		$patient_id    = $marker[2];
		}
	else
		{
		//kein offener Auftrag (unidirektionales Geraet oder keine Zuordnung gefunden):
		//Patient direkt ueber patient-no aufloesen (oder, falls vorhanden, ueber die
		//manuell (per scilvip_assign_widget) ausgewaehlte Patient-ID)
		if ($override_patient_id !== null)
			{
			$db->query_params("select patient_id from vs_patient where patient_id = $1", array($override_patient_id));
			$row = $db->fetch_row();
			$num = $db->num_rows();
			$db->free_result();
			if ($num < 1)
				return "Fehler: Patient mit ID " . $override_patient_id . " nicht gefunden.<br>";
			$patient_id = $row[0];
			$protokoll  = $protokoll . "Patient manuell zugeordnet.<br>";
			}
		else
			{
			$patient_id_aus_no = scilvip_extract_patient_id($result->patient_no);
			if ($patient_id_aus_no === null)
				{
				//keine ID in der patient-no gefunden - Fallback: nur der Tiername wurde
				//eingegeben, bei genau einem gleichnamigen Patienten automatisch zuordnen
				$anzahl_namenstreffer = 0;
				$patient_id = scilvip_resolve_patient_by_name($db, $result->patient_no, $anzahl_namenstreffer);
				if ($patient_id === null)
					{
					$grund = $anzahl_namenstreffer > 1
								? "mehrere Tiere mit dem Namen \"" . $result->patient_no . "\" gefunden (nicht eindeutig)"
								: "keine gueltige patient-no (" . $result->patient_no . ")";
					return "Fehler: Ergebnis " . $result->id . " hat " . $grund . ", kann keinem Patienten zugeordnet werden. " .
								scilvip_assign_widget($filename) . "<br>";
					}
				}
			else
				{
				$db->query_params("select patient_id from vs_patient where patient_id = $1", array($patient_id_aus_no));
				$row = $db->fetch_row();
				$num = $db->num_rows();
				$db->free_result();
				if ($num < 1)
					return "Fehler: Patient mit ID " . $patient_id_aus_no . " (aus patient-no " . $result->patient_no . ") nicht gefunden (Ergebnis " . $result->id . "). " .
								scilvip_assign_widget($filename) . "<br>";
				$patient_id = $row[0];
				}
			}

		$hinweis       = "";
		$behandlung_id = scilvip_find_behandlung_for_result($db, $patient_id, $datum_db, $hinweis);
		if ($behandlung_id === null)
			return "Fehler: Patient " . $patient_id . " hat keine Behandlung, Ergebnis " . $result->id . " konnte nicht zugeordnet werden.<br>";

		if ($order_no_effektiv != "")
			$protokoll = $protokoll . "Hinweis: kein offener Auftrag mit order-no " . $order_no_effektiv . " gefunden" . $hinweis . ".<br>";
		else
			$protokoll = $protokoll . "Ergebnis ohne Auftragsbezug (unidirektionales Geraet)" . $hinweis . ".<br>";
		}

	$anzahl = 0;
	foreach ($result->params as $param)
		{
		if ($param->name == "")
			continue;

		$kurz         = $param->name . "_" . $result->device;
		$laborwert_id = scilvip_ensure_laborwert($db, $kurz, $param->name, $param->unit, $tierart, $param->min, $param->max, $result->device);

		$wert = null;
		if (($param->value !== "") and is_numeric($param->value))
			$wert = $param->value;

		$bewertung = trim($param->flag . " (" . $param->min . "-" . $param->max . ")");
		if ($bewertung == "()")
			$bewertung = $param->flag;

		$bemerkung = $param->valueText;

		$db->query_params("insert into vs_laborus (behandlung_id,patient_id,laborwert_id,bezeichnung,wert,einheit," .
					"bewertung,labor,bemerkung,datum,scil_result_id,scil_device) values " .
					"($1,$2,$3,$4,$5,$6,$7,$8,$9,$10,$11,$12)",
					array($behandlung_id, $patient_id, $laborwert_id, $param->name, $wert, $param->unit,
						$bewertung, "scil vIP", $bemerkung, $datum_db, $result->id, $result->device));
		$db->free_result();
		$anzahl++;
		}

	if ($marker)
		{
		//offenen Auftrag als erledigt markieren, damit er kein zweites Mal matched.
		//Basis-Bezeichnung ggf. auffuellen: bei Auftraegen ohne Freitext-Beschreibung
		//(description-Feld beim Anlegen leer gelassen) sonst "scil vIP Auftrag: -
		//Ergebnis eingegangen ..." - sieht in der Karteikarte wie ein leerer/toter
		//Eintrag aus und hat schon dazu gefuehrt, dass er faelschlich von Hand als
		//"nicht angekommen" geloescht wurde, obwohl das Ergebnis (separate Zeile
		//pro Parameter) laengst da war.
		$basis = trim($marker[3]);
		if ($basis == "" or $basis == "scil vIP Auftrag:")
			$basis = "scil vIP Auftrag (" . $result->device . ")";
		$db->query_params("update vs_laborus set scil_order_no = NULL, scil_result_id = $1, " .
					"bezeichnung = $2 where laborus_id = $3",
					array($result->id, $basis . " - Ergebnis eingegangen am " . today(), $marker[0]));
		$db->free_result();
		}

	$protokoll = $protokoll . "Ergebnis " . $result->id . " (" . $result->device . ", Patient " .
				scilvip_patient_name_id($db, $patient_id) . "): " . $anzahl . " Parameter uebernommen.<br>";
	return $protokoll;
	}


//baut das <lab-request>-XML fuer einen Laborauftrag an ein bidirektionales Geraet (Kap. 5.2.2).
//patient_no/patient_name/owner_no/owner_title/owner_surname/owner_firstname/owner_address/
//owner_postcode/owner_city sind optionale Zusatzangaben aus der Logical-Structure-Tabelle
//des Imports (Kap. 5.2.2) - vom Geraet nicht zwingend benoetigt, helfen aber ggf. beim
//Abgleich/Matching auf der scil-vIP-Seite bzw. tauchen im Ausdruck/UI der Gegenseite auf.
//
//EuroLyserAstm ist ein Sonderfall (scil-Support-Auskunft 2026-08-31, siehe
///mnt/scilvip/results/xml-beispiele.txt): dieses Geraet braucht die "erweiterte"
//XML-Form mit ALLEN Feldern aus dem Beispiel, in genau dieser Reihenfolge und auch
//dann vorhanden, wenn der Wert leer ist - anders als bei den anderen (bereits live
//verifizierten) Geraeten werden Felder hier also nicht weggelassen, nur weil sie leer
//sind, um die anderen Geraete nicht ungetestet mitzuveraendern.
//
//Beobachtung vor Ort (2026-09-02, Auftrag ging raus, Ergebnis liess sich trotz
//korrektem Assignment Mode "External Lab Request-ID" nicht zuordnen): das
//Eurolyser-Geraet hat im Gegensatz zu anderen Geraeten nur ein kleines,
//handydisplay-artiges Display, auf dem nicht erkennbar ist, ob/welcher Auftrag
//angekommen ist - der Bediener kann den Auftrag am Geraet vermutlich nicht
//auswaehlen/bestaetigen. Noch nicht abschliessend bestaetigt, aber es deutet
//eher auf eine Bedienungs-/Hardware-Grenze des Geraets hin als auf einen
//Fehler in unserer XML/Zuordnungslogik.
function scilvip_build_request_xml($device, $order_no, $species_id, $description,
			$patient_no, $patient_name, $owner_no, $owner_title, $owner_surname, $owner_firstname,
			$owner_address, $owner_postcode, $owner_city, $profile_name, $params)
	{
	$doc               = new DOMDocument("1.0", "utf-8");
	$doc->formatOutput = true;

	$root = $doc->createElement("lab-request");
	$root->setAttribute("device", $device);
	$root->setAttribute("version", "1.0");
	$doc->appendChild($root);

	$root->appendChild($doc->createElement("order-no", $order_no));
	$root->appendChild($doc->createElement("species-id", $species_id));

	if ($device == "EuroLyserAstm")
		{
		//Reihenfolge und Vollstaendigkeit exakt wie xml-beispiele.txt - Support
		//sagt, das Geraet verlangt die erweiterte Form mit allen Feldern.
		$root->appendChild($doc->createElement("profile-name", $profile_name));
		$root->appendChild($doc->createElement("owner-title", $owner_title));
		$root->appendChild($doc->createElement("owner-surname", $owner_surname));
		$root->appendChild($doc->createElement("owner-firstname", $owner_firstname));
		$root->appendChild($doc->createElement("owner-address", $owner_address));
		$root->appendChild($doc->createElement("owner-postcode", $owner_postcode));
		$root->appendChild($doc->createElement("owner-city", $owner_city));
		$root->appendChild($doc->createElement("patient-name", $patient_name));
		$root->appendChild($doc->createElement("patient-no", $patient_no));
		$root->appendChild($doc->createElement("owner-no", $owner_no));
		$root->appendChild($doc->createElement("description", $description));
		}
	else
		{
		if ($description != "")
			$root->appendChild($doc->createElement("description", $description));
		if ($patient_no != "")
			$root->appendChild($doc->createElement("patient-no", $patient_no));
		if ($patient_name != "")
			$root->appendChild($doc->createElement("patient-name", $patient_name));
		if ($owner_no != "")
			$root->appendChild($doc->createElement("owner-no", $owner_no));
		if ($owner_title != "")
			$root->appendChild($doc->createElement("owner-title", $owner_title));
		if ($owner_surname != "")
			$root->appendChild($doc->createElement("owner-surname", $owner_surname));
		if ($owner_firstname != "")
			$root->appendChild($doc->createElement("owner-firstname", $owner_firstname));
		if ($owner_address != "")
			$root->appendChild($doc->createElement("owner-address", $owner_address));
		if ($owner_postcode != "")
			$root->appendChild($doc->createElement("owner-postcode", $owner_postcode));
		if ($owner_city != "")
			$root->appendChild($doc->createElement("owner-city", $owner_city));
		if ($profile_name != "")
			$root->appendChild($doc->createElement("profile-name", $profile_name));
		}

	if (!empty($params))
		{
		$params_el = $doc->createElement("params");
		foreach ($params as $p)
			{
			if ($p != "")
				$params_el->appendChild($doc->createElement("name", $p));
			}
		$root->appendChild($params_el);
		}

	// LIBXML_NOEMPTYTAG: leere Elemente (z.B. owner-title ohne Wert) werden als
	// <tag></tag> statt <tag/> geschrieben - rein vorsorglich, falls die
	// Geraete-/scil-vIP-seitige Verarbeitung Self-Closing-Tags nicht wie ein
	// vollwertiger XML-Parser behandelt.
	return $doc->saveXML(null, LIBXML_NOEMPTYTAG);
	}


//Geraete, die laut scil vIP Interface-Doku (Kap. 5.2.2 "Import") ein per XML
//gesendetes <lab-request> tatsaechlich als Auftrag uebernehmen, mit den dort
//je Geraet dokumentierten Profil-/Parameter-Regeln. WICHTIG: das ist eine
//andere (kleinere) Liste als die Geraete-Tabelle in Kap. 2 - manche
//bidirektionalen Geraete liefern zwar Ergebnisse per order-no zurueck (z.B.
//HT5, Element HT5+), akzeptieren aber keinen per XML gesendeten Auftrag und
//fehlen deshalb hier bewusst.
//
//profil_erlaubt/parameter_erlaubt: ob dieses Element im lab-request ueberhaupt
//gesendet werden darf. profil_pflicht: Profil zwingend erforderlich (kein
//Parameter-Fallback moeglich). profil_oder_parameter_pflicht: mindestens
//eines von beidem noetig (Sonderfall element RCX/RC3X, siehe Fussnote 2 der
//Doku).
function scilvip_order_devices()
	{
	return array(
		"SamsungPT10V" => array("bezeichnung" => "Element DC",
					"profil_erlaubt" => true, "profil_pflicht" => true, "parameter_erlaubt" => false),
		"FdcNx500i"    => array("bezeichnung" => "FDC NX500i",
					"profil_erlaubt" => true, "profil_pflicht" => false, "parameter_erlaubt" => true),
		"Global240"    => array("bezeichnung" => "scil VitroVet",
					"profil_erlaubt" => false, "profil_pflicht" => false, "parameter_erlaubt" => true),
		"SkylaVB1"     => array("bezeichnung" => "Element RCX",
					"profil_erlaubt" => true, "profil_pflicht" => false, "parameter_erlaubt" => true,
					"profil_oder_parameter_pflicht" => true),
		"SkylaRC3X"    => array("bezeichnung" => "Element RC3X",
					"profil_erlaubt" => true, "profil_pflicht" => false, "parameter_erlaubt" => true,
					"profil_oder_parameter_pflicht" => true),
		"SMT100"       => array("bezeichnung" => "Element RC",
					"profil_erlaubt" => true, "profil_pflicht" => true, "parameter_erlaubt" => false),
		"IPlus"        => array("bezeichnung" => "Element I+",
					"profil_erlaubt" => true, "profil_pflicht" => true, "parameter_erlaubt" => false),
		"FdcNx600"     => array("bezeichnung" => "Element CM XT",
					"profil_erlaubt" => true, "profil_pflicht" => false, "parameter_erlaubt" => true),
		"EuroLyserAstm" => array("bezeichnung" => "Eurolyser (bidirektional)",
					"profil_erlaubt" => true, "profil_pflicht" => true, "parameter_erlaubt" => false),
		);
	}


//Erwartete(r) Dateisystemtyp(en) der scilrequestsdir/scilresultsdir-Mounts (vs_config
//"scilvip_mount_fstype", siehe tools/sql/2026-09-07_scilvip_mount_fstype.sql), als
//Kleinbuchstaben-Array. Kommagetrennt, da z.B. `mount`/fstab bei einer CIFS-Freigabe
//immer "cifs" zeigt, `stat -f -c %T` (das die eigentliche Pruefung unten nutzt) je nach
//ausgehandeltem SMB-Protokoll aber "cifs" (SMB1) oder "smb2" (SMB2/SMB3, z.B. bei
//"vers=3.0" in der Mount-Unit) liefert - ein einzelner fest erwarteter Wert traf bei
//SMB2/3-Freigaben nie zu und meldete dadurch eine intakte Freigabe faelschlich als
//getrennt (live beobachtet 2026-09-08, "smb2" statt des konfigurierten "cifs").
//Leer/nicht konfiguriert = Pruefung deaktiviert - so bleiben Installationen ohne die
//CIFS-Freigabe aus docs/scilvip-cifs-mount.md (z.B. lokale Entwicklung/Tests)
//unveraendert.
function scilvip_erwartete_mount_fstypen()
	{
	if (!defined("scilvip_mount_fstype"))
		return array();
	$typen = array_filter(array_map("trim", explode(",", scilvip_mount_fstype)));
	return array_map("strtolower", $typen);
	}

//Prueft, ob scilrequestsdir/scilresultsdir tatsaechlich auf einen der per
//scilvip_erwartete_mount_fstypen() konfigurierten Dateisystemtypen gemountet sind
//(z.B. "cifs"/"smb2") - nicht nur, ob is_dir()/is_writable() etwas liefern.
//Hintergrund: Fehlt beim Container-Start der Host-Mount /mnt/scilvip (z.B.
//weil das scil-vIP-Notebook nicht erreichbar/ausgeschaltet ist), legt Docker
//fuer den Bind-Mount automatisch einen leeren lokalen Ersatzordner an -
//is_dir()/file_put_contents() liefern dann klaglos "Erfolg", obwohl der
//Auftrag nie beim scil-vIP-Rechner ankommt (siehe "Reihenfolge-Abhaengigkeit"
//in docs/scilvip-cifs-mount.md). `stat -f` liefert den tatsaechlich
//gemounteten Dateisystemtyp und folgt dabei auch durch den Docker-Bind-Mount
//hindurch.
function scilvip_mount_ok(&$problem = null)
	{
	$problem = "";
	$erwartet = scilvip_erwartete_mount_fstypen();
	if (count($erwartet) === 0)
		return true;

	foreach (array("Auftrags-Verzeichnis" => scilrequestsdir, "Ergebnis-Verzeichnis" => scilresultsdir) as $label => $dir)
		{
		$dir = rtrim($dir, "/");
		if (!is_dir($dir))
			{
			$problem = $label . " (" . $dir . ") nicht vorhanden.";
			return false;
			}
		$typ = strtolower(trim((string)@shell_exec("stat -f -c %T " . escapeshellarg($dir) . " 2>/dev/null")));
		if (!in_array($typ, $erwartet, true))
			{
			$problem = "Die scil-vIP-Freigabe ist nicht eingebunden (" . $label . " " . $dir .
					" zeigt auf einen lokalen Ersatzordner statt auf die Netzwerkfreigabe). " .
					"Bitte pruefen, ob das scil-vIP-Notebook laeuft und im Netzwerk erreichbar ist.";
			return false;
			}
		}
	return true;
	}


//legt einen offenen Laborauftrag in vs_laborus an, schreibt das Request-XML nach
//scilrequestsdir und liefert die dabei vergebene order-no zurueck (oder null bei Fehler,
//dann steht die Fehlermeldung in &$error). Validiert vorher gegen scilvip_order_devices(),
//damit kein XML fuer ein Geraet erzeugt wird, das laut Interface-Doku gar keinen
//Auftrags-Import unterstuetzt oder das Profil/Parameter in der falschen Kombination bekommt.
function scilvip_send_order($db, $behandlung_id, $patient_id, $device, $species_id, $description, $profile_name, $params, &$error, &$error_code = null)
	{
	$error = "";
	$error_code = "";

	//Erst den Mount pruefen, bevor ueberhaupt ein vs_laborus-Eintrag angelegt
	//wird - sonst muesste er bei fehlgeschlagenem Mount wieder geloescht
	//werden (siehe Kommentar weiter unten beim XML-Schreiben).
	if (!scilvip_mount_ok($mount_problem))
		{
		$error = $mount_problem;
		$error_code = "mount_write_failed";
		return null;
		}

	$devices = scilvip_order_devices();
	if (!isset($devices[$device]))
		{
		$error = "Geraet \"" . $device . "\" unterstuetzt laut scil vIP Schnittstellenbeschreibung keinen Laborauftrag per Import.";
		return null;
		}
	$info = $devices[$device];

	if ($profile_name != "" and !$info["profil_erlaubt"])
		{
		$error = $info["bezeichnung"] . " unterstuetzt kein Profil, nur einzelne Parameter.";
		return null;
		}
	if (!empty($params) and !$info["parameter_erlaubt"])
		{
		$error = $info["bezeichnung"] . " unterstuetzt keine einzelnen Parameter, nur ein Profil.";
		return null;
		}
	if ($info["profil_pflicht"] and $profile_name == "")
		{
		$error = "Fuer " . $info["bezeichnung"] . " ist ein Profil zwingend erforderlich.";
		return null;
		}
	if (($info["profil_oder_parameter_pflicht"] ?? false) and $profile_name == "" and empty($params))
		{
		$error = "Fuer " . $info["bezeichnung"] . " muss entweder ein Profil oder mindestens ein Parameter angegeben werden.";
		return null;
		}

	$db->query_params("insert into vs_laborus (behandlung_id,patient_id,bezeichnung,labor,datum,scil_device) " .
				"values ($1,$2,$3,$4,$5,$6) returning laborus_id",
				array($behandlung_id, $patient_id, "scil vIP Auftrag: " . $description, "scil vIP", today("yyyy-mm-dd"), $device));
	$row = $db->fetch_row();
	$db->free_result();
	if (!$row)
		{
		$error = "Auftrag konnte nicht angelegt werden.";
		return null;
		}
	$laborus_id = $row[0];
	//rein numerisch (kein "VS"-Praefix mehr): scil vIP muss dafuer im Assignment
	//Mode auf "External Lab Request-ID" stehen (Kap. 5.2.2 der Interface-Doku),
	//sonst wird die zurueckgelieferte order-no beim Ergebnis nicht erkannt.
	$order_no = (string)$laborus_id;

	$db->query_params("update vs_laborus set scil_order_no = $1 where laborus_id = $2", array($order_no, $laborus_id));
	$db->free_result();

	//alles hier zusaetzlich Mitgegebene (patient-no/owner-no als unsere eigenen IDs,
	//der Rest aus vs_besitzer) steht laut Doku (Kap. 5.2.2 Logical Structure) fuer
	//das Matching auf scil-vIP-Seite bzw. deren Ausdruck/UI zur Verfuegung.
	$db->query_params("select b.besitzer_id, b.titel, b.name, b.vorname, b.strasse, b.plz, b.wohnort, p.name " .
				"from vs_patient p join vs_besitzer b on b.besitzer_id = p.besitzer_id where p.patient_id = $1",
				array($patient_id));
	$row_bp = $db->fetch_row();
	$db->free_result();
	$patient_no      = (string)$patient_id;
	$owner_no        = $row_bp ? (string)$row_bp[0] : "";
	$owner_title     = $row_bp ? $row_bp[1] : "";
	$owner_surname   = $row_bp ? $row_bp[2] : "";
	$owner_firstname = $row_bp ? $row_bp[3] : "";
	$owner_address   = $row_bp ? $row_bp[4] : "";
	$owner_postcode  = $row_bp ? $row_bp[5] : "";
	$owner_city      = $row_bp ? $row_bp[6] : "";
	$patient_name    = $row_bp ? $row_bp[7] : "";

	$xml   = scilvip_build_request_xml($device, $order_no, $species_id, $description,
				$patient_no, $patient_name, $owner_no, $owner_title, $owner_surname, $owner_firstname,
				$owner_address, $owner_postcode, $owner_city, $profile_name, $params);
	$fname = scilrequestsdir . $device . "_" . $order_no . ".xml";
	if (file_put_contents($fname, $xml) === false)
		{
		// Zeile wieder loeschen, damit bei fehlgeschlagenem XML-Schreiben kein
		// verwaister vs_laborus-Eintrag ohne jemals gesendeten Auftrag stehen
		// bleibt - sonst legt ein Retry nach erfolgreichem Remount pro
		// Versuch einen weiteren Auftrag an, waehrend der/die vorherigen als
		// Leichen im Labor-Reiter haengen bleiben.
		$db->query_params("delete from vs_laborus where laborus_id = $1", array($laborus_id));
		$db->free_result();
		$error = "Auftrags-XML konnte nicht geschrieben werden (" . $fname . "). Schreibrechte auf " . scilrequestsdir . " pruefen.";
		$error_code = "mount_write_failed";
		return null;
		}

	return $order_no;
	}


//Pfade fuer die Trigger-/Status-Dateien des Host-seitigen CIFS-Remounts
//(siehe docs/scilvip-cifs-mount.md, Abschnitt "Automatischer Remount ueber
//die Karteikarte"). Bewusst im Parent-Verzeichnis von scilrequestsdir/
//scilresultsdir, NICHT in einem der beiden CIFS-Mounts selbst - die sind bei
//genau dem Fehler, den dieser Mechanismus beheben soll, evtl. gar nicht
//eingehaengt und damit nicht sicher beschreibbar.
function scilvip_remount_trigger_file()
	{
	return dirname(rtrim(scilrequestsdir, "/")) . "/.remount-request";
	}

function scilvip_remount_result_file()
	{
	return dirname(rtrim(scilrequestsdir, "/")) . "/.remount-result";
	}

//Stoesst per Trigger-Datei den Host-seitigen Remount an (systemd Path-Unit
//scilvip-remount.path faengt die Datei ab, siehe docs/scilvip-cifs-mount.md).
//Cooldown verhindert, dass wiederholtes Klicken den Host mit
//Remount-/CIFS-Verbindungsversuchen flutet.
function scilvip_request_remount()
	{
	$trigger = scilvip_remount_trigger_file();
	$result  = scilvip_remount_result_file();

	if (file_exists($trigger))
		{
		return array("status" => "pending", "message" => "Verbindungsversuch laeuft bereits.");
		}

	if (file_exists($result))
		{
		$age = time() - filemtime($result);
		if ($age < 15)
			{
			return array("status" => "cooldown", "message" => "Bitte kurz warten - letzter Versuch ist erst " . $age . "s her.");
			}
		}

	if (file_put_contents($trigger, json_encode(array("requested_at" => date("c")))) === false)
		{
		return array("status" => "error", "message" => "Trigger-Datei konnte nicht geschrieben werden - Verzeichnisrechte auf " . dirname($trigger) . " pruefen.");
		}
	return array("status" => "pending", "message" => "Verbindungsaufbau angestossen.");
	}

//Liefert das Ergebnis des zuletzt (oder gerade laufenden) Remount-Versuchs
//fuer das Polling aus der Karteikarte. Das Ergebnis-JSON wird vom
//Host-Skript integrationen/scilvip/remount.sh geschrieben (Format: status/time/message).
function scilvip_remount_status()
	{
	if (file_exists(scilvip_remount_trigger_file()))
		{
		return array("status" => "pending");
		}
	$result = scilvip_remount_result_file();
	if (!file_exists($result))
		{
		return array("status" => "unknown", "message" => "Noch kein Verbindungsversuch protokolliert.");
		}
	$data = json_decode(file_get_contents($result), true);
	return is_array($data) ? $data : array("status" => "unknown");
	}

?>
