<?php
/*
 *      rech_art_waehlen.php
 *
 *      Copyright (C)  2013 - 2026 © Vetsoft Office Projekt <http://www.http://www.vetsoft.de/>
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

//2026-07-07 DW: kleines Auswahlfenster, um am Druckpunkt die Rechnungsart
//(Normal/ZUGFeRD Comfort/XRechnung) abweichend vom gespeicherten Besitzer-Default zu waehlen

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/bs_visual_objects.php";
include_once "../vs_lib/bs_form_objects.php";
include_once "../vs_office_inc/config.inc.php";
include_once "../home/login_function.php";

extract($_REQUEST, EXTR_PREFIX_ALL | EXTR_REFS, 'vso');
if (function_exists('vs_request_ids_normalisieren')) { vs_request_ids_normalisieren(); }

if (!isset($vso_rechnung_id))
	{
	$vso_rechnung_id = null;
	}

$db = new vs_db();
$db->connect();
//2026-08-02 DW: login_function.php war schon included, office_login() wurde
//aber nie aufgerufen - Besitzername war so ohne Login abrufbar.
office_login($db);
$db->query_params("select b.e_rechnung_typ, b.leitweg_id, b.name, b.vorname from vs_rechnung r " .
			"join vs_besitzer b on b.besitzer_id = r.besitzer_id where r.rechnung_id = $1",
			array($vso_rechnung_id));
$row = $db->fetch_row();
$db->free_result();
$db->close();

$default_typ = $row[0] ?? "0";
$leitweg_id  = $row[1] ?? "";
$besitzer_name = trim(($row[3] ?? "") . " " . ($row[2] ?? ""));

//2026-12-10: ungueltige Leitweg-ID (Format/Pruefziffer) sperrt XRechnung wie eine fehlende
include_once "../vs_lib/leitweg_id.php";
$leitweg_id = leitweg_id_normalisieren($leitweg_id);
if ($leitweg_id == "")
	$xrechnung_gesperrt = "Leitweg-ID fehlt";
elseif (leitweg_id_fehler($leitweg_id))
	$xrechnung_gesperrt = "Leitweg-ID ung&uuml;ltig";
else
	$xrechnung_gesperrt = "";

$ziel_script = (aag == 1) ? "rech_ausdruck_aag.php" : "rech_ausdruck.php";

function typ_link($ziel_script, $rechnung_id, $typ, $label, $gesperrt_grund = "")
	{
	if ($gesperrt_grund != "")
		{
		echo "<div class=\"col\"><span class=\"text-muted\">$label ($gesperrt_grund)</span></div>";
		return;
		}
	echo "<div class=\"col\"><a class=\"btn btn-outline-primary\" href=\"$ziel_script?rechnung_id=$rechnung_id&e_rechnung_typ=$typ\" target=\"_blank\">$label</a></div>";
	}

$b = new bs_page_begin("Rechnungsart w&auml;hlen", "../vs_office_inc/", "../vs_office_inc/head_kartei.inc", "../vs_office_inc/body.inc");
$b->write();

$page = new bs_div("", "", "", "", "rech_art_waehlen");
$page->add(new bs_text("<h5>Rechnungsart f&uuml;r $besitzer_name w&auml;hlen</h5>"));
$page->add(new bs_text("Gespeicherter Standard: " . (["Normal (PDF)", "ZUGFeRD Comfort", "XRechnung"][$default_typ] ?? "Normal (PDF)")));
$page->write();

echo "<div class=\"row g-2\" style=\"padding:10px\">";
typ_link($ziel_script, $vso_rechnung_id, "0", "Normal (PDF)");
typ_link($ziel_script, $vso_rechnung_id, "1", "ZUGFeRD Comfort");
typ_link($ziel_script, $vso_rechnung_id, "2", "XRechnung", $xrechnung_gesperrt);
echo "</div>";

$e = new bs_page_end("../vs_office_inc/", "../vs_office_inc/foot_kartei.inc");
$e->write();
