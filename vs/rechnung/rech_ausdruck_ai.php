<?php
require_once __DIR__ . '/../vs_lib/umwidmung.php';
/*
 *      rech_ausdruck_ai.php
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
 *
 *      2026-07-28 DW: Kopie von rech_ausdruck.php ("Praxis ohne Apotheke", aag=0) als
 *      eigenstaendiges Skript fuer eine kritische Ueberarbeitung des Rechnungslayouts.
 *      rech_ausdruck.php bleibt unveraendert und weiterhin die einzige von der Klassik
 *      (Drucken-Button) tatsaechlich aufgerufene Datei - dieses Skript ist zum Vergleich/
 *      Test gedacht, bis entschieden ist, ob/wie es rech_ausdruck.php ersetzt.
 *      Behobene Punkte gegenueber dem Original (siehe jeweilige Kommentare unten):
 *        - Leere USt-Zeilen (z.B. "7% USt: 0,00 EUR") wurden nie unterdrueckt, weil der
 *          Schwellenwert-Vergleich auf dem bereits Komma-formatierten String statt dem
 *          Rohwert lief ("0,00" > 0 ist in PHP immer true).
 *        - "Rechnungsbetrag: 0,00 EUR" zeigte in Wirklichkeit den OFFENEN Betrag, direkt
 *          unter der "Gesamtsumme" - umbenannt in "Offener Betrag".
 *        - Faelligkeitshinweis + Zahlfrist wurden immer gedruckt, auch bei bereits voll
 *          bezahlten Rechnungen.
 *        - Zahlungsart bei Teilzahlungen wurde nur als 1-Buchstaben-Kuerzel ("B") ohne
 *          Erklaerung gedruckt (anders als die erklaerten Positions-Kuerzel L/M/F/I/R/V/W).
 *        - Die Tabellenkopfzeile war ein freier Konfigurationstext mit Leerzeichen-Padding
 *          ("Datum   Menge Anzahl Leistung/Medikamente"), unabhaengig von den echten
 *          Spaltenpositionen der Positionszeilen darunter - jetzt echte, positionierte
 *          Spaltenkoepfe.
 *        - Praxisname/-zusatz wirkten nur zufaellig zentriert (fixer linker Versatz,
 *          first_lines_left) - jetzt echtes align=C ueber die volle Seitenbreite.
 *        - Grosse Leerflaeche zwischen Adressblock und Rechnungstitel verkleinert.
 */

//2015-12-07 Klaus Munsteiner: DATEI ---> Rechnungsdruck fuer Praxis mit Apotheke
//                             config.inc.php ---> define("aag","0");


//2015-03-18 Klaus Munsteiner: Schriftformatierung geaendert

//2015-03-21 Klaus Munsteiner: NEU Die einzelnen Teilzahlungsbetraege mit Datum aufschluesseln

//2015-11-19 Klaus Munsteiner: NEU Die einzelnen Rechnungspositionen von Netto auf Brutto umgestellt.
//           Die Umsatzsteuer wird jeweils aus Brutto-Gesamt errechnet.

//2015-12-05 Klaus Munsteiner: NEU Fuer die einzelnen Rechnungspositionen koennen Netto oder Brutto gewaehlt werden.
//           config.inc.php: define ("rech_pos_brutto", "1"); //(1 = brutto; 0 = netto) 
//           Die Umsatzsteuer und Netto gesamt wird jeweils aus Brutto-Gesamt errechnet.

//2016-01-03 Klaus Munsteiner: Code jetzt weitgehend identisch mit rech_ausdruck_aag.php
//           Variablen NEU, damit es uebersichtlicher wird und beide Rechnungsdrucke gleich sind.
// 15-04-2018 MA: SVG Dateien für Logo verwendbar




include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_office_inc/config.inc.php";
include_once "../vs_lib/bs_form_objects.php";
include_once "../home/login_function.php";

require_once "../vendor/autoload.php";
//2018-03-21 DW: folgende Zeile auskommentiert
//require_once("../tcpdf/config/lang/ger.php");
//2026-07-07 DW: x-Rechnung/ZUGFeRD jetzt fertig verdrahtet (vorher mehrfach begonnen/zurueckgerollt)
use horstoeko\zugferd\codelists\ZugferdCountryCodes;
use horstoeko\zugferd\codelists\ZugferdCurrencyCodes;
use horstoeko\zugferd\codelists\ZugferdElectronicAddressScheme;
use horstoeko\zugferd\codelists\ZugferdInvoiceType;
use horstoeko\zugferd\codelists\ZugferdUnitCodes;
use horstoeko\zugferd\codelists\ZugferdVatCategoryCodes;
use horstoeko\zugferd\codelists\ZugferdVatTypeCodes;
use horstoeko\zugferd\ZugferdDocumentBuilder;
use horstoeko\zugferd\ZugferdDocumentPdfBuilder;
use horstoeko\zugferd\ZugferdProfiles;
require __DIR__ . "/../vendor/autoload.php";

//wichtig: keine Leerzeichen vor dem php Tag und keine nach dem Ende!!!!!!!
//sonst streikt fpdf
//WICHTIG: Alle Skripte, die fpdf/tcpdf benutzen muessen so enkodiert sein wie das System
//Bei den anderen Skripten ist dies nicht von Bedeutung!!!!

// KM Bugfix 2013-09-10: rech_ausdruck.php ist Vorlage fuer 
// m_1_ausdruck.php, m_2_ausdruck.php, m_3_ausdruck.php, beh_quittung.php, behbez_quittung.php

// KM Bugfix 2013-08-30: Formatierung ueberarbeitet

//$_GET und $_POST entpacken

extract($_REQUEST, EXTR_PREFIX_ALL | EXTR_REFS, 'vso');
if (function_exists('vs_request_ids_normalisieren')) { vs_request_ids_normalisieren(); }


$s_mwst_a = ctp($dummy_A=A);
$s_mwst_b = ctp($dummy_B=B);

$db = new vs_db();
$db->connect();

//2026-08-02 DW: bislang komplett ungeschuetzt - jede Rechnung war per
//blosser rechnung_id fuer jeden ohne Login abrufbar.
office_login($db);
define('RECHNUNG_VORSCHAU', ($_GET['vorschau'] ?? '') === '1');

//2016-01-05 KM: geaendert -- function ---> public function

class rechnungsdruck_ai extends TCPDF
	{
	//2026-07-07 DW: TCPDF haengt beim Schliessen sonst automatisch einen unsichtbaren
	//"Powered by TCPDF"-Link ohne /F-Flag an -- verletzt bei ZUGFeRD/XRechnung die PDF/A-3-Konformitaet
	//(ISO 19005-3 Klausel 6.3.2). $tcpdflink ist protected, daher Deaktivierung hier im Konstruktor.
	public function __construct($orientation='P', $unit='mm', $format='A4', $unicode=true, $encoding='UTF-8', $diskcache=false, $pdfa=false)
		{
		parent::__construct($orientation, $unit, $format, $unicode, $encoding, $diskcache, $pdfa);
		$this->tcpdflink = false;
		}

	//Page header
	public function Header()
		{
		//Nothing to do
		}
	
	//Page footer
	public function Footer()
		{
		// Position at 15 mm from bottom
		$this->SetY(-15);
		// Set font
		$this->SetFont('FreeSans', 'I', 7);
		//Page number
		$this->Cell(0, 10, (RECHNUNG_VORSCHAU ? 'VORSCHAU – ' : '') . 'Seite ' . $this->getAliasNumPage() . '/' . $this->getAliasNbPages(), 0, false, 'C', 0, '', 0, false, 'T', 'M');
		}
	}


//--------------Start Document------------------------------------------

// create new PDF document
$rech_druck = new rechnungsdruck_ai(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

// set document information
$rech_druck->SetCreator(PDF_CREATOR);
$rech_druck->SetAuthor('Vetsoft Dr. Norbert Klumpp, Klaus Munsteiner');
$rech_druck->SetTitle('VS-Office Rechnung');
$rech_druck->SetSubject('VS-Office Rechnung');
$rech_druck->SetKeywords('Rechnung');

// remove default header
$rech_druck->setPrintHeader(false);

// set default header data
//2026-07-07 DW: Header ist per setPrintHeader(false) ohnehin unterdrueckt, wird also nirgends
//sichtbar. PDF_HEADER_STRING enthaelt "www.tcpdf.org" -- TCPDF erzeugt daraus trotzdem eine
//unsichtbare Link-Annotation ohne /F-Flag, was die PDF/A-3-Konformitaetspruefung (ISO 19005-3
//Klausel 6.3.2) fuer die ZUGFeRD/XRechnung-PDFs zum Scheitern bringt. Deshalb hier leer lassen.
$rech_druck->SetHeaderData('', 0, '', '');

// set header and footer fonts
$rech_druck->setHeaderFont(Array(
	PDF_FONT_NAME_MAIN,
	'',
	PDF_FONT_SIZE_MAIN
));
$rech_druck->setFooterFont(Array(
	PDF_FONT_NAME_DATA,
	'',
	PDF_FONT_SIZE_DATA
));

// set default monospaced font
$rech_druck->SetDefaultMonospacedFont(PDF_FONT_MONOSPACED);

//set margins
$rech_druck->SetMargins(PDF_MARGIN_LEFT, PDF_MARGIN_TOP, PDF_MARGIN_RIGHT);
$rech_druck->SetHeaderMargin(PDF_MARGIN_HEADER);
$rech_druck->SetFooterMargin(PDF_MARGIN_FOOTER);

//set auto page breaks
//$rech_druck->SetAutoPageBreak(TRUE, PDF_MARGIN_BOTTOM);

//set image scale factor
$rech_druck->setImageScale(PDF_IMAGE_SCALE_RATIO);

//set some language-dependent strings
	$rech_druck->setLanguageArray([]);

// set font
$rech_druck->SetFont('freesans', '', 10);


$rech_druck->getAliasNbPages();
$rech_druck->AddPage();


	///Logo, Titel alles weglassen
	// 2026-07-28 DW: Praxisname/-zusatz vorher per festem x-Versatz (first_lines_left)
	// platziert - das wirkte bei kurzen Namen zufaellig zentriert, bei
	// laengeren/kuerzeren Namen (oder mit Logo) verschiebt sich das unkontrolliert. Jetzt
	// echtes align=C ueber die volle Seitenbreite, first_lines_left bleibt nur fuer die
	// Logo-Position relevant.
	$pagewidth = $rech_druck->getPageWidth();
	if (logo != "")
		{
		//Logo
		$info = new SplFileInfo(logo);		// 15-04-2018 MA: SVG Dateien für Logo verwendbar
		IF ($info->getExtension()=='svg')	{
			$rech_druck->ImageSVG(logo, logo_left, logo_top, logo_width, logo_height);
		}
		ELSEIF ($info->getExtension()=='jpg')	{
			$rech_druck->Image(logo, logo_left, logo_top, logo_width, logo_height);
		}
		}
	$rech_druck->SetFont('FreeSans', 'B', 18);
	//1.und 2. Zeile
	$rech_druck->SetY(first_lines_top);
	$rech_druck->SetX(0);
	$rech_druck->Cell($pagewidth, 10, zeile1, 0, 1, 'C');
	$rech_druck->SetFont('FreeSans', 'B', 14);
	$rech_druck->SetX(0);
	$rech_druck->Cell($pagewidth, 10, zeile2, 0, 1, 'C');
	
	$rech_druck->setx(rand_links);
	$rech_druck->line($rech_druck->getx(), $rech_druck->gety() + 1, $rech_druck->getx() + 175, $rech_druck->gety() + 1);
	
	// Praxisdaten oben rechts
	$rech_druck->SetFont('FreeSans', 'I', 9);
	$rech_druck->Setxy(rand_links + 119, 37);
	$rech_druck->cell(40, 5, zeile3, 0, 3);
	$rech_druck->cell(40, 5, zeile4, 0, 3);
	$rech_druck->cell(40, 5, zeile5, 0, 3);
	$rech_druck->cell(40, 5, zeile6, 0, 3);
	$rech_druck->cell(40, 5, zeile7, 0, 3);
	// KM 2013-08-31: IBAN und BIC eingefuegt, ACHTUNG die folgenden Zeilennummern haben sich geaendert!
	$rech_druck->cell(40, 5, zeile8, 0, 3);
	$rech_druck->cell(40, 5, zeile9, 0, 3);
	$rech_druck->cell(40, 5, zeile10, 0, 3);
	// KM Bugfix 2013-07-29: UmsStID eingefuegt, fehlte in der Rechnung
	$rech_druck->cell(40, 5, zeile11, 0, 3);
	
	//Umschlagfenster
	$rech_druck->SetFont('FreeSans', 'U', 6);
	$rech_druck->Setxy(rand_links, 43);
	$rech_druck->cell(60, 12, absender, 0, 3);
	$rech_druck->SetFont('FreeSans', '', 10);
	
//Adressfeld
//Besitzer_id aus Rechnung holen
//2015-08-13 KM: NEU storno_aktiv
//2018-03-29 DW: noch NEUER - echter Storno
	//2026-11-28: ohne gueltige rechnung_id liefen die Abfragen unten ins Leere (HTTP 500)
	if (!isset($vso_rechnung_id) || !ctype_digit((string)$vso_rechnung_id))
		{
		die("Keine g&uuml;ltige Rechnung angegeben.");
		}
	$rechnung_id = $vso_rechnung_id;
	$db->query_params("select rechnungnummer from vs_rechnung where rechnung_id = $1", array($vso_rechnung_id));
		$rechnung_kopf = $db->fetch_row();
		$db->free_result();
		if (!$rechnung_kopf)
			{
			die("Rechnung nicht gefunden.");
			}
		$rechnungnummer_ori = $rechnung_kopf[0]; // Rechnungsnummer der Originalrechnung
		$storno_rechnung = 0;
		if (substr((string)$rechnungnummer_ori, -1) === 'S') // wenn Storno, dann
	{
		    $rechnungnummer=substr((string)$rechnungnummer_ori,0,strlen((string)$rechnungnummer_ori)-1); //Rechnungsnummer der Originalrechnung als Basis fuer die Rechnungsdaten
	    $db->query_params("select rechnung_id from vs_rechnung where rechnungnummer = $1", [(string)$rechnungnummer]);
		    $original = $db->fetch_row();
		    $db->free_result();
		    if (!$original) die("Originalrechnung nicht gefunden.");
		    $rechnung_id = $original[0];
	    $storno_rechnung = 1; // Merker dass, diese die Stornorechnung ist, das $storno_aktiv fuer beide gilt
	}
	
	
$db->query_params("select besitzer_id,anrede,titel,vorname,name,strasse,plz,wohnort," .
			"rechnungnummer,brutto,brutto_a,brutto_b,netto,betragmwst,bezahlt,offen,brutto_abgabemed," .
			"zahlfrist,zusatztext,rechnungdatum,storno_aktiv " .
			" from vs_v_rechnung where rechnung_id=$1", [(string)$rechnung_id]); //2018-04-06 DW: Anpassung an die korrekte $rechnung_id
$rechnung = $db->fetch_row();
//2026-11-28: Rechnung ohne Behandlungen/Positionen -> vs_v_rechnung liefert brutto usw. als NULL
if (!$rechnung)
	{
	die("Rechnung nicht gefunden.");
	}
$rechnung_ohne_positionen = ($rechnung[9] === null);
$db->free_result();


//2016-01-03 KM: Variablen NEU, damit es uebersichtlicher wird und beide Rechnungsdrucke gleich sind.

//Besitzerdaten
$besitzer_id = $rechnung[0];
$anrede      = $rechnung[1];
$titel       = $rechnung[2];
$vorname     = $rechnung[3];
$name        = $rechnung[4];
$strasse     = $rechnung[5];
$plz         = $rechnung[6];
$ort         = $rechnung[7];

//Rechnungsdaten
$r_rechnungnummer   = $rechnung[8];
$r_brutto           = number_format((float)($rechnung[9] ?? 0), 2, ',', ' ');
$r_brutto_a         = number_format((float)($rechnung[10] ?? 0), 2, ',', ' '); //L,M,I,R,V + A,W
$r_brutto_b         = number_format((float)($rechnung[11] ?? 0), 2, ',', ' '); //F
// 2026-07-28 DW: rohe Zahlenwerte fuer Schwellenwert-Vergleiche (if $x > 0). Der Bug im
// Original: "if ($r_brutto_b > 0)" verglich den BEREITS komma-formatierten String (z.B.
// "0,00") mit dem Integer 0 - und "0,00" > 0 ist in PHP IMMER true (nicht-numerischer
// String vs. Zahl wird als String-Vergleich ausgewertet, "0,00" ist laenger als "0" und
// damit lexikografisch "groesser"). Dadurch wurden leere USt-Bloecke nie unterdrueckt.
$r_brutto_a_raw     = (float)$rechnung[10];
$r_brutto_b_raw     = (float)$rechnung[11];
$r_bezahlt_raw      = (float)$rechnung[14];
$r_offen_raw        = (float)$rechnung[15];
//2026-07-07 DW: rohe (nicht formatierte) Werte fuer ZUGFeRD/XRechnung, number_format() liefert
//ein fuer die Bibliothek unbrauchbares String-Format (Komma als Dezimaltrenner). Explizit auf
//2 Nachkommastellen gerundet, sonst drohen Cent-Abweichungen (BR-CO-13/14/15) durch Float-Rauschen.
$zf_netto_a         = round($rechnung[10] / (1 + ($s_mwst_a / 100)), 2);
$zf_netto_b         = round($rechnung[11] / (1 + ($s_mwst_b / 100)), 2);
$zf_mwst_a          = round($rechnung[10] - $zf_netto_a, 2);
$zf_mwst_b          = round($rechnung[11] - $zf_netto_b, 2);
$r_netto_a          = number_format($zf_netto_a, 2, ',', ' ');
$r_netto_b          = number_format($zf_netto_b, 2, ',', ' ');
$r_mwst_a           = number_format($zf_mwst_a, 2, ',', ' ');
$r_mwst_b           = number_format($zf_mwst_b, 2, ',', ' ');
$r_netto            = number_format((float)($rechnung[12] ?? 0), 2, ',', ' ');
$r_betragmwst       = number_format((float)($rechnung[13] ?? 0), 2, ',', ' ');
$r_bezahlt          = number_format((float)($rechnung[14] ?? 0), 2, ',', ' ');
$r_offen            = number_format((float)($rechnung[15] ?? 0), 2, ',', ' ');
//$r_brutto_abgabemed = number_format($rechnung[16], 2, ',', ' '); // KM: wird hier nicht gebraucht
$r_zahlfrist       = $rechnung[17];
$r_zusatztext      = $rechnung[18];
$r_rechnungdatum   = $rechnung[19];
//2015-12-08 KM: NEU Storno
$r_rechnung_storno = $rechnung[20];

//2026-07-07 DW: E-Rechnung -- Rechnungsart ermitteln: Override per URL-Parameter (siehe
//rech_art_waehlen.php) hat Vorrang, sonst der beim Besitzer hinterlegte Standard.
//0 = Normal (PDF), 1 = ZUGFeRD Comfort/EN16931, 2 = XRechnung (benoetigt Leitweg-ID)
$db->query_params("select e_rechnung_typ, leitweg_id from vs_besitzer where besitzer_id=$1", array($besitzer_id));
$besitzer_erech = $db->fetch_row();
$db->free_result();
$e_rechnung_typ = (isset($vso_e_rechnung_typ) && $vso_e_rechnung_typ !== "") ? (int)$vso_e_rechnung_typ : (int)$besitzer_erech[0];
$leitweg_id     = $besitzer_erech[1];

//2026-11-28: ZUGFeRD/XRechnung verlangt mindestens eine Position und Summen (sonst TypeError in setDocumentSummation)
if ($e_rechnung_typ > 0 && $rechnung_ohne_positionen)
	{
	die("E-Rechnung nicht m&ouml;glich: Die Rechnung enth&auml;lt keine Positionen.");
	}

if ($e_rechnung_typ == 2 && empty($leitweg_id))
	{
	die("XRechnung nicht m&ouml;glich: F&uuml;r diesen Besitzer ist keine Leitweg-ID hinterlegt. " .
		"Bitte in den Besitzerstammdaten erg&auml;nzen oder eine andere Rechnungsart w&auml;hlen.");
	}

//2026-12-10: Leitweg-ID-Format und Pruefziffer (Mod 97-10) pruefen - der KoSIT-Validator
//prueft nur das Vorhandensein, Tippfehler fielen sonst erst bei der Behoerde auf
if ($e_rechnung_typ == 2)
	{
	include_once "../vs_lib/leitweg_id.php";
	$leitweg_id = leitweg_id_normalisieren($leitweg_id);
	$leitweg_fehler = leitweg_id_fehler($leitweg_id);
	if ($leitweg_fehler)
		{
		die("XRechnung nicht m&ouml;glich: " . htmlentities($leitweg_fehler, ENT_QUOTES, "UTF-8") .
			" Die Leitweg-ID wird in den Besitzerstammdaten gepflegt.");
		}
	}

if ($e_rechnung_typ > 0)
	{
	$zf_profile      = ($e_rechnung_typ == 2) ? ZugferdProfiles::PROFILE_XRECHNUNG_3 : ZugferdProfiles::PROFILE_EN16931;
	$documentBuilder = ZugferdDocumentBuilder::createNew($zf_profile);

	//Verkaeufer (Praxis) -- zeile3/zeile4 aus config.inc.php sind freie Textzeilen
	//("Strasse Hausnr." bzw. "PLZ Ort"), zeile11 enthaelt die USt-ID mit Praefix "UmsStID "
	preg_match('/^(\d{4,5})\s+(.*)$/', zeile4, $zf_seller_ort_match);
	$zf_seller_plz = $zf_seller_ort_match[1] ?? '';
	$zf_seller_ort = $zf_seller_ort_match[2] ?? zeile4;
	$zf_seller_ustid = preg_replace('/\s+/', '', preg_replace('/^UmsStID\s*/i', '', zeile11));

	$documentBuilder->setDocumentSeller(zeile2 . ' ' . zeile1);
	$documentBuilder->addDocumentSellerVATRegistrationNumber($zf_seller_ustid);
	$documentBuilder->setDocumentSellerAddress(zeile3, '', '', $zf_seller_plz, $zf_seller_ort, ZugferdCountryCodes::GERMANY);

	//2026-07-07 DW: BR-DE-1 Fix -- Zahlungsangaben (BG-16) sind bei XRechnung Pflicht.
	//zeile8/zeile9 aus config.inc.php sind freie Textzeilen mit Praefix ("IBAN ..."/"BIC ...")
	$zf_seller_iban = preg_replace('/\s+/', '', preg_replace('/^IBAN\s*/i', '', zeile8));
	$zf_seller_bic  = preg_replace('/\s+/', '', preg_replace('/^BIC\s*/i', '', zeile9));
	$documentBuilder->addDocumentPaymentMeanToCreditTransfer($zf_seller_iban, zeile2 . ' ' . zeile1, null, $zf_seller_bic);

	//2026-07-07 DW: BR-DE-2 Fix -- Verkaeuferkontakt (BG-6) ist bei XRechnung Pflicht.
	//zeile5/zeile6 aus config.inc.php sind freie Textzeilen mit Praefix ("tel ..."/"mail ...")
	$zf_seller_tel   = preg_replace('/^tel\s*/i', '', zeile5);
	$zf_seller_email = preg_replace('/^mail\s*/i', '', zeile6);
	$documentBuilder->setDocumentSellerContact(zeile1, null, $zf_seller_tel, null, $zf_seller_email);
	//2026-07-07 DW: elektronische Verkaeuferadresse (BT-34) -- dieselbe Praxis-Mailadresse wie oben
	$documentBuilder->setDocumentSellerCommunication(ZugferdElectronicAddressScheme::UNECE3155_EM, $zf_seller_email);

	//Kaeufer (Tierbesitzer)
	$documentBuilder->setDocumentBuyer(trim($titel . $vorname . " " . $name));
	$documentBuilder->setDocumentBuyerAddress($strasse, '', '', $plz, $ort, ZugferdCountryCodes::GERMANY);
	if ($e_rechnung_typ == 2)
		{
		$documentBuilder->setDocumentBuyerReference($leitweg_id);
		}
	//2026-07-07 DW: elektronische Kaeuferadresse (BT-49) -- nur wenn beim Besitzer eine Mailadresse hinterlegt ist
	$db->query_params("select mail from vs_besitzer where besitzer_id=$1", array($besitzer_id));
	$zf_besitzer_mail = $db->fetch_row()[0];
	$db->free_result();
	if (!empty($zf_besitzer_mail))
		{
		$documentBuilder->setDocumentBuyerCommunication(ZugferdElectronicAddressScheme::UNECE3155_EM, $zf_besitzer_mail);
		}
	}



//Adresse Besitzer
$rech_druck->cell(60, 5, $anrede, 0, 3);
if ($titel != "")
	$titel = $titel . " ";
$rech_druck->SetFont('FreeSans', '', 10);
$rech_druck->cell(60, 5, $titel . $vorname . " " . $name, 0, 3);
$rech_druck->cell(60, 5, $strasse, 0, 3);
$rech_druck->cell(60, 5, $plz . " " . $ort, 0, 3);

//Rechnung und Nummer
//2015-08-13 KM: NEU Storno
//2018-04-04 DW: weiter ausgebaut
if (!isset($rechnung_storno))
	{
	$rechnung_storno = "";
	}

// 2026-07-28 DW: alle festen Y-Koordinaten in diesem Block um 12mm nach oben verschoben
// (100->88 usw., Abstaende zueinander unveraendert) - vorher lag zwischen dem Adressblock
// (endet bei y=75) und der Ueberschrift eine reine Leerflaeche von 25mm, die hier nichts
// zur Lesbarkeit beitrug.
if ($r_rechnung_storno == "1" and $storno_rechnung != "1")
{
$rechnung_storno =  "        --- storniert ---";
$rech_druck->Setxy(rand_links, 88);
$rech_druck->SetFont('FreeSans', 'B', 14);
$rech_druck->cell(180, 6, "Rechnung " . $r_rechnungnummer.$rechnung_storno, 0, 0);
}
elseif ($r_rechnung_storno == "1" and $storno_rechnung == "1")
{
    $rechnung_storno =  "  --- Stornorechnung ---";
    $rech_druck->Setxy(rand_links, 78);
    $rech_druck->SetFont('FreeSans', 'B', 14);
    $rech_druck->cell(180, 6, "Rechnung " . $rechnungnummer_ori.$rechnung_storno, 0, 2);
    //$rech_druck->Setxy(rand_links, 110);
    $rech_druck->SetFont('FreeSans', '', 10);
    $rech_druck->cell(180, 6, "bezugnehmend auf Rechnung " . $r_rechnungnummer. " vom " .$r_rechnungdatum, 0, 0);
}
else {
    $rech_druck->Setxy(rand_links, 88);
    $rech_druck->SetFont('FreeSans', 'B', 14);
    $rech_druck->cell(180, 6, "Rechnung " . $r_rechnungnummer.$rechnung_storno, 0, 0);
}

//Datum
$rech_druck->SetFont('FreeSans', '', 10);
$rech_druck->setxy(rand_links + 135, 84);
$rech_druck->cell(40, 10, $r_rechnungdatum, 0, 1, "R");

//2015-11-03 KM: Kunden-Nr. eingefuegt.
$rech_druck->Setxy(rand_links, 92);
$rech_druck->SetFont('FreeSans', 'B', 10);
$rech_druck->cell(190, 12, "Kunden-Nr. " . $besitzer_id, 0, 1);


//Rechnungstext
// 2026-07-28 DW: rechnung_text_1 (frei konfigurierbarer Einleitungssatz) hatte in der
// Konfiguration ein doppeltes Leerzeichen fest eingetragen ("...fuer  Leistungen...") -
// mehrfache Leerzeichen hier generell auf eines normalisieren, statt den Konfigurationswert
// anzufassen (der bleibt frei editierbar, falls jemand bewusst mehr Abstand moechte).
$rech_druck->Setxy(rand_links, 98);
$rech_druck->SetFont('FreeSans', '', 10);
$rech_druck->cell(190, 12, preg_replace('/ {2,}/', ' ', rechnung_text_1), 0, 1);

// 2026-07-28 DW: vorher stand hier "rechnung_text_2", ein freier Konfigurationstext mit
// Leerzeichen-Padding ("Datum   Menge Anzahl Leistung/Medikamente"), der mit den echten
// Spaltenpositionen der Positionszeilen weiter unten (Zeile ~560ff., "Menge"-Zelle Breite
// 10 bei rand_links, Typ-Zelle Breite 7, Bezeichnung-MultiCell Breite 143, Preis je nach
// rech_pos_brutto bei x=175 oder x=146/185) nichts zu tun hatte - "Anzahl" hatte gar keine
// eigene Spalte. Jetzt echte, an denselben x-Positionen ausgerichtete Spaltenkoepfe.
$rech_druck->Setxy(rand_links, 114);
$rech_druck->SetFont('FreeSans', 'B', 8);
$rech_druck->cell(10, 5, "Menge", 0, 0, "R");
$rech_druck->cell(7, 5, "", 0, 0);
$rech_druck->cell(143, 5, "Leistung / Medikament", 0, 0, "L");
if (rech_pos_brutto == 1)
	{
	$rech_druck->setx(146);
	$rech_druck->cell(20, 5, "USt%", 0, 0, "R");
	$rech_druck->setx(185);
	$rech_druck->cell(10, 5, "Preis", 0, 1, "R");
	}
else
	{
	$rech_druck->setx(175);
	$rech_druck->cell(20, 5, "Preis", 0, 1, "R");
	}
$rech_druck->setx(rand_links);
$rech_druck->line($rech_druck->getx(), $rech_druck->gety(), $rech_druck->getx() + 175, $rech_druck->gety());


//2026-07-07 DW: x-Rechnung/ZUGFeRD -- Dokumentinformationen
//ACHTUNG: $r_rechnungdatum kommt als "dd.mm.YYYY" (deutsches DateStyle der DB-Verbindung), nicht "dmY"!
if ($e_rechnung_typ > 0)
	{
	$documentBuilder->setDocumentInformation(
		$r_rechnungnummer,                                  // Invoice number (BT-1)
		ZugferdInvoiceType::INVOICE,                        // Type "Invoice" (BT-3)
		DateTime::createFromFormat('d.m.Y', $r_rechnungdatum), // Invoice date (BT-2)
		ZugferdCurrencyCodes::EURO                          // Invoice currency is EUR (Euro) (BT-5)
	  );
	$documentBuilder->addDocumentNote(zeile2 . ' ' . zeile1 . PHP_EOL . zeile3 . PHP_EOL . zeile4 . PHP_EOL . 'Deutschland' . PHP_EOL . zeile11 . PHP_EOL . PHP_EOL, null, 'REG');
	}

//Schleife mit Behandlungen
$db2 = new vs_db();
$db2->connect();
//2018-03-29 DW: wg Storno und korrekter Zuordnung der Behandlungen
$rechnung_id = $vso_rechnung_id;
$db->query_params("select rechnungnummer from vs_rechnung where rechnung_id = $1", array($vso_rechnung_id));
$rechnungnummer =  $db->fetch_row()[0];
if (substr($rechnungnummer, -1) === 'S')
   {
       $rechnungnummer=substr($rechnungnummer,0,strlen($rechnungnummer)-1);
       $db->query_params("select rechnung_id from vs_rechnung where rechnungnummer = $1", [(string)$rechnungnummer]);
       $rechnung_id = $db->fetch_row()[0];
   }
   
$db->query_params("Select behandlung_id,datum,diagnose,patient_id from vs_behandlung " .
			"where rechnung_id=$1 order by patient_id,datum", [(string)$rechnung_id]);
$zf_pos_index = 0; //2026-07-07 DW: E-Rechnung -- laufende Positionsnummer ueber alle Behandlungen hinweg
//2026-07-07 DW: E-Rechnung -- fuer BR-FX-EN-04 (Liefer-/Leistungsdatum) den Behandlungszeitraum sammeln
$zf_min_datum = null;
$zf_max_datum = null;
while ($beh = $db->fetch_row())
	{
	//2015-11-03 KM: patient_id eingefuegt.
	$db2->query_params("Select tierart,rasse,name,patient_id,id from vs_patient where patient_id=$1", [(string)$beh[3]]);
	$pat = $db2->fetch_row();
	$db2->free_result();

	if ($e_rechnung_typ > 0)
		{
		$zf_beh_datum = DateTime::createFromFormat('d.m.Y', $beh[1]);
		if ($zf_beh_datum !== false)
			{
			if ($zf_min_datum === null || $zf_beh_datum < $zf_min_datum) { $zf_min_datum = $zf_beh_datum; }
			if ($zf_max_datum === null || $zf_beh_datum > $zf_max_datum) { $zf_max_datum = $zf_beh_datum; }
			}
		}
	
	//Patient und Behandlung
	//Linie
	$rech_druck->line(rand_links, $rech_druck->gety(), 195, $rech_druck->gety());
	//Angaben zum Patient
	// 2026-07-28 DW: Reihenfolge war "Patienten-Nr., Tierart, Rasse, Name, Chip-ID" - aus
	// Kundensicht rueckwaerts (interne Nr. zuerst, Name des Tieres zuletzt), und die
	// Chip-ID ($pat[4]) ist meist leer, was ein hängendes ", " am Ende hinterliess. Jetzt
	// Name zuerst, Chip-ID nur wenn vorhanden.
	$rech_druck->setx(rand_links);
	$rech_druck->SetFont('FreeSans', 'B', 10);
	$pat_zeile = $pat[2]; // Name
	$pat_arten = array_filter([$pat[0], $pat[1]], fn($t) => trim((string)$t) !== ''); // Tierart, Rasse
	if (!empty($pat_arten))
		{
		$pat_zeile .= " (" . implode(", ", $pat_arten) . ")";
		}
	$pat_zeile .= " - Patienten-Nr. " . $pat[3];
	if (trim((string)$pat[4]) !== '')
		{
		$pat_zeile .= ", Chip/Täto-ID " . $pat[4];
		}
	$rech_druck->cell(40, 10, $pat_zeile, 0, 1);
	
	//Behandlung Datum und Diagnose  
	$rech_druck->setx(rand_links);
	$rech_druck->SetFont('FreeSans', 'B', 10);
	$rech_druck->cell(40, 10, $beh[1], 0, 0);
	$rech_druck->cell(40, 10, $beh[2], 0, 3);
	
	$rech_druck->SetFont('FreeSans', '', 10);
	
	//NEU RECHBEZEICHNUNG , kontrollierte Reihenfolge der Positionstypen
	
	for ($i = 0; $i < 8; $i++)
		{
		$VS_RRF = VS_RRF; //Leistung-Medikament-Abgabemedikament-ImpfungFutter_Fremdleistung-Verbrauchsmaterial
		$typ    = $VS_RRF[$i]; //VS_RRF=Rechnungsreihenfolge in config.inc.php
		// 2014-05-23 KM: "ORDER BY behposition_id" eingefügt, damit die Reihenfolge in der Rechnung stimmt.
		// Reihenfolge wird so ausgegeben, wie sie angelegt wurde.
		//2015-11-19 KM: mwst $row[7] eingefuegt

		$db2->query_params("Select menge,typ,rechbezeichnung,brutto,netto,bezeichnung,ziffer,mwst, " . umwidmung_druckspalte($db2, true) . " from vs_behposition " .
					"where behandlung_id=$1 and typ=$2 ORDER BY behposition_id", [(string)$beh[0], (string)$typ]);
		
		while ($row = $db2->fetch_row())
			{
			//v.a. fuer alte Rechnungen....  ohne Rechbezeichnung
			if ($row[2] == "")
				$row[2] = $row[5];

			//2026-07-07 DW: E-Rechnung -- Position spiegeln. $row: 0=menge,1=typ,2=rechbezeichnung,
			//3=brutto(Zeile),4=netto(Zeile),5=bezeichnung,6=ziffer,7=mwst
			if ($e_rechnung_typ > 0)
				{
				$zf_pos_index++;
				$zf_menge = ($row[0] != 0) ? $row[0] : 1;
				$documentBuilder->addNewPosition((string)$zf_pos_index);
				$documentBuilder->setDocumentPositionProductDetails($row[2] . ($row[8] !== null && $row[8] !== '' ? "\n" . $row[8] : ''));
				$documentBuilder->setDocumentPositionNetPrice($row[4] / $zf_menge);
				$documentBuilder->setDocumentPositionQuantity($row[0], ZugferdUnitCodes::REC20_PIECE);
				$documentBuilder->addDocumentPositionTax(ZugferdVatCategoryCodes::STAN_RATE, ZugferdVatTypeCodes::VALUE_ADDED_TAX, $row[7]);
				$documentBuilder->setDocumentPositionLineSummation($row[4]);
				}

			$rech_druck->setx(rand_links);
			$rech_druck->cell(10, 5, ptc($row[0]), 0, 0, "R");
			$rech_druck->cell(7, 5, $row[1], 0, 0);
			$y1 = $rech_druck->GetY();
			//Schalter,ob die GOT-Ziffer angegeben wird
			if (rechnung_show_got == 1)
				{
				if ($row[1] == "L")
					$row[2] = $row[2] . " (" . $row[6] . ")";
				}
			// Schalter ob angewandte Medikamente mit Namen angegeben werden   
			if (rechnung_show_m_med != 1)
				{
				if ($row[1] == "M")
					$row[2] = "angewandtes Medikament";
				}
			if (trim((string)$row[8]) !== '') $row[2] .= "\n" . $row[8];
			$rech_druck->MultiCell(143, 5, $row[2], "0", "L", "0", "1");
			$y2 = $rech_druck->GetY();
		
			//2015-12-05 KM: Einzelpositionen --> BRUTTO mit Umsatzsteuersatz
			if (rech_pos_brutto == 1)
				{
				$rech_druck->sety($y1);
				$rech_druck->setx(146);
				$rech_druck->cell(20, 5, ptc($row[7]), 0, 1, "R");
				
				$rech_druck->sety($y1);
				$rech_druck->setx(185);
				$rech_druck->cell(10, 5, ptc($row[3]) . " " . pdf_currency_string, 0, 1, "R");
				
				$rech_druck->sety($y2);
				}
			
			//2015-12-05 KM: Einzelpositionen --> NETTO ohne Umsatzsteuersatz
			else
				{
				$rech_druck->sety($y1);
				$rech_druck->setx(175);
				$rech_druck->cell(20, 5, ptc($row[4]) . " " . pdf_currency_string, 0, 1, "R");
				
				$rech_druck->sety($y2);
				}
			}
		$db2->free_result();
		}

	}

//2026-07-07 DW: E-Rechnung -- Steuer-Aufschluesselung + Summation. $rechnung[10]/[11] = brutto_a/brutto_b
//(roh, aus vs_v_rechnung), $zf_netto_a/$zf_netto_b/$zf_mwst_a/$zf_mwst_b weiter oben berechnet.
if ($e_rechnung_typ > 0)
	{
	//2026-07-07 DW: BR-FX-EN-04 Fix -- Liefer-/Leistungsdatum ist Pflicht (BT-72 oder BG-14).
	//Bei mehreren Behandlungsterminen wird der Zeitraum (fruehester bis spaetester Termin) gesetzt,
	//bei genau einem Termin reicht ein einzelnes Datum. Ohne Behandlung (Sonderfall) faellt es auf
	//das Rechnungsdatum zurueck, damit die Regel in jedem Fall erfuellt ist.
	if ($zf_min_datum !== null && $zf_max_datum !== null && $zf_min_datum == $zf_max_datum)
		{
		$documentBuilder->setDocumentSupplyChainEvent($zf_min_datum);
		}
	elseif ($zf_min_datum !== null && $zf_max_datum !== null)
		{
		$documentBuilder->setDocumentBillingPeriod($zf_min_datum, $zf_max_datum, $zf_min_datum->format('d.m.Y') . ' - ' . $zf_max_datum->format('d.m.Y'));
		}
	else
		{
		$documentBuilder->setDocumentSupplyChainEvent(DateTime::createFromFormat('d.m.Y', $r_rechnungdatum));
		}

	if ($rechnung[10] > 0)
		{
		$documentBuilder->addDocumentTax(ZugferdVatCategoryCodes::STAN_RATE, ZugferdVatTypeCodes::VALUE_ADDED_TAX, $zf_netto_a, $zf_mwst_a, $s_mwst_a);
		}
	if ($rechnung[11] > 0)
		{
		$documentBuilder->addDocumentTax(ZugferdVatCategoryCodes::STAN_RATE, ZugferdVatTypeCodes::VALUE_ADDED_TAX, $zf_netto_b, $zf_mwst_b, $s_mwst_b);
		}
	//2026-07-07 DW: BR-CO-16 Fix -- duePayable (BT-115) muss = grandTotal (BT-112) - prepaid (BT-113)
	//+ rounding (BT-114) sein. Vorher fehlten totalPrepaidAmount und roundingAmount komplett (blieben
	//null), wodurch die Gleichung bei jeder bereits (teil-)bezahlten Rechnung nicht mehr aufging.
	$documentBuilder->setDocumentSummation($rechnung[9], $rechnung[15], $rechnung[12], 0.0, 0.0, $rechnung[12], $rechnung[13], 0.0, $rechnung[14]);
	}

$rech_druck->SetFont('FreeSans', '', 10);



//2015-12-05 KM: Version Einzelpositionen BRUTTO
if (rech_pos_brutto == 1)
	{
	$rech_druck->setx(rand_links);
	$rech_druck->SetFont('FreeSans', 'B', 10);
	$rech_druck->Cell(175, 8, "Gesamtsumme: $r_brutto"." ". pdf_currency_string, "l", 1, "R");
	}

//2015-12-05 KM: Version wenn Einzelpositionen BRUTTO
if (rech_pos_brutto == 1)
	{
	//Summen
	if ($r_brutto_b_raw > 0) //netto b $dummy_B
		{
		$rech_druck->setx(rand_links + 96);
		$rech_druck->SetFont('FreeSans', '', 8);
		$rech_druck->cell(56, 4, "Brutto ". $dummy_B ." % USt: ", 0, 0 , "R");
		$rech_druck->cell(23, 4, "$r_brutto_b"." ". pdf_currency_string, 0, 1, "R");  //Teilbetrag in EUR
		
		$rech_druck->setx(rand_links + 96);
		$rech_druck->SetFont('FreeSans', '', 8);
		$rech_druck->cell(56, 4, $dummy_B ." % USt: ", 0, 0 , "R");
		$rech_druck->cell(23, 4, "$r_mwst_b"." ". pdf_currency_string, 0, 1, "R");  //Teilbetrag in EUR
		
		$rech_druck->setx(rand_links + 96);
		$rech_druck->SetFont('FreeSans', '', 8);
		$rech_druck->cell(56, 4, "Netto ". $dummy_B ." % USt: ", 0, 0 , "R");
		$rech_druck->cell(23, 4, "$r_netto_b"." ". pdf_currency_string, 0, 1, "R");  //Teilbetrag in EUR
		
		//Dummy wegen Abstand
		$rech_druck->setx(rand_links + 96);
		$rech_druck->Cell(175, 1, " ", "l", 1, "R");
		}

	if ($r_brutto_a_raw > 0) //netto a $dummy_A
		{
		$rech_druck->setx(rand_links + 96);
		$rech_druck->SetFont('FreeSans', '', 8);
		$rech_druck->cell(56, 4, "Brutto ". $dummy_A ." % USt: ", 0, 0 , "R");
		$rech_druck->cell(23, 4, "$r_brutto_a"." ". pdf_currency_string, 0, 1, "R");  //Teilbetrag in EUR
		
		$rech_druck->setx(rand_links + 96);
		$rech_druck->SetFont('FreeSans', '', 8);
		$rech_druck->cell(56, 4, $dummy_A ." % USt: ", 0, 0 , "R");
		$rech_druck->cell(23, 4, "$r_mwst_a"." ". pdf_currency_string, 0, 1, "R");  //Teilbetrag in EUR
		
		$rech_druck->setx(rand_links + 96);
		$rech_druck->SetFont('FreeSans', '', 8);
		$rech_druck->cell(56, 4, "Netto ". $dummy_A ." % USt: ", 0, 0 , "R");
		$rech_druck->cell(23, 4, "$r_netto_a"." ". pdf_currency_string, 0, 1, "R");  //Teilbetrag in EUR
		
		//Dummy wegen Abstand
		$rech_druck->setx(rand_links + 96);
		$rech_druck->Cell(175, 1, " ", "l", 1, "R");
		}
	}
//2015-12-05 KM: Version wenn Einzelpositionen NETTO
else
	{
	//Dummy wegen Abstand
	$rech_druck->setx(rand_links);
	$rech_druck->Cell(175, 1, " ", "l", 1, "R");
	
	//Summen
	if ($r_brutto_b_raw > 0) //netto b $dummy_B
		{
		$rech_druck->setx(rand_links + 96);
		$rech_druck->SetFont('FreeSans', '', 8);
		$rech_druck->cell(56, 4, "Netto ". $dummy_B ." % USt: ", 0, 0 , "R");
		$rech_druck->cell(23, 4, "$r_netto_b"." ". pdf_currency_string, 0, 1, "R");  //Teilbetrag in EUR
		
		$rech_druck->setx(rand_links + 96);
		$rech_druck->SetFont('FreeSans', '', 8);
		$rech_druck->cell(56, 4, $dummy_B ." % USt: ", 0, 0 , "R");
		$rech_druck->cell(23, 4, "$r_mwst_b"." ". pdf_currency_string, 0, 1, "R");  //Teilbetrag in EUR
		
		//Dummy wegen Abstand
		$rech_druck->setx(rand_links + 96);
		$rech_druck->Cell(175, 1, " ", "l", 1, "R");
		}

	if ($r_brutto_a_raw > 0) //netto a $dummy_A
		{
		$rech_druck->setx(rand_links + 96);
		$rech_druck->SetFont('FreeSans', '', 8);
		$rech_druck->cell(56, 4, "Netto ". $dummy_A ." % USt: ", 0, 0 , "R");
		$rech_druck->cell(23, 4, "$r_netto_a"." ". pdf_currency_string, 0, 1, "R");  //Teilbetrag in EUR
		
		$rech_druck->setx(rand_links + 96);
		$rech_druck->SetFont('FreeSans', '', 8);
		$rech_druck->cell(56, 4, $dummy_A ." % USt: ", 0, 0 , "R");
		$rech_druck->cell(23, 4, "$r_mwst_a"." ". pdf_currency_string, 0, 1, "R");  //Teilbetrag in EUR
		
		//Dummy wegen Abstand
		$rech_druck->setx(rand_links + 96);
		$rech_druck->Cell(175, 1, " ", "l", 1, "R");
		}
	
	$rech_druck->setx(rand_links);
	$rech_druck->SetFont('FreeSans', 'B', 10);
	$rech_druck->Cell(175, 8, "Gesamtsumme: $r_brutto"." ". pdf_currency_string, "l", 1, "R");
	
	//Dummy wegen Abstand
	$rech_druck->setx(rand_links + 96);
	$rech_druck->Cell(175, 1, " ", "l", 1, "R");
	}
	
//2015-03-21 KM: NEU Die einzelnen Teilzahlungsbetraege mit Datum aufschluesseln
// 2026-07-28 DW: derselbe String-vs-Zahl-Vergleichsbug wie bei r_brutto_a/b - mit dem
// formatierten String war diese Bedingung immer true, wodurch auf voellig unbezahlten
// Rechnungen faelschlich eine "Bezahlt: 0,00 EUR"-Zeile erschien.
$zw_legende = ""; //2026-07-28 DW: siehe unten, gefuellt nur wenn Zahlweise-Kuerzel gedruckt wurden
if ($r_bezahlt_raw > 0) //bezahlt
	{
	//2026-07-28 DW: Zahlweise-Kuerzel (z.B. "B") wurden bisher ohne Erklaerung gedruckt -
	//anders als die Positions-Kuerzel L/M/F/I/R/V/W, die unten in der Zeichenerklaerung
	//stehen. Aus vs_zahlweise (kurz/bezeichnung) eine Kuerzel->Klartext-Zuordnung holen,
	//damit auch individuell angelegte Zahlweisen automatisch korrekt erklaert werden.
	$db->query("select kurz, bezeichnung from vs_zahlweise");
	$zw_namen = array();
	while ($zw = $db->fetch_row())
		{
		$zw_namen[$zw[0]] = $zw[1];
		}
	$db->free_result();
	$zw_verwendet = array();

	//Datenbankabfrage der bezahlten Teilbetraege ----------------------
	$db->query_params("select datum,betrag,typ from vs_rech_bez where rechnung_id=$1 order by datum", array($vso_rechnung_id));

	//Teilbetraege Schleifen durchlaufen
	while ($teilzahlung = $db->fetch_row())
		{
		//Teilbetraege Schleifen drucken
		$rech_druck->setx(rand_links + 96);
		$rech_druck->SetFont('FreeSans', '', 10);
		$rech_druck->cell(24, 6, "Bezahlt am: ", 0, 0);
		$rech_druck->cell(24, 6, $teilzahlung[0], 0, 0);  //Datum
		$rech_druck->cell(8, 6, $teilzahlung[2], 0, 0);   //Zahlweise Typ
		//2014-01-05 KM: ptc() fuer korrekte Komma-Formatierung
		$rech_druck->cell(23, 6, ptc($teilzahlung[1]) . " " . pdf_currency_string, 0, 1, "R");  //Teilbetrag in EUR
		$zw_verwendet[$teilzahlung[2]] = true;
		}
	//2015-03-21 KM: Teilzahlungsbetraege Ende -------------------------

	$zw_teile = array();
	foreach (array_keys($zw_verwendet) as $zw_kurz)
		{
		$zw_teile[] = $zw_kurz . " = " . ($zw_namen[$zw_kurz] ?? $zw_kurz);
		}
	if (!empty($zw_teile))
		{
		$zw_legende = implode("    ", $zw_teile);
		}

	$rech_druck->setx(rand_links);
	$rech_druck->SetFont('FreeSans', 'B', 10);
	//2018-0404 DW: Fuer STORNO! - (Minus) eingefuegt
	if ($storno_rechnung == "1")	    $rech_druck->Cell(175, 8, "Bezahlt: -$r_bezahlt"." ". pdf_currency_string, "l", 1, "R");
	   else $rech_druck->Cell(175, 8, "Bezahlt: $r_bezahlt"." ". pdf_currency_string, "l", 1, "R");
	}

// 2026-07-28 DW: "Rechnungsbetrag" umbenannt in "Offener Betrag" - $r_offen ist der noch
// zu zahlende Restbetrag, nicht die Rechnungssumme. Direkt unter "Gesamtsumme"/"Bezahlt"
// hiess das im Original irrefuehrend so, als waere es ein dritter, eigener Gesamtbetrag.
$rech_druck->setx(rand_links);
$rech_druck->SetFont('FreeSans', 'B', 10);
$rech_druck->cell(175, 8, "Offener Betrag: " . $r_offen . " " . pdf_currency_string, 0, 1, "R");

// Dummy wegen Abstand
$rech_druck->setx(rand_links);
$rech_druck->Cell(175, 1, "", "", 1);

//Nachbemerkung
// 2026-07-28 DW: Faelligkeitshinweis + Zahlfrist wurden bisher immer gedruckt, auch wenn
// die Rechnung (wie hier) bereits voll bezahlt ist ($r_offen_raw <= 0) - das wirkt
// widerspruechlich ("bitte ueberweisen Sie", obwohl schon bezahlt). Bei offenem Betrag > 0
// wie gehabt, sonst ein kurzer Dank statt Zahlungsaufforderung.
if ($r_offen_raw > 0)
	{
	$rech_druck->SetFont('FreeSans', '', 10);
	$rech_druck->setx(rand_links);
	$rech_druck->MultiCell(175, 5, rechnung_nb_text . "", "0", "L");

	//Zahlfrist
	$rech_druck->setx(rand_links);
	$rech_druck->SetFont('FreeSans', 'B', 10);
	$rech_druck->MultiCell(175, 5, "Zahlfrist: " . $r_zahlfrist, "0", "L");
	}
else
	{
	$rech_druck->SetFont('FreeSans', '', 10);
	$rech_druck->setx(rand_links);
	$rech_druck->MultiCell(175, 5, "Vielen Dank, die Rechnung ist beglichen.", "0", "L");
	}

//2015-03-18 KM: neu Dummy wegen Abstand
$rech_druck->setx(rand_links);
$rech_druck->Cell(175, 1, "", "", 1);

//Schlusstext
$rech_druck->setx(rand_links);
$rech_druck->SetFont('FreeSans', '', 8);
$rech_druck->MultiCell(175, 5, rechnung_text_ende, "0", "L");

//Zusatztext
if ($r_zusatztext != "")
	{
	//2015-03-18 KM: neu Dummy wegen Abstand
	$rech_druck->setx(rand_links);
	$rech_druck->Cell(175, 1, "", "", 1);
	
	$rech_druck->setx(rand_links);
	$rech_druck->SetFont('FreeSans', '', 10);
	$rech_druck->MultiCell(175, 5, $r_zusatztext, "0", "L");
	}

//Zeichenerklaerung
$rech_druck->setx(rand_links);
$rech_druck->SetFont('FreeSans', "", 8);
$rech_druck->setfillcolor("555");
$rech_druck->Cell(175, 5, "L = Leistung (GOT)    A/M = Medikament    F = Futtermittel    I = Impfung    R = Fremdleistung    V = Verbrauchsmaterial    W = Warenartikel", 1, 1, "C", 1);

//2026-07-28 DW: Erklaerung der Zahlweise-Kuerzel (z.B. "B = Barzahlung"), siehe oben -
//nur wenn auf dieser Rechnung ueberhaupt Zahlweise-Kuerzel gedruckt wurden.
if ($zw_legende !== "")
	{
	$rech_druck->setx(rand_links);
	$rech_druck->Cell(175, 5, $zw_legende, 1, 0, "C", 1);
	}

	//2021-01-04 DW: ab hier TSE Datenblock
			//Dummy wegen Abstand
if((tse_id)!=''){
			$rech_druck->setx(rand_links + 96);
			$rech_druck->Cell(175, 1, " ", "l", 1, "R");
			$rech_druck->setx(rand_links);
			$rech_druck->Cell(175, 1, "", "", 1);
			$rech_druck->setx(rand_links);
			$rech_druck->line($rech_druck->getx(), $rech_druck->gety() + 1, $rech_druck->getx() + 175, $rech_druck->gety() + 1);
			$rech_druck->setx(rand_links);
			$rech_druck->Cell(175, 1, "", "", 1);


			$sql     = "SELECT vt.json
           FROM vs_bezahlt vb,
            vs_rechnung vr,
            vs_besitzer vs,
            vs_transaction vt,
            vs_user vu
          WHERE vt.transaction_id = vb.transaction_id AND vb.rechnung_id = vr.rechnung_id AND vt.latest_revision > 1 
          AND vr.besitzer_id = vs.besitzer_id AND vr.user_id = vu.user_id  and vr.rechnungnummer =$1";
	
		  $db->query_params($sql, [(string)$rechnungnummer_ori]);
		  //$json = file_get_contents(datadir . $rechnungnummer_ori.'1.json');
		  $transaktion = $db->fetch_row();
		  $db->free_result();
		  $json = $transaktion[0] ?? null;
	//print_r ('json data: ' . $json);
	$data = is_string($json) && $json !== '' ? json_decode($json) : null;
	$transaction_id = is_object($data) ? ($data->{'_id'} ?? '') : '';
	if($transaction_id!=''){	//nur wenn eine transaction von der TSE vorhanden ist!
			$rech_druck->setx(rand_links);
			$rech_druck->SetFont('FreeSans', '', 8); //einmalig die Schriftart
	$rech_druck->cell(175, 8, "TSE Transaktionsnr.: " . $data->{'number'} );
			//Dummy wegen Abstand
			$rech_druck->setx(rand_links + 96);
			$rech_druck->Cell(175, 1, " ", "l", 1, "R");
			$rech_druck->setx(rand_links);

	$rech_druck->cell(175, 8, "TSE Start: " . gmdate("d-m-Y H:i:s", $data->{'time_start'}));
			//Dummy wegen Abstand
			$rech_druck->setx(rand_links + 96);
			$rech_druck->Cell(175, 1, " ", "l", 1, "R");
			$rech_druck->setx(rand_links);
	$rech_druck->cell(175, 8, "TSE Finish: " . gmdate("d-m-Y H:i:s", $data->{'time_end'}) );
			//Dummy wegen Abstand
			$rech_druck->setx(rand_links + 96);
			$rech_druck->Cell(175, 1, " ", "l", 1, "R");
			$rech_druck->setx(rand_links);
	$rech_druck->cell(175, 8, "TSE Signatur: " . $data->{'signature'}->{'value'} );
			//Dummy wegen Abstand
			$rech_druck->setx(rand_links + 96);
			$rech_druck->Cell(175, 1, " ", "l", 1, "R");
			$rech_druck->setx(rand_links);
	$rech_druck->cell(175, 8, "TSE Seriennummer: " . $data->{'client_serial_number'} );
			//Dummy wegen Abstand
			$rech_druck->setx(rand_links + 96);
			$rech_druck->Cell(175, 1, " ", "l", 1, "R");
			$rech_druck->setx(rand_links);
	$rech_druck->cell(175, 8, "TSE Signaturcount: " . $data->{'signature'}->{'counter'} );
			//Dummy wegen Abstand
			$rech_druck->setx(rand_links + 96);
			$rech_druck->Cell(175, 1, " ", "l", 1, "R");
			$rech_druck->setx(rand_links);
	$rech_druck->cell(175, 8, "TSE Zeitformat: " . $data->{'log'}->{'timestamp_format'} );
			//Dummy wegen Abstand
			$rech_druck->setx(rand_links + 96);
			$rech_druck->Cell(175, 1, " ", "l", 1, "R");
			$rech_druck->setx(rand_links);
	$rech_druck->cell(175, 8, "TSE Algorithmus: " . $data->{'signature'}->{'algorithm'} );
			//Dummy wegen Abstand
			$rech_druck->setx(rand_links + 96);
			$rech_druck->Cell(175, 7, " ", "l", 1, "R");
			$rech_druck->setx(rand_links);	
	$rech_druck->Multicell(175, 8, "TSE QR Code Data: " . $data->{'qr_code_data'} );
			//Dummy wegen Abstand
			$rech_druck->setx(rand_links + 96);
			$rech_druck->Cell(175, 7, " ", "l", 1, "R");
			$rech_druck->setx(rand_links);	
	$rech_druck->Multicell(175, 8, "TSE PublicKey: " . $data->{'signature'}->{'public_key'} );
			//Dummy wegen Abstand
			$rech_druck->setx(rand_links + 96);
			$rech_druck->Cell(175, 1, " ", "l", 1, "R");
			$rech_druck->setx(rand_links);	
		$json_metadata=$data->{'metadata'} ?? [];
				$metadata = '';
				foreach ((is_array($json_metadata) || is_object($json_metadata)) ? $json_metadata : [] as $key => $value){
				$metadata = $metadata . "$key: $value\n"; }
			$rech_druck->Multicell(175, 8, "Zusatzinfos: \n" .  $metadata) ;
					//Dummy wegen Abstand
					$rech_druck->setx(rand_links + 96);
					$rech_druck->Cell(175, 7, " ", "l", 1, "R");
					$rech_druck->setx(rand_links);	

	// Ohne QR-Daten der TSE-Transaktion kein PDF - klare Meldung statt Abbruch in TCPDF.
	if (!isset($data->{'qr_code_data'}) || $data->{'qr_code_data'} === '')
		{
		die("PDF nicht m&ouml;glich: Zur TSE-Transaktion dieser Rechnung fehlen die QR-Code-Daten. Bitte den Administrator informieren.");
		}
	// 2026-12-12: QR-Code direkt mit dem in TCPDF eingebauten Generator (Vektor, ohne
	// PNG-Zwischendatei und ohne das aufgegebene phpqrcode). Gleiche Groesse wie das
	// fruehere 3-px-PNG bei Bildskalierung 1,25: Modul 2,4 pt, Ruhezone 4 Module.
	$rech_druck->setx(rand_links);
	$rech_druck->write2DBarcode($data->{'qr_code_data'}, 'QRCODE,L', '', '', '', '',
		array('module_width' => 2.4, 'module_height' => 2.4, 'padding' => 4,
		      'border' => false, 'fgcolor' => array(0, 0, 0), 'bgcolor' => false));
	}
}

//2016-01-06 KM:
//reset pointer to the last page
$rech_druck->lastPage();



// ---------------------------------------------------------------------
//Close and output PDF document

//Dateiname=Rechnungnummer
//2016-01-02 KM: kein Pfad im Dateinamen
//$f_name =       "../../vsdata/rechnungen/".$r_rechnungnummer.".pdf";
$f_name =       $r_rechnungnummer.".pdf";
ob_clean(); //2015-12-05 KM: ob_clean() eingefuegt, damit kein Fehler "Headers already sent" kommt, wenn doch schon etwas ausgegeben wurde.
ob_start();
//2026-07-07 DW: E-Rechnung -- bei aktivierter ZUGFeRD/XRechnung-Rechnungsart wird die erzeugte
//XML in das bereits fertige TCPDF-PDF eingebettet (PDF/A-3-Konvertierung macht die Bibliothek selbst)
if ($e_rechnung_typ > 0)
	{
	$zf_pdf_content = $rech_druck->Output($f_name, 'S'); //als String zurueckgeben, noch nicht an den Browser senden
	$zugferdDocumentPdfBuilder = ZugferdDocumentPdfBuilder::fromPdfString($documentBuilder, $zf_pdf_content);
	$zugferdDocumentPdfBuilder->generateDocument();
	$zugferdDocumentPdfBuilder->saveDocumentInline($f_name);
	}
else
	{
	$rech_druck->Output($f_name,'I');
	}
ob_end_flush();


//----------------Ende des Dokumentes-----------------------------------
$db->free_result();

// Eine Vorschau ist keine Ausgabe und bucht keine Zahlungen.
if (RECHNUNG_VORSCHAU) {
    $db->close();
    return;
}

//jetzt noch das Ausgabedatum der Rechnung ggf. umaendern
$heute = today();
$db->query_params("Update vs_rechnung set ausgabedatum= $1 where rechnung_id=$2", array($heute, $vso_rechnung_id));
// Direkt auf Gebucht, da ausgedruckt
// 2018-03-27 DW: Gebucht!
$db->query_params("Update vs_bezahlt set gebucht= '1' where rechnung_id=$1", array($vso_rechnung_id));
$db->free_result();

$db->close();

?>
