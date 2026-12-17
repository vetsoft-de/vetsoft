<?php
/*
 *      behandlung_position_lib.php
 *      Preis-/Positionsberechnung fuer Behandlungspositionen
 *      (vs_behposition): Kernrechenfunktion berechne_position(),
 *      Summenaktualisierung behandlung_summe() sowie die insert_*()-
 *      Funktionen, die aus Katalog-Eintraegen (Medikament/Leistung/
 *      Impfung/Futter/Fremdleistung/Verbrauchsmaterial/Waren/Standard)
 *      eine vs_behposition-Zeile anlegen.
 *
 *      2026-08-10: aus kartei/position_functions.php ausgelagert (siehe
 *      dort). Grund: karteikarte-api.php braucht genau diese 10
 *      Funktionen (nicht die uebrigen ~20 in position_functions.php,
 *      die reine Klassik-Seiten-Rendering-Funktionen sind wie
 *      behandlungleiste()/show_behposition()/analyze_kurz() etc.) -
 *      damit haengt der neue Code nicht mehr an einer Klassik-Datei.
 *      Verifiziert: keine der 10 Funktionen ruft eine der in
 *      position_functions.php verbliebenen Funktionen auf (sauber
 *      abgeschlossener Block). position_functions.php selbst bindet
 *      diese Datei per include_once ein, damit ihre eigenen
 *      verbliebenen Funktionen (v.a. insert_from_kurz()) weiterhin
 *      Zugriff darauf haben.
 *
 *      insert_medikament()/insert_leistung() nutzen "global $user_id" -
 *      Aufrufer muessen das vorher setzen (karteikarte-api.php tut
 *      das bereits aus $perm['user_id'], siehe dortiger Kommentar).
 */

include_once __DIR__ . '/../vs_lib/lagerbestand_lib.php';

function berechne_position(&$menge, &$mwst, &$einzelpreis, &$netto, &$brutto, &$betragmwst, $typ = "", $faktor = "1.0", &$epreis = 0)
	{
	$e = "";
	if ($typ != "L")
		$faktor = "1.0"; //Faktor gilt nur bei Leistungen	
	if ($faktor > 3)
		$e = "Der GOT-Höchstsatz von 3 wurde überschritten";
	if ($faktor < 1)
		$e = "Der GOT-Mindestsatz von 1 wurde unterschritten";
	
	if ($brutto == 0)
		{
		if ($netto == 0)
			{
			$einzelpreis = floatval($einzelpreis) * floatval($faktor);
			$netto       = floatval($menge) * floatval($einzelpreis);
			$betragmwst  = floatval($netto) * floatval($mwst) / 100;
			$brutto      = floatval($netto) + floatval($betragmwst);
			}
		else //Netto vorgegeben,Faktor ohne Belang
			{
			if ($menge == 0)
				$menge = 1; //sonst division durch 0
			$einzelpreis = floatval($netto) / floatval($menge);
			$betragmwst  = floatval($netto) * floatval($mwst) / 100;
			$brutto      = floatval($netto) + floatval($betragmwst);
			}
		}
	else //Brutto vorgegeben,
		{
		if ($netto == 0) //rueckwaerts rechnen, Faktor ohne Belang
			{
			if ($menge == 0)
				$menge = 1; //sonst division durch 0
			$netto       = $brutto / (1 + ($mwst / 100));
			$einzelpreis = $netto / $menge;
			$betragmwst  = $netto * $mwst / 100;
			}
		else //alle Zahlen vorgegeben, von links nach rechts  berechnen
			{
			$einzelpreis = floatval($einzelpreis) * floatval($faktor);
			$netto       = floatval($menge) * floatval($einzelpreis);
			$betragmwst  = floatval($netto) * floatval($mwst) / 100;
			$brutto      = floatval($netto) + floatval($betragmwst);
			}
		}
	$epreis = floatval($menge) * floatval($epreis);
	return $e;
	}

function behandlung_summe($db, $behandlung_id)
	{
	$behbrutto        = "0.00";
	$behnetto         = "0.00";
	$brutto_b         = "0.00";
	$brutto_a         = "0.00";
	$bezahlt          = "0";
	$brutto_abgabemed = "0.00";
	
	$db->query_params("select  behposition_id from vs_behposition where behandlung_id=$1", [(string)$behandlung_id]);
	if ($db->num_rows() > 0)
		{
		$db->free_result();
		$db->query_params("select sum(brutto),sum(netto) from vs_behposition where behandlung_id=$1", [(string)$behandlung_id]);
		$row       = $db->fetch_row();
		$behbrutto = $row[0];
		$behnetto  = $row[1];
		$db->free_result();
		$mwst = A;
		$mwst = ctp($mwst);
		$db->query_params("select sum(brutto) from vs_behposition where behandlung_id=$1 and mwst=$2", [(string)$behandlung_id, (string)$mwst]);
		$row      = $db->fetch_row();
		$brutto_a = $row[0];
		if ($brutto_a == "")
			$brutto_a = "0.00";
		$db->free_result();
		$mwst = B;
		$mwst = ctp($mwst);
		$db->query_params("select sum(brutto) from vs_behposition where behandlung_id=$1 and mwst=$2", [(string)$behandlung_id, (string)$mwst]);
		if ($db->num_rows() > 0)
			{
			$row      = $db->fetch_row();
			$brutto_b = $row[0];
			if ($brutto_b == "")
				$brutto_b = "0.00";
			}
		$db->free_result();
		
		//TODO Waren/Shopartikel muessten auch noch hier rein
		
		//neu Aufteilung Apotheke / Nicht Apotheke   fuer Praxen mit getrennter Apothekenfuehrung
		//Abgabepraeparate
		$db->query_params("select sum(brutto) from vs_behposition where behandlung_id=$1 and typ='A'", [(string)$behandlung_id]);
		if ($db->num_rows() > 0)
			{
			$row              = $db->fetch_row();
			$brutto_abgabemed = $row[0];
			if ($brutto_abgabemed == "")
				$brutto_abgabemed = "0.00";
			}
		$db->free_result();
		
		//Waren
		$db->query_params("select sum(brutto) from vs_behposition where behandlung_id=$1 and typ='W'", [(string)$behandlung_id]);
		if ($db->num_rows() > 0)
			{
			$row          = $db->fetch_row();
			$brutto_waren = $row[0];
			if ($brutto_waren == "")
				$brutto_waren = "0.00";
			}
		$db->free_result();
		//  NEU! Waren gehören wie Abgabemediokamente zur Gruppe MWST A  der Abgabegesellschaft
		$brutto_abgabemed += $brutto_waren;
		}
	
	$db->query_params("select sum(betrag) from vs_bezahlt where behandlung_id=$1", [(string)$behandlung_id]);
	$bezahlt = "0.00";
	if ($db->num_rows() > 0)
		{
		$row = $db->fetch_row();
		if ($row[0] != "")
			$bezahlt = $row[0];
		$offen = $behbrutto - $bezahlt;
		}
	$db->free_result();

	// Ausgebuchte Restforderung (vs_ausbuchung, TSE Phase 3) mindert "offen",
	// ist aber KEINE Zahlung - vs_behandlung.bezahlt bleibt unveraendert.
	// Ohne die Tabelle (Migration noch nicht eingespielt) wie bisher.
	static $hatAusbuchung = null;
	if ($hatAusbuchung === null)
		{
		$db->query("SELECT to_regclass('vs_ausbuchung') IS NOT NULL");
		$hatAusbuchung = (($db->fetch_row()[0] ?? 'f') === 't');
		$db->free_result();
		}
	if ($hatAusbuchung)
		{
		$db->query_params("SELECT COALESCE(SUM(betrag), 0) FROM vs_ausbuchung WHERE behandlung_id = $1", [(int)$behandlung_id]);
		$ausgebucht = (float)($db->fetch_row()[0] ?? 0);
		$db->free_result();
		if ($ausgebucht != 0)
			$offen = round($behbrutto - $bezahlt - $ausgebucht, 2);
		}
	//epreis
	$db->query_params("select sum(epreis) from vs_behposition where behandlung_id=$1 ", [(string)$behandlung_id]);
	if ($db->num_rows() > 0)
		{
		$row      = $db->fetch_row();
		$s_epreis = $row[0];
		if ($s_epreis == "")
			$s_epreis = "0.00";
		}
	$db->free_result();
	
	$betragmwst = $behbrutto - $behnetto;
	$db->query_params("update vs_behandlung set" .
				" brutto=$1, " .
				" netto=$2, " .
				" brutto_a=$3," .
				" brutto_b=$4, " .
				" brutto_abgabemed=$5, " .
				" bezahlt=$6, " .
				" offen=$7, " .
				" epreis=$8, " .
				" betragmwst=$9 " .
				" where behandlung_id=$10", [(string)$behbrutto, (string)$behnetto, (string)$brutto_a, (string)$brutto_b, (string)$brutto_abgabemed, (string)$bezahlt, (string)$offen, (string)$s_epreis, (string)$betragmwst, (string)$behandlung_id]);
	$db->free_result();
	}




function insert_medikament($db, $typ, $menge, $id, $tp, $patient_id, $behandlung_id)
	{
	global $user_id;
	$db->query_params("Select bezeichnung,t_bezeichnung,preis,t_vk,warnhinweis,kommentar,t_kommentar, " .
				" rechbezeichnung,t_rechbezeichnung,min_menge,epreis,t_ek from vs_medikament where medikament_id=$1 and verfuegbar='1' FOR UPDATE", [(string)$id]);
	$row   = $db->fetch_row();
	if (!$row) {
		$db->free_result();
		return null;
	}
	if (trim((string)$row[$tp == 1 ? 1 : 0]) === '') {
		$db->free_result();
		return null;
	}
	$menge = ctp($menge);
	if ($tp == 1) //Teilabgabe
		{
		$bezeichnung     = $row[1];
		//Neu! Rechbezeichnung
		$rechbezeichnung = $row[8];
		if ($rechbezeichnung == "")
			$rechbezeichnung = $bezeichnung;
		$einzelpreis = $row[3];
		$comment     = $row[6];
		$min_menge   = $row[9];
		$epreis      = $row[11];
		//Falls Mindestmenge  > 1 dann immer die Mengenangaben aufrunden
		//1,5 wird zu 2 etc um z.B. Berechnung von 1,5 Ampullen zu Vermeiden
		if ($min_menge > 0)
			$menge = ceil($menge);
		//beim Unterschreiten der Mindestmenge diese als Menge einsetzen   
		if ($menge < $min_menge)
			$menge = $min_menge;
		}
	else // Abgabe OP
		{
		$bezeichnung     = $row[0];
		//Neu! Rechbezeichnung
		$rechbezeichnung = $row[7];
		if ($rechbezeichnung == "")
			$rechbezeichnung = $bezeichnung;
		$einzelpreis = $row[2];
		$epreis      = $row[10];
		$comment     = $row[5];
		$tp          = 0; //wenn nicht 1 dann 0 
		}
	if (!lagerbestand_reicht($db, 'medikament', (int)$id, (float)$menge, (bool)$tp)) {
		$db->free_result();
		return null;
	}
	$db->free_result();
	$faktor      = $id; //Feld Faktor wird zum Abspeichern der medikament_id missbraucht, wegen Bilanzierung
	$ziffer      = $tp; //Feld Ziffer wird zum Abspeichern der Teilpackung / Nicht Teilpackung  missbraucht, wegen Bilanzierung
	$mwst        = A;
	$mwst        = ctp($mwst);
	$einzelpreis = ctp($einzelpreis);
	$netto       = "0.0";
	$brutto      = "0.0";
	$betragmwst  = "0.0";
	berechne_position($menge, $mwst, $einzelpreis, $netto, $brutto, $betragmwst, $typ, 1, $epreis);
	$db->query_params("Insert into vs_behposition (patient_id,behandlung_id,typ,menge,faktor,ziffer," .
				" bezeichnung,einzelpreis,mwst,netto,brutto,betragmwst,user_id,rechbezeichnung,epreis) values " .
				" ($1,$2,$3,$4,$5,$6," .
				" $7,$8,$9,$10,$11,$12,$13,$14,$15)", [(string)$patient_id, (string)$behandlung_id, (string)$typ, (string)$menge, (string)$faktor, (string)$ziffer, (string)$bezeichnung, (string)$einzelpreis, (string)$mwst, (string)$netto, (string)$brutto, (string)$betragmwst, (string)$user_id, (string)$rechbezeichnung, (string)$epreis]);
	$db->free_result();
	if ($row[4] != "")
		return ($row[4] . " (" . $bezeichnung . ")");
	//-----------------------Eintrag in den Behandlungstext
	if ($comment != "") //Kommentar gesetzt
		{
		$db->query_params("select text from vs_behandlung where behandlung_id=$1", [(string)$behandlung_id]);
		$textrow = $db->fetch_row();
		$postext = "\r\n" . $comment;
		$text    = $textrow[0] . $postext;
		$db->free_result();
		$db->query_params("update vs_behandlung set text=$1 where behandlung_id=$2", array($text, (int)$behandlung_id));
		$db->free_result();
		}
	}

//neue Funktion mit Leistung_Faktor
function insert_leistung($db, $typ, $menge, $id, $patient_id, $behandlung_id, $faktor, $ignore_faktor = 0)
	{
	global $user_id;
	$db->query_params("Select bezeichnung,preis,got,kommentar,rechbezeichnung,faktor,faktor_typ,epreis from vs_leistung where leistung_id=$1", [(string)$id]);
	$row             = $db->fetch_row();
	$bezeichnung     = $row[0];
	$einzelpreis     = $row[1];
	//Neu! Rechbezeichnung
	$rechbezeichnung = $row[4];
	if ($rechbezeichnung == "")
		$rechbezeichnung = $bezeichnung;
	$ziffer = $row[2];
	$epreis = $row[7];
	$db->free_result();
	
	
	$mwst        = A;
	$netto       = "0.0";
	$brutto      = "0.0";
	$betragmwst  = "0.0";
	$menge       = ctp($menge);
	$einzelpreis = ctp($einzelpreis);
	$mwst        = ctp($mwst);
	
	//--------update 9/2008  spez. Faktor fuer Leistungen   
	if ($ignore_faktor == 0)
	//derspez. Faktor hat beim Einfuegen ueber die Standardbehandlung keine Bedeutung 
		{
		$leistung_faktor = ctp($row[5]);
		$faktor_typ      = $row[6];
		if ($leistung_faktor != 0)
			{
			
			switch ($faktor_typ)
			{
				//auf jeden Fall
				case "i":
					$faktor = $leistung_faktor;
					break;
				//nur wenn der Faktor die Obergrenze ist
				case "o":
					if ($faktor > $leistung_faktor)
						$faktor = $leistung_faktor;
					break;
				//nur wenn der Faktor die Untergrenze ist
				case "u":
					if ($faktor < $leistung_faktor)
						$faktor = $leistung_faktor;
					break;
			} //switch
			}
		}
	//	if ($faktor=="") {$faktor=ctp(faktor);}
	//----------------------------------------------------------------
	berechne_position($menge, $mwst, $einzelpreis, $netto, $brutto, $betragmwst, "L", $faktor, $epreis);
	
	$db->query_params("Insert into vs_behposition (patient_id,behandlung_id,typ,menge,faktor,ziffer," .
				" bezeichnung,einzelpreis,mwst,netto,brutto,betragmwst,user_id,rechbezeichnung,epreis) values " .
				" ($1,$2,$3,$4,$5,$6," .
				" $7,$8,$9,$10,$11,$12,$13,$14,$15)", [(string)$patient_id, (string)$behandlung_id, (string)$typ, (string)$menge, (string)$faktor, (string)$ziffer, (string)$bezeichnung, (string)$einzelpreis, (string)$mwst, (string)$netto, (string)$brutto, (string)$betragmwst, (string)$user_id, (string)$rechbezeichnung, (string)$epreis]);
	$db->free_result();
	//-----------------------Eintrag in den Behandlungstext
	if ($row[3] != "") //Kommentar gesetzt
		{
		$db->query_params("select text from vs_behandlung where behandlung_id=$1", [(string)$behandlung_id]);
		$textrow = $db->fetch_row();
		$postext = "\r\n" . $row[3];
		$text    = $textrow[0] . $postext;
		$db->free_result();
		$db->query_params("update vs_behandlung set text=$1 where behandlung_id=$2", array($text, (int)$behandlung_id));
		$db->free_result();
		}
	
	}



function insert_impfung($db, $typ, $menge, $id, $patient_id, $behandlung_id)
	{
	global $user_id;
	$db->query_params("Select bezeichnung,preis,charge,kommentar,nachimpfung,rechbezeichnung,epreis from vs_impfung where impfung_id=$1 and verfuegbar='1' FOR UPDATE", [(string)$id]);
	$row             = $db->fetch_row();
	if (!$row) {
		$db->free_result();
		return null;
	}
	if (trim((string)$row[0]) === '') {
		$db->free_result();
		return null;
	}
	$menge = ctp($menge);
	if (!lagerbestand_reicht($db, 'impfung', (int)$id, (float)$menge, false)) {
		$db->free_result();
		return null;
	}
	$bezeichnung     = $row[0];
	$einzelpreis     = $row[1];
	//Neu! Rechbezeichnung
	$rechbezeichnung = $row[5];
	$epreis          = $row[6];
	if ($rechbezeichnung == "")
		$rechbezeichnung = $bezeichnung;
	$ziffer = $row[2]; // Charge wird im Feld Ziffer abgespeichert 
	$nid    = $row[4];
	
	$faktor = $id; // impfung_id wird im Feld Faktor abgespeichert (wegen Bilanz)
	$db->free_result();
	$mwst        = A;
	$netto       = "0.0";
	$brutto      = "0.0";
	$betragmwst  = "0.0";
	$menge       = ctp($menge);
	$einzelpreis = ctp($einzelpreis);
	$mwst        = ctp($mwst);
	
	berechne_position($menge, $mwst, $einzelpreis, $netto, $brutto, $betragmwst, "I", "1", $epreis);
	
	$db->query_params("Insert into vs_behposition (patient_id,behandlung_id,typ,menge,faktor,ziffer," .
				" bezeichnung,einzelpreis,mwst,netto,brutto,betragmwst,user_id,rechbezeichnung,epreis) values " .
				" ($1,$2,$3,$4,$5,$6," .
				" $7,$8,$9,$10,$11,$12,$13,$14,$15)", [(string)$patient_id, (string)$behandlung_id, (string)$typ, (string)$menge, (string)$faktor, (string)$ziffer, (string)$bezeichnung, (string)$einzelpreis, (string)$mwst, (string)$netto, (string)$brutto, (string)$betragmwst, (string)$user_id, (string)$rechbezeichnung, (string)$epreis]);
	$db->free_result();
	
	//-----------------------Eintrag in den Behandlungstext
	if (true) //immer
		{
		$db->query_params("select text,datum from vs_behandlung where behandlung_id=$1", [(string)$behandlung_id]);
		$textrow = $db->fetch_row();
		$postext = "\r\n" . "Impfung " . $row[0] . " Charge: " . $row[2] . " " . $row[3];
		$text    = $textrow[0] . $postext;
		$db->free_result();
		$db->query_params("update vs_behandlung set text=$1 where behandlung_id=$2", array($text, (int)$behandlung_id));
		$db->free_result();
		}
	//-----------------------Eintrag in die Impfliste
	if (true)
		{
		$idate  = d_db2dis($textrow[1]);
		$nidate = alterdate($idate, $nid); //Termin Nachimpfung
		d_dis2db($idate);
		d_dis2db($nidate);
		$db->query_params("Insert into vs_patimpfung(behandlung_id,patient_id,text,charge,datum,nachimpfung,ie_sent) values " .
					"($1,$2,$3,$4,$5,$6,'0')", [(string)$behandlung_id, (string)$patient_id, (string)$bezeichnung, (string)$ziffer, (string)$idate, (string)$nidate]);
		
		}
	}


function insert_futter($db, $typ, $menge, $id, $tp, $patient_id, $behandlung_id)
	{
	global $user_id;
	$db->query_params("Select bezeichnung,preis,rechbezeichnung,kommentar,epreis,t_vk,t_bezeichnung,t_rechbezeichnung from vs_futter where futter_id=$1", [(string)$id]);
	$row = $db->fetch_row();
	if ($tp == 1) //Teilabgabe
		{
		$bezeichnung     = $row[6];
		$einzelpreis     = $row[5];
		//Neu! Rechbezeichnung
		$rechbezeichnung = $row[7];
		$epreis          = $row[4];
		}
	else // Abgabe OP
		{
		$bezeichnung     = $row[0];
		$einzelpreis     = $row[1];
		//Neu! Rechbezeichnung
		$rechbezeichnung = $row[2];
		$epreis          = $row[4];
		$tp              = 0;
		}
	if ($rechbezeichnung == "")
		$rechbezeichnung = $bezeichnung;
	$ziffer = $tp; //Feld Ziffer wird zum Abspeichern der Teilpackung / Nicht Teilpackung  missbraucht, wegen Bilanzieru
	$db->free_result();
	$faktor = "1";
	
	$mwst        = B;
	$netto       = "0.0";
	$brutto      = "0.0";
	$betragmwst  = "0.0";
	$menge       = ctp($menge);
	$einzelpreis = ctp($einzelpreis);
	$mwst        = ctp($mwst);
	
	berechne_position($menge, $mwst, $einzelpreis, $netto, $brutto, $betragmwst, "F", "1", $epreis);
	
	$db->query_params("Insert into vs_behposition (patient_id,behandlung_id,typ,menge,faktor,ziffer," .
				" bezeichnung,einzelpreis,mwst,netto,brutto,betragmwst,user_id,rechbezeichnung,epreis) values " .
				" ($1,$2,$3,$4,$5,$6," .
				" $7,$8,$9,$10,$11,$12,$13,$14,$15)", [(string)$patient_id, (string)$behandlung_id, (string)$typ, (string)$menge, (string)$faktor, (string)$ziffer, (string)$bezeichnung, (string)$einzelpreis, (string)$mwst, (string)$netto, (string)$brutto, (string)$betragmwst, (string)$user_id, (string)$rechbezeichnung, (string)$epreis]);
				$db->free_result();
	//-----------------------Eintrag in den Behandlungstext
	if ($row[3] != "") //Kommentar gesetzt
		{
		$db->query_params("select text from vs_behandlung where behandlung_id=$1", [(string)$behandlung_id]);
		$textrow = $db->fetch_row();
		$postext = "\r\n" . $row[3];
		$text    = $textrow[0] . $postext;
		$db->free_result();
		$db->query_params("update vs_behandlung set text=$1 where behandlung_id=$2", array($text, (int)$behandlung_id));
		$db->free_result();
		}
	}

function insert_fremdleistung($db, $typ, $menge, $id, $patient_id, $behandlung_id)
	{
	global $user_id;
	$db->query_params("Select bezeichnung,preis,rechbezeichnung,kommentar,epreis from vs_fremdleistung where fremdleistung_id=$1", [(string)$id]);
	$row             = $db->fetch_row();
	$bezeichnung     = $row[0];
	$einzelpreis     = $row[1];
	//Neu! Rechbezeichnung
	$rechbezeichnung = $row[2];
	$epreis          = $row[4];
	if ($rechbezeichnung == "")
		$rechbezeichnung = $bezeichnung;
	$ziffer = "";
	$db->free_result();
	$faktor = "1";
	
	$mwst        = A;
	$netto       = "0.0";
	$brutto      = "0.0";
	$betragmwst  = "0.0";
	$menge       = ctp($menge);
	$einzelpreis = ctp($einzelpreis);
	$mwst        = ctp($mwst);
	
	berechne_position($menge, $mwst, $einzelpreis, $netto, $brutto, $betragmwst, "R", "1", $epreis);
	
	$db->query_params("Insert into vs_behposition (patient_id,behandlung_id,typ,menge,faktor,ziffer," .
				" bezeichnung,einzelpreis,mwst,netto,brutto,betragmwst,user_id,rechbezeichnung,epreis) values " .
				" ($1,$2,$3,$4,$5,$6," .
				" $7,$8,$9,$10,$11,$12,$13,$14,$15)", [(string)$patient_id, (string)$behandlung_id, (string)$typ, (string)$menge, (string)$faktor, (string)$ziffer, (string)$bezeichnung, (string)$einzelpreis, (string)$mwst, (string)$netto, (string)$brutto, (string)$betragmwst, (string)$user_id, (string)$rechbezeichnung, (string)$epreis]);
	$db->free_result();
	//-----------------------Eintrag in den Behandlungstext
	if ($row[3] != "") //Kommentar gesetzt
		{
		$db->query_params("select text from vs_behandlung where behandlung_id=$1", [(string)$behandlung_id]);
		$textrow = $db->fetch_row();
		$postext = "\r\n" . $row[3];
		$text    = $textrow[0] . $postext;
		$db->free_result();
		$db->query_params("update vs_behandlung set text=$1 where behandlung_id=$2", array($text, (int)$behandlung_id));
		$db->free_result();
		}
	}

function insert_verbrauchsmaterial($db, $typ, $menge, $id, $patient_id, $behandlung_id)
	{
	global $user_id;
	$db->query_params("Select bezeichnung,preis,rechbezeichnung,kommentar,epreis from vs_verbrauchsmaterial where verbrauchsmaterial_id=$1", [(string)$id]);
	$row             = $db->fetch_row();
	$bezeichnung     = $row[0];
	$einzelpreis     = $row[1];
	//Neu! Rechbezeichnung
	$rechbezeichnung = $row[2];
	$epreis          = $row[4];
	if ($rechbezeichnung == "")
		$rechbezeichnung = $bezeichnung;
	
	$ziffer = "";
	$db->free_result();
	$faktor = "1";
	
	$mwst        = A;
	$netto       = "0.0";
	$brutto      = "0.0";
	$betragmwst  = "0.0";
	$menge       = ctp($menge);
	$einzelpreis = ctp($einzelpreis);
	$mwst        = ctp($mwst);
	
	berechne_position($menge, $mwst, $einzelpreis, $netto, $brutto, $betragmwst, "V", "1", $epreis);
	
	$db->query_params("Insert into vs_behposition (patient_id,behandlung_id,typ,menge,faktor,ziffer," .
				" bezeichnung,einzelpreis,mwst,netto,brutto,betragmwst,user_id,rechbezeichnung,epreis) values " .
				" ($1,$2,$3,$4,$5,$6," .
				" $7,$8,$9,$10,$11,$12,$13,$14,$15)", [(string)$patient_id, (string)$behandlung_id, (string)$typ, (string)$menge, (string)$faktor, (string)$ziffer, (string)$bezeichnung, (string)$einzelpreis, (string)$mwst, (string)$netto, (string)$brutto, (string)$betragmwst, (string)$user_id, (string)$rechbezeichnung, (string)$epreis]);
	$db->free_result();
	//-----------------------Eintrag in den Behandlungstext
	if ($row[3] != "") //Kommentar gesetzt
		{
		$db->query_params("select text from vs_behandlung where behandlung_id=$1", [(string)$behandlung_id]);
		$textrow = $db->fetch_row();
		$postext = "\r\n" . $row[3];
		$text    = $textrow[0] . $postext;
		$db->free_result();
		$db->query_params("update vs_behandlung set text=$1 where behandlung_id=$2", array($text, (int)$behandlung_id));
		$db->free_result();
		}
	}



function insert_waren($db, $typ, $menge, $id, $patient_id, $behandlung_id)
	{
	global $user_id;
	$db->query_params("Select bezeichnung,preis,rechbezeichnung,kommentar,artikel_nr,epreis from vs_waren where waren_id=$1", [(string)$id]);
	$row             = $db->fetch_row();
	$bezeichnung     = $row[0];
	$einzelpreis     = $row[1];
	//Neu! Rechbezeichnung
	$rechbezeichnung = $row[2];
	$epreis          = $row[5];
	if ($rechbezeichnung == "")
		$rechbezeichnung = $bezeichnung;
	
	$ziffer = $row[4];
	$db->free_result();
	$faktor = "1";
	
	$mwst        = A;
	$netto       = "0.0";
	$brutto      = "0.0";
	$betragmwst  = "0.0";
	$menge       = ctp($menge);
	$einzelpreis = ctp($einzelpreis);
	$mwst        = ctp($mwst);
	
	berechne_position($menge, $mwst, $einzelpreis, $netto, $brutto, $betragmwst, "W", "1", $epreis);
	
	$db->query_params("Insert into vs_behposition (patient_id,behandlung_id,typ,menge,faktor,ziffer," .
				" bezeichnung,einzelpreis,mwst,netto,brutto,betragmwst,user_id,rechbezeichnung,epreis) values " .
				" ($1,$2,$3,$4,$5,$6," .
				" $7,$8,$9,$10,$11,$12,$13,$14,$15)", [(string)$patient_id, (string)$behandlung_id, (string)$typ, (string)$menge, (string)$faktor, (string)$ziffer, (string)$bezeichnung, (string)$einzelpreis, (string)$mwst, (string)$netto, (string)$brutto, (string)$betragmwst, (string)$user_id, (string)$rechbezeichnung, (string)$epreis]);
	$db->free_result();
	//-----------------------Eintrag in den Behandlungstext
	if ($row[3] != "") //Kommentar gesetzt
		{
		$db->query_params("select text from vs_behandlung where behandlung_id=$1", [(string)$behandlung_id]);
		$textrow = $db->fetch_row();
		$postext = "\r\n" . $row[3];
		$text    = $textrow[0] . $postext;
		$db->free_result();
		$db->query_params("update vs_behandlung set text=$1 where behandlung_id=$2", array($text, (int)$behandlung_id));
		$db->free_result();
		}
	}



//neue Funktion mi Standard-Faktor
function insert_standard($db, $typ, $menge, $id, $patient_id, $behandlung_id, $faktor)
	{
	$sul = 0; //Ueberschreibt der Standardfaktor den Leistungsfaktor? Nur wenn der Standardfaktor != 0 
	$db2 = new vs_db(); //db2 erst seit php5
	$db2->connect();
	$db->query_params("Select kommentar,ins_kommentar,faktor,faktor_typ from vs_standard where standard_id=$1", [(string)$id]);
	$row = $db->fetch_row();
	$db->free_result();
	//--------update 9/2008  spez. Faktor fuer Leistungen   
	$standard_faktor     = ctp($row[2]);
	$standard_faktor_typ = $row[3];
	if ($standard_faktor != 0)
		{
		$sul = 1; //Standardfaktor ersetzt Leistungsfaktor)
		switch ($standard_faktor_typ)
		{
			//auf jeden Fall
			case "i":
				$faktor = $standard_faktor;
				break;
			//nur wenn der Faktor die Obergrenze ist
			case "o":
				if ($faktor > $standard_faktor)
					$faktor = $standard_faktor;
				break;
			//nur wenn der Faktor die Untergrenze ist
			case "u":
				if ($faktor < $standard_faktor)
					$faktor = $standard_faktor;
				break;
//			default:
			//$faktor = faktor;
		} //switch
		}
	//----------------------------------------------------------------   
	if ($row[1] == "1") //Kommentar des Standards der Behandlung zufuegen
		{
		$db->query_params("select text from vs_behandlung where behandlung_id=$1", [(string)$behandlung_id]);
		$textrow = $db->fetch_row();
		$text    = $textrow[0] . "\r\n" . $row[0];
		$db->free_result();
		
		$db->query_params("update vs_behandlung set text=$1 where behandlung_id=$2", array($text, (int)$behandlung_id));
		$db->free_result();
		}
	$db2->query_params("Select position_id,typ,menge,tp from vs_stapos where standard_id=$1", [(string)$id]);
	while ($row = $db2->fetch_row())
		{
		switch ($row[1])
		{
			case "L":
				//der spez. Faktor der Leistungen wird ignoriert ($sul am Schluss->ignore_faktor) 
				insert_leistung($db, $row[1], $row[2], $row[0], $patient_id, $behandlung_id, $faktor, $sul);
				break;
			case "M":
				insert_medikament($db, $row[1], $row[2], $row[0], $row[3], $patient_id, $behandlung_id);
				break;
			case "A":
				$warnung = insert_medikament($db, $row[1], $row[2], $row[0], $row[3], $patient_id, $behandlung_id);
				break;
			case "I":
				insert_impfung($db, $row[1], $row[2], $row[0], $patient_id, $behandlung_id);
				break;
			case "F":
				insert_futter($db, $row[1], $row[2], $row[0], $row[3], $patient_id, $behandlung_id);
				break;
			case "R":
				insert_fremdleistung($db, $row[1], $row[2], $row[0], $patient_id, $behandlung_id);
				break;
			case "V":
				insert_verbrauchsmaterial($db, $row[1], $row[2], $row[0], $patient_id, $behandlung_id);
				break;
			case "W":
				insert_waren($db, $row[1], $row[2], $row[0], $patient_id, $behandlung_id);
				break;
		}
		
		}
	$db2->free_result();
	//2014-08-21 KM: geaendert wg. undefined variable
	if (!isset($warnung))
		{
		$warnung = null;
		}
	return $warnung;
	}


