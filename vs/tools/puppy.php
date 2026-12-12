<?php
/*
 *      puppy.php
 *      
 *      Copyright (C)  2005 - 2012 © Dr. Norbert Klumpp
 *      
 *      Copyright (C)  2013 - 2015 © Vetsoft Office Projekt <http://www.http://www.vetsoft.de/>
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



// 2015-01-06 KM: Fuer PHP 5.5.9 angepasst.



header("Content-type:image/png");

//bei Einbindung externer Units ->Fehler, deshalb (vereinfachte) Definition vorhandener Funktionen 

function ctp($f)
	{
	$f = @str_replace(",", ".", $f);
	return $f;
	}

//gibt das heutige Datum zurueck
function today()
	{
	$date = getdate();
	foreach ($date as $item => $value)
		{
		if ($value < 10)
			$date[$item] = "0" . $value;
		}
	return $date['mday'] . "." . $date['mon'] . "." . $date['year'];
	} // switc


function str2date($datestring)
	{
	return mktime(0, 0, 0, intval(substr($datestring, 3, 2)), intval(substr($datestring, 0, 2)), intval(substr($datestring, 6, 4)));
	}



extract($_REQUEST, EXTR_PREFIX_ALL | EXTR_REFS, 'vso');
if (function_exists('vs_request_ids_normalisieren')) { vs_request_ids_normalisieren(); }

class puppy
	{
	
	public $p1_g;
	public $p1_a;
	public $p2_g;
	public $p2_a;
	public $p3_g;
	public $p3_a;
	public $p4_g;
	public $p4_a;
	public $heute_g;
	public $heute_a;
	public $linien;
	public $max;
	public $geburtstag;
	public $gewicht;
	public $endgewicht;
	public $name;
	public $rasse;
	public $besname;
	public $alter;
	
	
	public function __construct($besname, $name, $rasse, $geburtstag, $gewicht, $endgewicht)
		{
		$this->geburtstag = $geburtstag;
		$this->gewicht    = ctp($gewicht);
		$this->endgewicht = ctp($endgewicht);
		$this->patname    = $name;
		$this->patrasse   = $rasse;
		$this->besname    = $besname;
		$this->alter      = round((time() - str2date($this->geburtstag)) / (86400 * 7));
		//$this->alter= 15;  
		}
	public function berechnung()
		{
		
		// Welpen bis 5kg
		if ($this->endgewicht <= 5)
			{
			if ($this->endgewicht <= 1)
				{
				$this->max    = 1;
				$this->linien = 5;
				}
			;
			if (($this->endgewicht > 1) and ($this->endgewicht <= 2))
				{
				$this->max    = 2;
				$this->linien = 4;
				}
			;
			if (($this->endgewicht > 2) and ($this->endgewicht <= 3))
				{
				$this->max    = 3;
				$this->linien = 6;
				}
			;
			if (($this->endgewicht > 3) and ($this->endgewicht <= 4))
				{
				$this->max    = 4;
				$this->linien = 4;
				}
			;
			if (($this->endgewicht > 4) and ($this->endgewicht <= 5))
				{
				$this->max    = 5;
				$this->linien = 5;
				}
			;
			
			$this->heute_g = $this->gewicht;
			$this->heute_a = $this->alter;
			$this->p1_g    = $this->endgewicht * 0.39;
			$this->p1_a    = 10;
			$this->p2_g    = $this->endgewicht * 0.51;
			$this->p2_a    = 14;
			$this->p3_g    = $this->endgewicht * 0.80;
			$this->p3_a    = 26;
			$this->p4_g    = $this->endgewicht;
			$this->p4_a    = 52;
			}
		; //welpen bis 5kg
		
		
		// Welpen von 5kg bis 14 kg
		if (($this->endgewicht > 5) and ($this->endgewicht <= 14))
			{
			if ($this->endgewicht * 0.96 <= 5)
				{
				$this->max    = 5;
				$this->linien = 5;
				}
			;
			if (($this->endgewicht * 0.96 > 5) and ($this->endgewicht * 0.96 <= 6))
				{
				$this->max    = 6;
				$this->linien = 6;
				}
			;
			if (($this->endgewicht * 0.96 > 6) and ($this->endgewicht * 0.96 <= 7))
				{
				$this->max    = 7;
				$this->linien = 7;
				}
			;
			if (($this->endgewicht * 0.96 > 7) and ($this->endgewicht * 0.96 <= 8))
				{
				$this->max    = 4;
				$this->linien = 8;
				}
			;
			if (($this->endgewicht * 0.96 > 8) and ($this->endgewicht * 0.96 <= 10))
				{
				$this->max    = 10;
				$this->linien = 5;
				}
			;
			
			if (($this->endgewicht * 0.96 > 10) and ($this->endgewicht * 0.96 <= 15))
				{
				$this->max    = 15;
				$this->linien = 5;
				}
			;
			$this->heute_g = $this->gewicht;
			$this->heute_a = $this->alter;
			$this->p1_g    = $this->endgewicht * 0.32;
			$this->p1_a    = 10;
			$this->p2_g    = $this->endgewicht * 0.47;
			$this->p2_a    = 14;
			$this->p3_g    = $this->endgewicht * 0.76;
			$this->p3_a    = 26;
			$this->p4_g    = $this->endgewicht * 0.96;
			$this->p4_a    = 52;
			}
		; //welpen von 5kg  bis 14 kg
		
		
		// Welpen von >14 kg bis 27 kg
		if (($this->endgewicht > 14) and ($this->endgewicht <= 27))
			{
			if ($this->endgewicht * 0.94 <= 15)
				{
				$this->max    = 15;
				$this->linien = 5;
				}
			;
			if (($this->endgewicht * 0.94 > 15) and ($this->endgewicht * 0.94 <= 20))
				{
				$this->max    = 20;
				$this->linien = 4;
				}
			;
			if (($this->endgewicht * 0.94 > 20) and ($this->endgewicht * 0.94 <= 25))
				{
				$this->max    = 25;
				$this->linien = 5;
				}
			;
			if (($this->endgewicht * 0.94 > 25) and ($this->endgewicht * 0.94 <= 30))
				{
				$this->max    = 30;
				$this->linien = 6;
				}
			;
			$this->heute_g = $this->gewicht;
			$this->heute_a = $this->alter;
			$this->p1_g    = $this->endgewicht * 0.22;
			$this->p1_a    = 8;
			$this->p2_g    = $this->endgewicht * 0.52;
			$this->p2_a    = 16;
			$this->p3_g    = $this->endgewicht * 0.70;
			$this->p3_a    = 26;
			$this->p4_g    = $this->endgewicht * 0.94;
			$this->p4_a    = 52;
			}
		; //welpen von 14 kg  bis 27 kg
		
		
		
		// Welpen von >27 kg bis 45 kg
		if (($this->endgewicht > 27) and ($this->endgewicht <= 45))
			{
			if ($this->endgewicht * 0.83 <= 25)
				{
				$this->max    = 25;
				$this->linien = 5;
				}
			;
			if (($this->endgewicht * 0.83 > 25) and ($this->endgewicht * 0.83 <= 30))
				{
				$this->max    = 30;
				$this->linien = 6;
				}
			;
			if (($this->endgewicht * 0.83 > 30) and ($this->endgewicht * 0.83 <= 35))
				{
				$this->max    = 35;
				$this->linien = 7;
				}
			;
			if (($this->endgewicht * 0.83 > 35) and ($this->endgewicht * 0.83 <= 40))
				{
				$this->max    = 40;
				$this->linien = 8;
				}
			;
			if (($this->endgewicht * 0.83 > 40) and ($this->endgewicht * 0.83 <= 45))
				{
				$this->max    = 45;
				$this->linien = 9;
				}
			;
			$this->heute_g = $this->gewicht;
			$this->heute_a = $this->alter;
			$this->p1_g    = $this->endgewicht * 0.2;
			$this->p1_a    = 8;
			$this->p2_g    = $this->endgewicht * 0.47;
			$this->p2_a    = 16;
			$this->p3_g    = $this->endgewicht * 0.64;
			$this->p3_a    = 26;
			$this->p4_g    = $this->endgewicht * 0.84;
			$this->p4_a    = 52;
			}
		; //welpen von 27 kg  bis 45 kg
		
		
		// Welpen ueber 45 kg
		if ($this->endgewicht > 45)
			{
			if ($this->endgewicht * 0.80 <= 40)
				{
				$this->max    = 40;
				$this->linien = 4;
				}
			;
			if (($this->endgewicht * 0.80 > 40) and ($this->endgewicht * 0.80 <= 50))
				{
				$this->max    = 50;
				$this->linien = 5;
				}
			;
			if (($this->endgewicht * 0.80 > 50) and ($this->endgewicht * 0.80 <= 60))
				{
				$this->max    = 60;
				$this->linien = 6;
				}
			;
			if (($this->endgewicht * 0.80 > 60) and ($this->endgewicht * 0.80 <= 70))
				{
				$this->max    = 70;
				$this->linien = 7;
				}
			;
			if (($this->endgewicht * 0.80 > 70) and ($this->endgewicht * 0.80 <= 80))
				{
				$this->max    = 80;
				$this->linien = 8;
				}
			;
			if ($this->endgewicht * 0.80 > 80)
				{
				$this->max    = round($this->endgewicht);
				$this->linien = 10;
				}
			;
			$this->heute_g = $this->gewicht;
			$this->heute_a = $this->alter;
			$this->p1_g    = $this->endgewicht * 0.14;
			$this->p1_a    = 8;
			$this->p2_g    = $this->endgewicht * 0.38;
			$this->p2_a    = 16;
			$this->p3_g    = $this->endgewicht * 0.59;
			$this->p3_a    = 26;
			$this->p4_g    = $this->endgewicht * 0.8;
			$this->p4_a    = 52;
			}
		; //welpen ueber 45 kg
		
		}
	
	
	
	}

$p_patient = new puppy($vso_besname, $vso_name, $vso_rasse, $vso_geburtstag, $vso_gewicht, $vso_endgewicht);
$p_patient->berechnung();

$faktor = round(400 / $p_patient->max);

//absoluten Pfad zur Schriftartdatei ermitteln
$file_path = realpath("puppy.php");
$tft_path  = dirname($file_path) . "/";

//Bildkonstruktion



$p_img        = ImageCreate(620, 450);
$p_backgrd    = imagecolorallocate($p_img, 255, 255, 255);
$p_black      = imagecolorallocate($p_img, 0, 0, 0);
$p_gray       = imagecolorallocate($p_img, 192, 192, 192);
$p_light_blue = imagecolorallocate($p_img, 0, 150, 255);
$p_dark_blue  = imagecolorallocate($p_img, 0, 0, 255);
$p_yellow     = imagecolorallocate($p_img, 0, 150, 0);
$p_red        = imagecolorallocate($p_img, 255, 0, 0);

//Rand
imageline($p_img, 0, 0, 0, 450, $p_gray);
imageline($p_img, 0, 0, 620, 0, $p_gray);
imageline($p_img, 619, 0, 619, 449, $p_gray);
imageline($p_img, 0, 449, 619, 449, $p_gray);

//senkrechte Linien
for ($i = 0; $i <= 52; $i++)
	imageline($p_img, 25 + $i * 10, 25, 25 + $i * 10, 425, $p_gray);

//waagrechte Linien
$abstand = round(400 / $p_patient->linien);
for ($i = 0; $i <= $p_patient->linien; $i++)
	imageline($p_img, 25, $i * $abstand + 25, 545, $i * $abstand + 25, $p_gray);


//Beschriftung 
imagettftext($p_img, 10, 0, 50, 400, $p_black, $tft_path . "freesans.ttf", $vso_rasse . " " . $vso_name . ",  * " . $vso_geburtstag . ", erwartetes Endgewicht " . $vso_endgewicht . "kg");

//Vetsoft
imagettftext($p_img, 10, 90, 575, 395, $p_black, $tft_path . "freesans.ttf", "powered by");
imagettftext($p_img, 20, 90, 605, 395, $p_dark_blue, $tft_path . "freesansbold.ttf", "VETSOFT  PUPPY");

//Kurve
imageline($p_img, $p_patient->p1_a * 10 + 25, 425 - $p_patient->p1_g * $faktor, $p_patient->p2_a * 10 + 25, 425 - $p_patient->p2_g * $faktor, $p_black);
imageline($p_img, $p_patient->p2_a * 10 + 25, 425 - $p_patient->p2_g * $faktor, $p_patient->p3_a * 10 + 25, 425 - $p_patient->p3_g * $faktor, $p_black);
imageline($p_img, $p_patient->p3_a * 10 + 25, 425 - $p_patient->p3_g * $faktor, $p_patient->p4_a * 10 + 25, 425 - $p_patient->p4_g * $faktor, $p_black);

//Wochenpunkte
imagettftext($p_img, 8, 0, 25, 443, $p_black, $tft_path . "freesans.ttf", "Woche");
imagettftext($p_img, 8, 0, $p_patient->p1_a * 10 + 22, 443, $p_black, $tft_path . "freesans.ttf", $p_patient->p1_a);
imagettftext($p_img, 8, 0, $p_patient->p2_a * 10 + 22, 443, $p_black, $tft_path . "freesans.ttf", $p_patient->p2_a);
imagettftext($p_img, 8, 0, $p_patient->p3_a * 10 + 22, 443, $p_black, $tft_path . "freesans.ttf", $p_patient->p3_a);
imagettftext($p_img, 8, 0, $p_patient->p4_a * 10 + 22, 443, $p_black, $tft_path . "freesans.ttf", $p_patient->p4_a);

//Gewichtspunkte
$intervall = $p_patient->max / $p_patient->linien;
imagettftext($p_img, 8, 90, 13, 422, $p_black, $tft_path . "freesans.ttf", "Gewicht");
for ($i = 1; $i <= $p_patient->linien; $i++)
	imagettftext($p_img, 8, 90, 13, 428 - $abstand * $i, $p_black, $tft_path . "freesans.ttf", $intervall * $i);

//aktuelles Gewicht des Patienten
imagefilledrectangle($p_img, $p_patient->alter * 10 + 25, 425 - $p_patient->gewicht * $faktor, $p_patient->alter * 10 + 30, 430 - $p_patient->gewicht * $faktor, $p_red);
imagettftext($p_img, 9, 0, $p_patient->alter * 10 + 40, 430 - $p_patient->gewicht * $faktor, $p_red, $tft_path . "freesans.ttf", $p_patient->patname . " am " . today());

//Bild ausgeben
imagepng($p_img);
//Speicher freigeben
imagedestroy($p_img);

?>
