<?php
// 2026-10: nur per Kommandozeile - war vorher auch ueber den Webserver
// ohne Anmeldung aufrufbar.
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Nur per Kommandozeile aufrufbar.\n");
}
/*
 *      ImportConfig-inc.php
 *			Laden einer config.inc.php in DB
 *			Es werden nur Einträge in DB gespeichert, wenn die Variable in DB definiert ist.
 *			Config.Inc-Variablen, die nicht in DB definiert sind, werden lediglich als Hinweis
 *			am Ende angezeigt.
 *			Aufruf über CLI oder Web möglich
 *			Bei Benutzung über Web erfolgt der Aufruf über SelectBackup.js
 *			Auswahl, ob alle Einträge geladen werden oder nur die, die
 *			sich von den DB-Einträgen unterscheiden
 *			
 *      Copyright (C)  2017 © Vetsoft Office Projekt <http://www.http://www.vetsoft.de/>
 *                     Dirk Walter (DW),
 *                     Klaus Munsteiner (KM), 
 *                     Markus Angeli (MA)
 *					   Eric Walter (EW)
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

//2017-03-22 V 1.0 EW
//

//2026-12 --db=demo|neu: Ziel-DB muss angegeben werden. Vorher landete der
//        Import per CLI ohne Browser-Session immer in vs_constring_demo,
//        auch wenn die Kunden-DB im Slot "neu" eingetragen war.
//2026-12 datadir wird nicht uebernommen: das ist der absolute Pfad des alten
//        Servers (z. B. /var/www/html/vsdata/int_data/) und zeigt auf dem neuen
//        ins Leere (Rechnungsdruck: "TCPDF ERROR: [Image] ... image: @").
//        Den Wert setzt integrationen/haertung/kunden-db-migration.sh.
//

  include_once __DIR__ . "/include/classes.inc.php";
  include_once __DIR__ . "/include/functions.inc.php";
  include_once __DIR__ . "/../vs_lib/config_wert.php";

  $HelpText="Usage:\n\tImportConfig-inc.php [-a] -c {config-inc-Filename} --db=demo|neu [-d {vs_db_objects.php Filename (!! NICHT die inc Datei !!}]\n";
  $HelpText=$HelpText."\t\t -a: Alles importieren, egal, ob Eintraege in DB und config-inc gleich sind\n";
  $HelpText=$HelpText."\t\t --db: Ziel-DB, vs_constring_demo oder vs_constring_neu aus vs_db_objects_inc.php (Pflicht)\n";
  $HelpText=$HelpText."\t\t Nicht uebernommen (Pfade der Installation): datadir\n";

  // Werte, die zur Installation gehoeren statt zur Praxis: DB-Wert bleibt
  $NichtUebernehmen = array("datadir");

  
//********************************************************************
// MAIN
//********************************************************************

  $ImportAll=FALSE;

  // Wird von der Command Line aufgerufen
  if (php_sapi_name() == "cli") {
  	$CR="\n";
    // -a -> ALLE importieren (all)
    // -c -> config.inc.php Filename mit Pfad
    // -d -> vs_db_objects.php mit Pfad
    // --db=demo|neu -> Ziel-DB (Pflicht, keine stille Standardauswahl)

    $options = getopt("ad:c:", array("db:"));
	$DbSlot = isset($options['db']) ? $options['db'] : "";
	if ($DbSlot !== "demo" && $DbSlot !== "neu") {
		echo $HelpText;
		echo "\n\tFEHLER: Bitte --db=demo oder --db=neu angeben".$CR;
		echo "\tABBRUCH".$CR;
		exit (1);
	}
	if ( isset ($options['a']) ) {
		$ImportAll=TRUE;
	} 
	if ( (isset ($options['c'])) && ($options['c'] != "")) {
		if ( is_file($options['c']) ) {
			define ("configIncFile",$options['c']);
		} else {
			echo $HelpText;
			echo "\n\tFEHLER: config.inc-File:".$options['c']." exisitiert nicht".$CR;
			echo "\tABBRUCH".$CR;
			exit (1);
		}
	} else {
		echo $HelpText;
		exit (1);
	}
	if ( isset ($options['d']) ) {
		if ( is_file($options['d']) ) {
		   include_once $options['d'];
		} else {
			echo $HelpText;
			echo "\n\tFEHLER: db-include-File:-".$options['d']."- exisitiert nicht".$CR;
			echo "\tABBRUCH".$CR;
			exit (1);
		}
	} else {
		include_once __DIR__ . "/../vs_lib/vs_db_objects.php";
	}

	// vs_db() ohne constring nimmt vs_active_constring(), das den Slot aus der
	// Session liest. Ohne Browser gibt es keine, also hier eine CLI-Session
	// mit dem gewuenschten Slot anlegen (wird am Ende verworfen).
	if (function_exists('vs_active_constring')) {
		if (session_status() === PHP_SESSION_NONE) {
			vs_session_start();
		}
		$_SESSION['vs_active_db'] = $DbSlot;
		$ZielConstring = vs_active_constring();
	} elseif ($DbSlot === "demo") {
		// alte vs_db_objects_inc.php mit nur einer Verbindung
		$ZielConstring = vs_constring;
	} else {
		echo "\n\tFEHLER: vs_db_objects_inc.php kennt keinen Slot 'neu' (alte Fassung mit nur vs_constring)".$CR;
		echo "\tABBRUCH".$CR;
		exit (1);
	}
	echo "Ziel-DB (Slot $DbSlot): " . preg_replace('/password=\S+/', 'password=***', $ZielConstring) . $CR;
  } else { // call from Apache/Browser
	$CR="<BR>";
  	if (isset($_POST['all'])){
		$ImportAll=TRUE;
  	}
	
  	if (isset($_POST['ci'])){
		define ("configIncFile",$_POST['ci']);
		include_once "../vs_lib/vs_db_objects.php";
  	} else {
  		echo "Config.inc File unbekannt<BR>";
	  	echo "Exiting<BR>";
  		exit ();
  	}
  }
  
  if (is_file(configIncFile)) {
  		include_once configIncFile;
  } else {
  		echo "\tConfig-Inc Datei existiert nicht ". configIncFile.$CR;
  		echo "\texiting ...$CR";
  		exit();
  }

  $undefinedCI = array ();
  $definedCI = array ();
  $undefinedDB = array ();
  $undefCIct=0;
  $undefDBct=0;
  $diffct=0;
  
  $pattern = "/^define/i"; // nur Zeilen, die mit define anfangen
  $configIncEntries = preg_grep($pattern, file(configIncFile));

  foreach ($configIncEntries as $line) {
  	$newline=explode ("\"",$line);
	$definedCI[]=$newline[1];
  }

  foreach ($definedCI as $var) {
	if (! VarExists($var) ){
		$undefinedDB[] = $var;
		$undefDBct++;
	}
  }

  // $clist = alle DB-Einträge
  $clist=GetAllConfigs();
  $skipct=0;
  foreach ($clist as $config) {

  	if (in_array($config->var_name, $NichtUebernehmen, true)) {
  		if (defined($config->var_name) && strcmp(vs_config_wert_dekodieren($config->var_value), constant($config->var_name)) !== 0) {
  			echo "$CR NICHT uebernommen: ".$config->var_name." = ".constant($config->var_name)." (bleibt ".$config->var_value.")";
  			$skipct++;
  		}
  	} elseif ( defined ($config->var_name)) {
  		// Nur Speichern wenn DB und config.inc unterschiedlich
  		// DB-Wert so vergleichen, wie ihn der Loader als Konstante setzt (\n, \" aufgeloest)
  		if (strcmp(vs_config_wert_dekodieren($config->var_value), constant($config->var_name)) !== 0) {
  			$diffct++;
			$config->var_value= constant($config->var_name);
			$config->dbupdate_value();	
		} elseif ( $ImportAll == TRUE ) {
		// Alle Speichern 
			$config->var_value= constant($config->var_name);
			$config->dbupdate_value();
		}
	} else {
		$undefCIct++;
		$undefinedCI[]=$config->var_name;
	}
  }


  echo "$CR Anzahl Eintraege in config.inc:".count($configIncEntries);
  echo "$CR Anzahl Eintraege in DB:".count($clist).$CR;

  echo "$CR Anzahl unterschiedlicher Eintraege: $diffct.$CR";
  if ($skipct > 0) {
  	echo " Zusaetzlich $skipct bewusst nicht uebernommen (Installationspfade, s. o.).$CR";
  }
  echo "$CR $CR $undefCIct Konstanten existieren NICHT in CONFIG.INC $CR";
  foreach ($undefinedCI as $undef) {
  	echo "\t$undef $CR";
  }
  if ( count ($undefinedCI) != 0 ) {
  	echo "  !!!!!! ACHTUNG: ES WERDEN HIER DIE DEFAULTWERTE DER DB UEBERNOMMEN !!!! $CR $CR";
  }

  echo "$CR $CR $undefDBct Konstanten existieren NICHT in der DATENBANK: $CR";
  foreach ($undefinedDB as $undef) {
  	echo "\t$undef $CR";
  }
  if ( count ($undefinedDB) != 0 ) {
  	echo "  !!!!!! ACHTUNG: ES MUSS HIER GGFS. IN DER DB NACHGEARBEITET WERDEN !!!! $CR $CR";
  }

  echo " === ENDE === $CR";
  if (session_status() === PHP_SESSION_ACTIVE) {
  	session_abort();
  }
  exit(0);
// ============================== END MAIN ==============================
  
//********************************************************************
// VarExists
//********************************************************************
function VarExists ($var_name) {
	$rc=0;
	$db = new vs_db();
	$db->connect();
	$query="SELECT var_name FROM vs_config WHERE var_name = $1";
	$rs=$db->query_params($query, [(string)$var_name]);
	$rc=$db->num_rows ($rs);
	$db->free_result();
	return $rc;
}

?> 
