<?php
/*
 *      mail_form.php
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

//2015-02-26 Klaus Munsteiner: Neues Design Version 1.8

// 2018-04-05 MA:	Rechnungsversand per Mail. Hierzu muss swift-mailer library im Stammverzeichnis	installiert sein.

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/bs_visual_objects.php";
include_once "../vs_lib/bs_form_objects.php";
include_once "../vs_office_inc/config.inc.php";

require_once '../vendor/autoload.php'; // Symfony Mailer für Rechnungsversand per Mail (ersetzt Swift-Mailer)

use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

//$_GET und $_POST entpacken
extract($_REQUEST, EXTR_PREFIX_ALL | EXTR_REFS, 'vso');
if (function_exists('vs_request_ids_normalisieren')) { vs_request_ids_normalisieren(); }


//Login Formular (zum Wiedereinloggen nach Ablauf des SESSION_COOKIES
include_once "../home/login_function.php";
// 2026-10: login_function.php wurde zwar eingebunden, office_login() aber
// nie aufgerufen - das Formular verschickte so ohne Anmeldung Mails mit
// dem Absender der Praxis.
$db = new vs_db();
$db->connect();
office_login($db);

$mail_signatur = mh_eol . mh_eol . '--' . mh_eol . zeile1 . mh_eol . zeile2 . mh_eol . zeile3 . mh_eol . zeile4 . mh_eol . zeile5 . mh_eol . zeile6;
$anrede = $vso_briefanrede. " " . $vso_name . "," . mh_eol . mh_eol;
$schlussformel = "mit freundlichen Grüßen" . mh_eol . mh_eol . "Dr. Carmen Angeli";
$rechnung_text = 'anbei die Rechnung vom '.$vso_datum.'.'. mh_eol . mh_eol;
if ($vso_rechnung_id)
	$default_text =  $anrede . $rechnung_text . $schlussformel . $mail_signatur;
else 
	$default_text =  $anrede . $schlussformel . $mail_signatur;
$file_name = 'Rechnung_'.$vso_name.'_'.d_dis2db($vso_datum).'.pdf';


function make_mail_window($mail_adress,$subject,$text,$attachments,$message,$rechnung_id,$name,$datum)
{
  $page=new bs_div("", "","","","make_mail_window");
  //2015-01-25 KM: hier nicht erforderlich
  //$page->set_main_window(1);
  $mail_form= new bs_form_x("labormail",9);
  $mail_form->add_control(1,new bs_edit("an",70,100,$mail_adress));
  $mail_form->add_control(2,new bs_text(" <b>Von       : ".mail_from));
  $mail_form->add_control(3,new bs_text(" <b>Antwort an: ".mail_reply_to));
  $mail_form->add_control(4,new bs_text(" <b>BCC       : ".mail_bcc."</b>"));
  $mail_form->add_control(5,new bs_edit("subject",70,100,$subject));
  $mail_form->add_control(6,new bs_memo("text",70,25,$text));
  //$mail_form->add_control(7,new bs_memo("attachements",70,3,$attachments,"Anlage"));
  $mail_form->add_control(8,new bs_hidden("action","send_mail"));
  $mail_form->add_control(8,new bs_submit("submit","Versenden"));
  $mail_form->add_control(8,new bs_hidden("rechnung_id","$rechnung_id"));
  $mail_form->add_control(8,new bs_hidden("name","$name"));
    $mail_form->add_control(8,new bs_hidden("datum","$datum"));
  $mail_form->add_control(9,new bs_text($message));
  $page->add($mail_form);
  return $page;
}



$b = new bs_page_begin("E-Mail versenden", "../vs_office_inc/", "../vs_office_inc/head_kartei.inc", "../vs_office_inc/body.inc");
$b->write();

//Event-Handler
//2014-08-10 KM: wie ueblich die Beseitigung eines undefined variable
if (!isset($vso_action))
	{
	$vso_action = null;
	}
switch ($vso_action)
{
	case "send_mail":
/*		Alter Mailversand ohne swift-mailer
 
  		$header = "From: " . mail_from . mh_eol . //in config.inc.php
			"Reply-To: " . mail_reply_to . mh_eol . //in config.inc.php
			"bcc: " . mail_bcc . mh_eol . //in config.inc.php
			"X-Mailer: Vetsoft-Office Dr.N.Klumpp"; // ----------------------- KM: Hier ist was fest gecodet -----------------
		// fuer HTML-E-Mails muss der 'Content-type'-Header gesetzt werden
		if (strpos($vso_text, "<html>"))
			{
			$header .= "MIME-Version: 1.0" . mh_eol;
			$header .= "Content-type: text/html; charset=" . mail_charset . mh_eol; //in config.inc.php
			}
		if (mail_utf8_decode == "1")
			$vso_text = utf8_decode($vso_text);
		if (mail($vso_an, $vso_subject, $vso_text, $header))
			$info = "<br><b>DIE  E-MAIL WURDE ERFOLGREICH GESENDET</b>";
		else
			$info = "<br><b>DIE E-MAIL KONNTE NICHT GESENDET WERDEN</b>";
		if (mail_utf8_decode == "1")
			$vso_text = utf8_encode($vso_text);
		//2014-02-16 KM: wie ueblich die Beseitigung eines undefined variable
		if (!isset($vso_attachments))
			{
			$vso_attachments = null;
			}
		$page = make_mail_window($vso_an, $vso_subject, $vso_text, $vso_attachments, $info);
		$page->write();
		break;
*/

// Mailversand über Symfony Mailer (ersetzt das seit 2021 EOL Swift-Mailer 5.1.0)
// Aufruf der Rechnung als PDF über Pfadangabe zum Pipen in die Mail
	$path = ('http://localhost/vs/rechnung/rech_ausdruck.php?rechnung_id='.$vso_rechnung_id);
//	$path = shell_exec('php ../rechnung/rech_ausdruck.php?rechnung_id='.$vso_rechnung_id);

// Sendmail (gleicher Aufruf wie bisher: '/usr/sbin/sendmail -bs')
	$transport = Transport::fromDsn('sendmail://default');
	$mailer = new Mailer($transport);

        if(mail_utf8_decode=="1") $vso_text=utf8_decode($vso_text);

// Nachricht erstellen; Email/Address validieren Absender/Empfänger und weisen
// eingebettete Header-Injection (z.B. CRLF in $vso_an/$vso_subject) zurück,
// statt sie ungeprüft an den Mailversand durchzureichen.
	try
		{
		$message = (new Email())
			->from(new Address(mail_from, zeile1.' '.zeile2))
			->to($vso_an)
			->subject($vso_subject)
			->html(nl2br($vso_text))
			  // Optionally add any attachments
//			->attachFromPath('/var/www/vsdata/'.$vso_attachment_file)
//			->attachFromPath($vso_attachment_file)
			->attachFromPath($path, $file_name)
		;
		$mailer->send($message);
		$info= "<br><b>DIE  E-MAIL WURDE ERFOLGREICH GESENDET</b>";
		}
	catch (TransportExceptionInterface|\InvalidArgumentException $e)
		{
		$info= "<br><b>DIE E-MAIL KONNTE NICHT GESENDET WERDEN</b>";
		}
        if(mail_utf8_decode=="1") $vso_text=utf8_encode($vso_text);
        $page=make_mail_window($vso_an,$vso_subject,$vso_text,$vso_attachment_file,$info,$vso_rechnung_id,$vso_name,$vso_datum);
		$page->write();
    break;

	//erster Aufruf
	default:
		//2014-02-16 KM: wie ueblich die Beseitigung von 3 undefined variables
		if (!isset($vso_subject))
			{
			$vso_subject = null;
			}
		if (!isset($vso_mail_text))
			{
			$vso_mail_text = null;
			}
		if (!isset($vso_attachments))
			{
			$vso_attachments = null;
			}
		if (!isset($vso_rechnung_id))
			{
			$vso_rechnung_id = null;
			}
		if (!isset($vso_name))
			{
			$vso_name = null;
			}
		if (!isset($vso_datum))
			{
			$vso_datum = null;
			}
		if (!isset($vso_mail_adress))
			{
			$vso_mail_adress = null;
			}
        $page=make_mail_window($vso_mail_adress,$vso_subject,$default_text,$vso_attachments,"",$vso_rechnung_id,$vso_name,$vso_datum); //default_text eingefügt MA26122017
		$page->write();
		break;
		
} //switch

$e = new bs_page_end("../vs_office_inc/", "../vs_office_inc/foot_kartei.inc");
$e->write();

?>
