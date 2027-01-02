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
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_once '../vs_lib/api_common.php';
    api_check_origin();
}
$mailDb = $db;

$vso_briefanrede ??= '';
$vso_name ??= '';
$vso_datum ??= '';
$vso_rechnung_id ??= null;
$vso_action = (string)($vso_action ?? '');
$mail_signatur = mh_eol . mh_eol . '--' . mh_eol . zeile1 . mh_eol . zeile2 . mh_eol . zeile3 . mh_eol . zeile4 . mh_eol . zeile5 . mh_eol . zeile6;
$anrede = $vso_briefanrede. " " . $vso_name . "," . mh_eol . mh_eol;
$schlussformel = "mit freundlichen Grüßen" . mh_eol . mh_eol . "Dr. Carmen Angeli";
$rechnung_text = 'anbei die Rechnung vom '.$vso_datum.'.'. mh_eol . mh_eol;
if ($vso_rechnung_id)
	$default_text =  $anrede . $rechnung_text . $schlussformel . $mail_signatur;
else 
	$default_text =  $anrede . $schlussformel . $mail_signatur;
$dateidatum = $vso_datum;
$file_name = 'Rechnung_'.$vso_name.'_'.($dateidatum !== '' ? d_dis2db($dateidatum) : '').'.pdf';


function rechnung_pdf_fuer_mail(int $rechnungId): string
{
    $originalGet = $_GET;
    $originalRequest = $_REQUEST;
    $_GET = ['rechnung_id' => (string)$rechnungId, 'nur_pdf' => '1'];
    $_REQUEST = $_GET;
    ob_start();
    try {
        require __DIR__ . '/rech_ausdruck.php';
        $inhalt = (string)ob_get_clean();
    } catch (Throwable $e) {
        if (ob_get_level() > 0) ob_end_clean();
        throw $e;
    } finally {
        $_GET = $originalGet;
        $_REQUEST = $originalRequest;
    }
    header_remove('Content-Type');
    header_remove('Content-Disposition');
    header('Content-Type: text/html; charset=UTF-8');
    if (!str_starts_with($inhalt, '%PDF-')) {
        throw new RuntimeException('Die Rechnung konnte nicht als PDF erzeugt werden.');
    }
    return $inhalt;
}

if ($vso_action === 'send_mail') {
// Mailversand über Symfony Mailer (ersetzt das seit 2021 EOL Swift-Mailer 5.1.0)
// Die Rechnung wird im selben authentifizierten Vorgang erzeugt und als
// PDF-Inhalt angehängt; eine HTTP-URL ist kein lokaler Dateipfad.

// Sendmail (gleicher Aufruf wie bisher: '/usr/sbin/sendmail -bs')
	$transport = Transport::fromDsn('sendmail://default');
	$mailer = new Mailer($transport);
	$vso_an = (string)($vso_an ?? '');
	$vso_subject = (string)($vso_subject ?? '');
	$vso_text = (string)($vso_text ?? '');

// Nachricht erstellen; Email/Address validieren Absender/Empfänger und weisen
// eingebettete Header-Injection (z.B. CRLF in $vso_an/$vso_subject) zurück,
// statt sie ungeprüft an den Mailversand durchzureichen.
	try
		{
		$pdf = rechnung_pdf_fuer_mail((int)$vso_rechnung_id);
		$htmlText = nl2br(htmlspecialchars($vso_text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
		$message = (new Email())
			->from(new Address(mail_from, zeile1.' '.zeile2))
			->to($vso_an)
			->subject($vso_subject)
			->text($vso_text)
			->html($htmlText)
			->attach($pdf, $file_name, 'application/pdf')
		;
		if (trim((string)mail_reply_to) !== '') $message->replyTo(trim((string)mail_reply_to));
		$bccAdressen = array_values(array_filter(array_map('trim', explode(',', (string)mail_bcc))));
		if ($bccAdressen) $message->bcc(...$bccAdressen);
		$mailer->send($message);
		$gesendet = true;
		$mailDb->query_params("Update vs_rechnung set ausgabedatum= $1 where rechnung_id=$2", [today(), (int)$vso_rechnung_id]);
		$mailDb->free_result();
		$mailDb->query_params("Update vs_bezahlt set gebucht= '1' where rechnung_id=$1", [(int)$vso_rechnung_id]);
		$mailDb->free_result();
		}
	catch (TransportExceptionInterface|\InvalidArgumentException|\RuntimeException $e)
		{
		$gesendet = false;
		}
} else {
    $vso_an = $vso_mail_adress ?? '';
    $vso_subject ??= '';
    $vso_text = $default_text;
}

$seitentitel = 'E-Mail versenden';
require '../vs_office_inc/praxis-kopf.inc.php';
?>
<main class="container py-3 praxis-dialog">
    <form class="form-card" method="post" action="mail_form.php" name="labormail">
        <h1 class="h4 mb-3">E-Mail versenden</h1>
        <?php if (isset($gesendet)): ?>
            <div role="status" class="alert <?= $gesendet ? 'alert-success' : 'alert-danger' ?>">
                <?= $gesendet ? 'E-Mail wurde versendet.' : 'E-Mail konnte nicht versendet werden.' ?>
            </div>
        <?php endif; ?>
        <label class="form-label" for="an">An</label>
        <input class="form-control" id="an" name="an" maxlength="100" value="<?= htmlspecialchars($vso_an) ?>">
        <dl class="row small text-muted my-3">
            <?php foreach (['Von' => mail_from, 'Antwort an' => mail_reply_to, 'BCC' => mail_bcc] as $label => $adresse): ?>
                <dt class="col-4"><?= $label ?></dt><dd class="col-8 mb-0"><?= htmlspecialchars($adresse) ?></dd>
            <?php endforeach; ?>
        </dl>
        <label class="form-label" for="subject">Betreff</label>
        <input class="form-control mb-3" id="subject" name="subject" maxlength="100" value="<?= htmlspecialchars($vso_subject) ?>">
        <label class="form-label" for="text">Nachricht</label>
        <textarea class="form-control mb-3" id="text" name="text" rows="12"><?= htmlspecialchars($vso_text) ?></textarea>
        <input type="hidden" name="action" value="send_mail">
        <input type="hidden" name="rechnung_id" value="<?= htmlspecialchars((string)$vso_rechnung_id) ?>">
        <input type="hidden" name="name" value="<?= htmlspecialchars($vso_name) ?>">
        <input type="hidden" name="datum" value="<?= htmlspecialchars($vso_datum) ?>">
        <button class="btn btn-primary" type="submit" name="submit"><i class="bi bi-send me-2"></i>Versenden</button>
    </form>
</main>
</body>
</html>
