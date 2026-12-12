<?php
/*
 *      create_config-inc.php
 *			Erzeigen einer neuen config.inc aus den Einträgen der DB
 *			Alte config.inc wird gesichert als config.inc.php-20{YY.MM.DD-hh:mm:ss}
 *			Aufruf über SelectBackup.js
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
//2026-07-10: config.inc.php wird nicht mehr als generierte Datei mit
// den einzelnen Werten geschrieben, sondern liest vs_config bei jedem
// Seitenaufruf selbst direkt (siehe vs_office_inc/config.inc.php).
// Aenderungen an der Konfiguration wirken dadurch sofort, ohne
// Regenerieren.
//
// Bestandsinstallationen (Update per "git pull" o.ae.) haben nach dem
// Update aber noch die ALTE, statische config.inc.php auf der
// Platte - die Datei ist nicht Teil des Git-Repos (siehe .gitignore)
// und wird daher nie automatisch ersetzt. Damit "Konfig aktivieren"
// fuer diese Installationen weiterhin genau das tut, was Anwender
// davon erwarten (eine geaenderte Einstellung wirksam machen), wird
// hier einmalig automatisch auf die neue, dynamische config.inc.php
// umgestellt, sobald der Button das erste Mal nach einem Update
// geklickt wird. Ist die Datei schon die neue Version (erkennbar am
// Marker unten), passiert nichts weiter - die Konfiguration ist dann
// schon live.

	// 2026-10: bislang ohne Anmeldung aufrufbar (ueberschrieb config.inc.php).
	// Nur fuer Sysadmins, wie admin/config_process.php.
	include_once "../home/login_function.php";
	$db = new vs_db();
	$db->connect();
	global $is_sysadmin;
	office_login($db);
	if (!$is_sysadmin) {
		http_response_code(403);
		die('Nur fuer Sysadmins.');
	}

	$ConfigIncFile = "../vs_office_inc/config.inc.php";
	$marker = "VETSOFT_CONFIG_LOADER_V3";

	$currentContent = file_exists($ConfigIncFile) ? file_get_contents($ConfigIncFile) : "";

	if (strpos($currentContent, $marker) !== false) {
		echo "Aktivierung nicht mehr noetig: die Konfiguration wird bereits live aus der Datenbank gelesen und ist aktiv.";
	} else {
		$datum = date('Y.m.d-H:i:s', time());
		$ConfigIncBckFile = $ConfigIncFile . "-" . $datum;

		if (! is_writable(dirname($ConfigIncFile)) || (file_exists($ConfigIncFile) && ! is_writable($ConfigIncFile))) {
			echo "Kein Schreibrecht auf $ConfigIncFile<BR>";
			echo "<h3>ABBRUCH</h3>";
			exit();
		}

		if (file_exists($ConfigIncFile) && ! rename($ConfigIncFile, $ConfigIncBckFile)) {
			echo "Die Sicherungsdatei $ConfigIncBckFile kann NICHT erstellt werden<BR>";
			echo "<h3>ABBRUCH</h3>";
			exit();
		}

		$newContent = <<<'PHPCODE'
<?php
/*
 *      config.inc.php
 *
 *      Copyright (C)  2005 - 2012 © Dr. Norbert Klumpp
 *
 *      Copyright (C)  2013 - 2016 © Vetsoft Office Projekt <http://www.http://www.vetsoft.de/>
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

// VETSOFT_CONFIG_LOADER_V3 - Marker fuer admin/create_config-inc.php,
// um zu erkennen, ob diese Datei schon auf dem aktuellen Stand ist.
//
// Praxis-Konfiguration: wird bei jedem Seitenaufruf aus der Tabelle
// vs_config gelesen. Die Logik liegt in vs_lib/config_loader.php, damit
// Aenderungen per git pull ankommen (diese Datei ist nicht versioniert).

require_once __DIR__ . "/../vs_lib/config_loader.php";

?>
PHPCODE;

		file_put_contents($ConfigIncFile, $newContent);

		echo "Konfiguration wird ab sofort live aus der Datenbank gelesen (einmalige Umstellung). Die bisherige Datei wurde gesichert als " . basename($ConfigIncBckFile) . ".";
	}
?>
