<?php
/*
 *      handlechat.php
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

include_once "../vs_office_inc/config.inc.php";
include_once "../vs_lib/bs_form_objects.php";



function filter_chat_text($input,$user,$smileypath="../img/smiley/")
{
	//Dienstlich
	$input=str_replace("/kunde","<big>Ich muss hier <u>unbedingt</u> gerettet werden</big>",$input);
	$input=str_replace("/labor","<big>Ich brauche jemand für Laboruntersuchungen</big>",$input);
	$input=str_replace("/blut","<big>Ich brauche jemand für eine Blutabnahme</big>",$input);
	$input=str_replace("/röntgen","<big>Ich brauche jemand zum R&ouml;ntgen / zur R&ouml;ntgenentwicklung</big>",$input);
	$input=str_replace("/hund","<big>Hilfe! Jemand muß mir den Hund festhalten!</big>",$input);
	$input=str_replace("/katze","<big>Hilfe! Jemand muß mir die Katze festhalten!</big>",$input);
	//Smileys
	$input=str_replace(":-)","<img src=\" ".$smileypath."smile.gif\">",$input);
	$input=str_replace(":)","<img src=\" ".$smileypath."smile.gif\">",$input);
	$input=str_replace(":-(","<img src=\" ".$smileypath."nosmile.gif\">",$input);
	$input=str_replace(":(","<img src=\" ".$smileypath."nosmile.gif\">",$input);
	$input=str_replace(";-)","<img src=\" ".$smileypath."wink.gif\">",$input);
	$input=str_replace(":-|","<img src=\" ".$smileypath."neutral.gif\">",$input);
	$input=str_replace(":!","<img src=\" ".$smileypath."kotz.gif\">",$input);
	$input=str_replace(":B","<img src=\" ".$smileypath."hurra.gif\">",$input);
	$input=str_replace(":D","<img src=\" ".$smileypath."biggrin.gif\">",$input);
	$input=str_replace("*lol*","<img src=\" ".$smileypath."biggrin.gif\">",$input);
	$input=str_replace(":P","<img src=\" ".$smileypath."razz.gif\">",$input);
	$input=str_replace(":*","<img src=\" ".$smileypath."bussi.gif\">",$input);
	$input=str_replace("*kiss*","<img src=\" ".$smileypath."bussi.gif\">",$input);
	$input=str_replace(":C","<img src=\" ".$smileypath."frown.gif\">",$input);
	return $input;
}	

// Chat-Text, Kuerzel und Farbe landen als HTML im Chatverlauf, den die
// Startseite per v-html bei allen Nutzern rendert. Darum alles escapen, bevor
// filter_chat_text() die eigenen Kurzbefehle/Smileys als HTML einsetzt
// (2026-11: vorher Stored XSS ueber den Chat-Text).
function chat_esc($s)
{
	return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// Nur Farbnamen/Hex-Werte zulassen, die Farbe steht in einem style-Attribut.
function chat_farbe($farbe)
{
	$farbe = str_replace(" ", "", (string)$farbe);
	return preg_match('/^#?[A-Za-z0-9]{1,20}$/', $farbe) ? $farbe : "#000000";
}

function handle_input($text,$user_kurz,$farbe)
{
	$error="";
	$a=array();
	$chat_buffer_size=chat_buffer_size;
  	if ($error=="")
	{
		$farbe=chat_farbe($farbe);
		$file = datadir."chat_text.txt";
		$now = now();
		$date=today();
		// Datei existiert erst nach der ersten je gesendeten Chat-Nachricht -
		// file_get_contents() auf eine fehlende Datei ist sonst ein Warning
		// und liefert false statt "", was strlen()/substr() darunter kaputt
		// macht.
		$buffer = file_exists($file) ? file_get_contents($file) : "";
		$len=strlen($buffer);
		if($len >$chat_buffer_size)
		{
			$buffer=substr($buffer,(-1)*$chat_buffer_size);
		}
		if (!isset ($user))
			{$user = null;}
		$buffer .= "$date $now <span style=\"color: $farbe;\">[".chat_esc($user_kurz)."]"." ".filter_chat_text(chat_esc($text),$user)."</span><br>";
		file_put_contents($file, $buffer);
		$a['success']="ok";
		$a['inner_html'] =	$buffer;
		$a['clear_input'] = 1;
	}	
	return json_encode($a);
}

function handle_refresh()
{
	$error="";
	$a=array();
  	if ($error=="")
	{
		$file = datadir."chat_text.txt";
		$buffer = file_exists($file) ? file_get_contents($file) : "";
       	$a['success']="ok";
		$a['inner_html'] = $buffer;
		$a['clear_input'] = 0;
	}	
	return json_encode($a);
}


function handle_online_users($user,$usercolor)
{
	$chat_user_logout_time=chat_user_logout_time;
	$file = datadir."online_users.txt";
	// Datei existiert erst, nachdem sich hier je jemand "eingecheckt" hat -
	// file() auf eine fehlende Datei liefert false statt eines leeren
	// Arrays, was das anschliessende count()/foreach unten mit einem
	// Fatal Error abbrechen liess.
	$o_users = file_exists($file) ? file($file) : [];
	//array aktualisieren:sich selbst und alte user löschen
	// (Anzahl VOR der Schleife einmalig festhalten - $o_users schrumpft durch
	// die unset()s in der Schleife, eine live in der Bedingung neu
	// berechnete count() wuerde daher vorzeitig abbrechen und die letzten
	// Zeilen ungeprueft lassen)
	$anzahl_users=count($o_users);
	for ($i=0; $i < $anzahl_users;$i++)
	{
		$u=explode(";",$o_users[$i]);
		if(($u[0] ==$user) or ($u[1] <  (time()-$chat_user_logout_time)))
		{
			unset($o_users[$i]);
		}
	}
	//für sich selbst die neue zeit eintragen
	$u[0] =$user;
	$u[1]=time();
	$u[2]=chat_farbe($usercolor);
	$cs = implode(";", $u)."\n";
	$o_users[] = $cs; 
	//das aktualisierte array speichern
	file_put_contents($file, $o_users);
	//Anzeigen nach dem Neuladen
	$o_users=file($file);
	$buffer="<table><tr><td><b>BENUTZER </b></td><td><b> AKTIV</b></td></tr>";
	for ($i=0; $i < count($o_users);$i++)
	{
		$u=explode(";",$o_users[$i]);
		$d_time= t_2dis($u[1],"hh:mm:ss");
		$name=chat_esc(trim($u[0]));
		$farbe=chat_farbe(trim($u[2] ?? ""));
		$buffer.= "<tr><td><span style=\"font-weight:bold;color:$farbe;\">$name</span></td><td>$d_time</td></tr>";
	}	
	$buffer.="</table>";
	$a['success']="ok";
	$a['inner_html_user'] =$buffer;
	return json_encode($a);
}	

if (chat_with_login =="1")
{
	include_once "../home/login_function.php";
	include_once "../vs_lib/vs_db_objects.php";
	$db = new vs_db();
	$db->connect();
	office_login($db);
}

// Bei aktiviertem Login (Normalfall) IMMER den durch office_login() aus der
// Session ermittelten echten Namen/Farbe verwenden, NIE die Client-Werte aus
// $_REQUEST - sonst kann jede eingeloggte Session (Tippfehler in der URL,
// alter Bookmark, curl mit gueltigem Session-Cookie, ...) einen beliebigen
// "user_kurz" als online eintragen bzw. in den Chat schreiben (zusaetzlich
// unescaped als HTML gerendert, siehe $u[0] in handle_online_users() -
// also auch ein Stored-XSS-Vektor). Nur wenn chat_with_login bewusst
// deaktiviert ist (keine Session/kein $user_kurz vorhanden), bleibt der
// Client-Wert die einzige Quelle.
$effective_user_kurz = (chat_with_login =="1") ? $user_kurz : $_REQUEST["user_kurz"];
$effective_color     = (chat_with_login =="1") ? $user_chat_color : $_REQUEST["color"];

switch ($_REQUEST["action"] ?? "")
{
	case "a_after_input":
		// Schreiben nur per POST von der eigenen Seite: ein GET-Link (oder
		// <img src> auf einer fremden Seite) koennte sonst im Namen eines
		// angemeldeten Nutzers in den Chat schreiben - das Session-Cookie
		// (SameSite=Lax) wird bei Cross-Site-GETs mitgeschickt.
		if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST'
			|| strtolower((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')) === 'cross-site')
		{
			http_response_code(405);
			echo json_encode(['success' => 'error']);
			break;
		}
		echo handle_input($_POST["text"] ?? "",$effective_user_kurz,$effective_color);
	break;
	case "a_refresh":
		echo handle_refresh();
	break;
	case "a_user_refresh":
		echo handle_online_users($effective_user_kurz,$effective_color);
	break;
	default:
		echo handle_refresh();
	break;
} //switch

if (chat_with_login =="1")
{
	$db->close();
	$db->free_result();
}


?>
