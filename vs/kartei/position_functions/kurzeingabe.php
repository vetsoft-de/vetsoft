<?php
// Kurz- und Volltexteingabe auswerten. Teil von ../position_functions.php, nur von dort eingebunden.
if (!defined('POSITION_FUNCTIONS')) { http_response_code(404); exit; }


function analyze_kurz($db, $text, &$typ, &$menge, &$id, &$tp)
	{
	$error  = "";
	$tp     = 0;
	$firsts = array(
		"L",
		"M",
		"A",
		"I",
		"F",
		"R",
		"S",
		"V",
		"W"
	);
	$med    = array(
		"M",
		"A"
	);
	$t      = ucfirst($text); //1. Buchstabe gross
	$t      = chunk_split($t); //string->array
	if (in_array($t[0], $firsts))
		{
		//1. Buchstabe stimmt
		$typ = $t[0];
		//Dezimalzahlen nur bei Medikamenten/Abgabe
		if (in_array($typ, $med))
			$zahl = array(
				"1",
				"2",
				"3",
				"4",
				"5",
				"6",
				"7",
				"8",
				"9",
				"0",
				","
			);
		else
			$zahl = array(
				"1",
				"2",
				"3",
				"4",
				"5",
				"6",
				"7",
				"8",
				"9",
				"0"
			);
		$i = 1; //1.Zeichen nach der Typangabe
		while (in_array($t[$i], $zahl))
			$i++;
		if ($i > 1)
			{
			//Mengenangabe vorhanden;
			$z     = substr($t, 1, $i - 1);
			$menge = $z;
			$kurz  = rtrim(substr($t, $i));
			}
		else
			{
			$kurz  = rtrim(substr($t, $i));
			$menge = 1;
			}
		//----------------------aus kurz die id bestimmen----------
		switch ($typ)
		{
			case "L":
				//Leistung 
				$db->query_params("select leistung_id from vs_leistung where kurz = $1", array($kurz));
				if ($db->num_rows() < 1)
					$error = "Leistung nicht gefunden ($kurz)";
				else
					{
					$row = $db->fetch_row();
					$id  = $row[0];
					$db->free_result();
					}
				break;
			case "M":
				//Medikament 
				$db->query_params("select medikament_id from vs_medikament where kurz = $1 and verfuegbar = '1' and bezeichnung is not null and btrim(bezeichnung) <> '' ", array($kurz));
				if ($db->num_rows() < 1) //vielleicht Kuerzel fuer Teilabgabe
					{
					$db->free_result();
					$db->query_params("select medikament_id from vs_medikament where t_kurz = $1 and verfuegbar = '1' and t_bezeichnung is not null and btrim(t_bezeichnung) <> ''  ", array($kurz));
					if ($db->num_rows() < 1)
						$error = "Medikament nicht gefunden ($kurz)";
					else
						{
						$tp  = 1;
						$row = $db->fetch_row();
						$id  = $row[0];
						$db->free_result();
						}
					}
				else
					{
					$row = $db->fetch_row();
					$id  = $row[0];
					$db->free_result();
					}
				break;
			case "A":
				//Medikament zur Abgabe
				$db->query_params("select medikament_id from vs_medikament where kurz = $1 and verfuegbar = '1' and bezeichnung is not null and btrim(bezeichnung) <> '' ", array($kurz));
				if ($db->num_rows() < 1) //vielleicht Kuerzel fuer Teilabgabe
					{
					$db->free_result();
					$db->query_params("select medikament_id from vs_medikament where t_kurz = $1 and verfuegbar = '1' and t_bezeichnung is not null and btrim(t_bezeichnung) <> '' ", array($kurz));
					if ($db->num_rows() < 1)
						$error = "Medikament nicht gefunden ($kurz)";
					else
						{
						$tp  = 1;
						$row = $db->fetch_row();
						$id  = $row[0];
						$db->free_result();
						}
					}
				else
					{
					$row = $db->fetch_row();
					$id  = $row[0];
					$db->free_result();
					}
				break;
			
			case "F":
				//Futter 
				$db->query_params("select futter_id from vs_futter where kurz = $1", array($kurz));
				if ($db->num_rows() < 1)
					$error = "Futtermuttel nicht gefunden ($kurz)";
				else
					{
					$row = $db->fetch_row();
					$id  = $row[0];
					$db->free_result();
					}
				break;
			case "I":
				//Futter 
				$db->query_params("select impfung_id from vs_impfung where kurz = $1  and verfuegbar = '1' ", array($kurz));
				if ($db->num_rows() < 1)
					$error = "Impfung nicht gefunden ($kurz)";
				else
					{
					$row = $db->fetch_row();
					$id  = $row[0];
					$db->free_result();
					}
				break;
			case "R":
				//Futter 
				$db->query_params("select fremdleistung_id from vs_fremdleistung where kurz = $1", array($kurz));
				if ($db->num_rows() < 1)
					$error = "Fremleistung nicht gefunden ($kurz)";
				else
					{
					$row = $db->fetch_row();
					$id  = $row[0];
					$db->free_result();
					}
				break;
			case "V":
				//Futter 
				$db->query_params("select verbrauchsmaterial_id from vs_verbrauchsmaterial where kurz = $1", array($kurz));
				if ($db->num_rows() < 1)
					$error = "Verbrauchsmaterial nicht gefunden ($kurz)";
				else
					{
					$row = $db->fetch_row();
					$id  = $row[0];
					$db->free_result();
					}
				break;
			case "W":
				//Waren, Shop-Artikel
				$db->query_params("select waren_id from vs_waren where kurz = $1", array($kurz));
				if ($db->num_rows() < 1)
					$error = "Abgabewaren nicht gefunden ($kurz)";
				else
					{
					$row = $db->fetch_row();
					$id  = $row[0];
					$db->free_result();
					}
				break;
			case "S":
				//Standardbehandlung 
				$db->query_params("select standard_id from vs_standard where kurz = $1", array($kurz));
				if ($db->num_rows() < 1)
					$error = "Standardbehandlung nicht gefunden ($kurz)";
				else
					{
					$row = $db->fetch_row();
					$id  = $row[0];
					$db->free_result();
					}
				break;
		}
		//--------------------------------
		}
	else
		$error = "Falscher Typ (" . $t[0] . "). M&ouml;glich sind L,M,A,I,F,R,V,W";
	return $error;
	}


function analyze_all($db, $text, &$typ, &$menge, &$sql, &$tp)
	{
	$error  = "";
	$tp     = 0;
	$firsts = array(
		"m",
		"M",
		"A",
		"a",
		"l",
		"i",
		"F",
		"f",
		"r",
		"s",
		"v",
		"w"
	);
	$med    = array(
		"M",
		"A",
		"m",
		"a"
	);
	//$t=ucfirst($text);//1. Buchstabe gross
	$t      = $text;
	$t      = chunk_split($t); //string->array
	if (in_array($t[0], $firsts))
		{
		//1. Buchstabe stimmt
		$typ = $t[0];
		//Dezimalzahlen nur bei Medikamenten/Abgabe
		if (in_array($typ, $med))
			$zahl = array(
				"1",
				"2",
				"3",
				"4",
				"5",
				"6",
				"7",
				"8",
				"9",
				"0",
				","
			);
		else
			$zahl = array(
				"1",
				"2",
				"3",
				"4",
				"5",
				"6",
				"7",
				"8",
				"9",
				"0"
			);
		$i = 1; //1.Zeichen nach der Typangabe
		while (in_array($t[$i], $zahl))
			$i++;
		if ($i > 1)
			{
			//Mengenangabe vorhanden;
			$z        = substr($t, 1, $i - 1);
			$menge    = $z;
			$all_text = rtrim(substr($t, $i));
			}
		else
			{
			$all_text = rtrim(substr($t, $i));
			$menge    = 1;
			}
		//----------------------aus kurz die id bestimmen----------
		switch ($typ)
		{
			case "l":
				//Leistung 
				$sql = "select leistung_id,bezeichnung from vs_leistung where bezeichnung like $1";
				break;
			case "M":
				//Medikament(OP, Angewendet)  
				$sql = "select medikament_id,bezeichnung from vs_medikament where bezeichnung like $1 and verfuegbar = '1' and bezeichnung is not null and btrim(bezeichnung) <> ''";
				break;
			
			case "m":
				//Medikament(Angewendet,Teilpackung)  
				$tp  = 1;
				$sql = "select medikament_id,bezeichnung from vs_medikament where bezeichnung like $1 and verfuegbar = '1' and t_bezeichnung is not null and btrim(t_bezeichnung) <> ''";
				break;
			
			case "A":
				//Medikament zur Abgabe (OP)
				$sql = "select medikament_id,bezeichnung from vs_medikament where bezeichnung like $1 and verfuegbar = '1' and bezeichnung is not null and btrim(bezeichnung) <> ''";
				break;
			
			case "a":
				//Medikament zur Abgabe (Teilpackung)
				$tp  = 1;
				$sql = "select medikament_id,bezeichnung from vs_medikament where bezeichnung like $1 and verfuegbar = '1' and t_bezeichnung is not null and btrim(t_bezeichnung) <> ''";
				break;
			
			case "F":
				//Futter OP 
				$sql = "select futter_id,bezeichnung from vs_futter where bezeichnung like $1";
				break;
			
			case "f":
				//Futter Teilmenge
				$tp  = 1;
				$sql = "select futter_id,bezeichnung from vs_futter where bezeichnung like $1";
				
				break;
			case "i":
				//Impfung
				$sql = "select impfung_id,bezeichnung from vs_impfung where bezeichnung like $1 and verfuegbar = '1' and bezeichnung is not null and btrim(bezeichnung) <> ''";
				break;
			case "r":
				//Fremdleistung 
				$sql = "select fremdleistung_id,bezeichnung from vs_fremdleistung where bezeichnung like $1";
				break;
			case "v":
				//Verbrauchsmaterial 
				$sql = "select verbrauchsmaterial_id,bezeichnung from vs_verbrauchsmaterial where bezeichnung like $1";
				break;
			case "w":
				//Verbrauchsmaterial 
				$sql = "select waren_id,bezeichnung from vs_waren where bezeichnung like $1";
				break;
			case "s":
				//Standardbehandlung 
				$sql = "select standard_id,bezeichnung from vs_standard where bezeichnung like $1";
				break;
		}
		//noch abklaeren, ob passende Eintraege zu finden sind 
		$db->query_params($sql, array("%" . $all_text . "%"));
		// Der Aufrufer fuehrt $sql per Listbox erneut aus und bekommt die sicher expandierte Fassung.
		$sql = $db->sql;
		if ($db->num_rows() < 1)
			$error = "Keinen passenden Eintrag zu \"$all_text\" gefunden";
		$db->free_result();
		//--------------------------------
		}
	else
		$error = "Falscher Typ (" . $t[0] . "). Erlaubt sind: l,M,m,A,a,i,F,f,r,v,w";
	
	return $error;
	}


function insert_from_kurz($db, $typ, $menge, $id, $tp, $faktor, $patient_id, $behandlung_id)
	{
	//error_log('vetsoftdebugtrick: in insert_from_kurz Variablenwert behandlung_id ist: ' . $behandlung_id);
	
	switch ($typ)
	{
		case "M":
			$warnung = insert_medikament($db, $typ, $menge, $id, $tp, $patient_id, $behandlung_id);
			break;
		
		case "A":
			$warnung = insert_medikament($db, $typ, $menge, $id, $tp, $patient_id, $behandlung_id);
			break;
		case "L":
			insert_leistung($db, $typ, $menge, $id, $patient_id, $behandlung_id, $faktor);
			break;
		case "I":
			insert_impfung($db, $typ, $menge, $id, $patient_id, $behandlung_id);
			break;
		case "F":
			insert_futter($db, $typ, $menge, $id, $tp, $patient_id, $behandlung_id);
			break;
		case "R":
			insert_fremdleistung($db, $typ, $menge, $id, $patient_id, $behandlung_id);
			break;
		case "V":
			insert_verbrauchsmaterial($db, $typ, $menge, $id, $patient_id, $behandlung_id);
			break;
		case "W":
			insert_waren($db, $typ, $menge, $id, $patient_id, $behandlung_id);
			break;
		case "S":
			$warnung = insert_standard($db, $typ, $menge, $id, $patient_id, $behandlung_id, $faktor);
			break;
	}
	if (!isset($warung))
		$warnung = "nur so finden wir es raus ... was var warnung ist";
	return $warnung;
	}
