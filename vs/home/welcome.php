<?php
/*
 *      welcome.php
 *
 *      Vorschalt-Bildschirm vor dem Login: wird nur gezeigt, solange
 *      in dieser Browser-Session noch keine Wahl zwischen Lernversion
 *      und einer neuen Praxis getroffen wurde UND die "neu"-Datenbank
 *      noch wirklich keine echte Praxis ist. Sobald eine Wahl getroffen
 *      ist, die Zwei-DB-Funktion gar nicht verfuegbar ist, oder die
 *      "neu"-Datenbank bereits eigene Benutzer hat (migrierte Praxis,
 *      auch in einer neuen Browser-Session ohne Cookie), uebernimmt
 *      login_form.php die weitere Weiterleitung (Login-Formular oder
 *      Ersteinrichtungs-Assistent, je nachdem ob die aktive Datenbank
 *      schon Benutzer hat).
 */

include_once "../vs_lib/bs_visual_objects.php";
include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_office_inc/config.inc.php";

if (session_status() === PHP_SESSION_NONE) {
    vs_session_start();
}

if (!function_exists('vs_active_constring')) {
    header("Location: ../home/login_form.php");
    exit();
}

// Nicht nur die Browser-Session pruefen: falls die "neu"-Datenbank (echte
// Praxis) bereits Benutzer hat, ist dieser Wahlbildschirm irrelevant, auch
// wenn die aktuelle Session noch keine Wahl getroffen hat (z.B. nach
// Cookie-Ablauf, neues Geraet, geleerter Cache). Direkt gegen
// vs_constring_neu pruefen, unabhaengig vom Session-Zustand, und bei
// vorhandenen Benutzern die Session automatisch auf "neu" setzen.
if (!isset($_SESSION['vs_active_db'])) {
    $vs_neu_db = new vs_db(vs_dbtyp, vs_constring_neu);
    $vs_neu_db->connect();
    $vs_neu_db->query("SELECT count(*) FROM vs_user");
    $vs_neu_row = $vs_neu_db->fetch_row();
    $vs_neu_db->free_result();
    $vs_neu_db->close();

    if ($vs_neu_row !== null && (int)$vs_neu_row[0] > 0) {
        $_SESSION['vs_active_db'] = 'neu';
    }
    unset($vs_neu_db, $vs_neu_row);
}

// Wahl schon getroffen (manuell oder soeben automatisch erkannt): dieser
// Bildschirm ist nicht (mehr) relevant - login_form.php uebernimmt.
if (isset($_SESSION['vs_active_db'])) {
    header("Location: ../home/login_form.php");
    exit();
}

function seite()
{
    $seite = new bs_div("", "", "", "", "", "vs_entry_card", "vs_entry_card");

    $seite->add(new bs_text(
        '<div class="vs_entry_mark">' . bs_lucide_icon("paw-print.svg", "vs_entry_mark_icon") . '</div>' .
        '<h1 class="vs_entry_title vs_entry_display">Willkommen</h1>' .
        '<p class="vs_entry_subtitle">Diese Installation hat noch keine Benutzer. Wie m&ouml;chtest du starten?</p>'
    ));

    $seite->add(new bs_text(
        '<div class="vs_entry_choice">' .
        '<a class="vs_entry_choice_btn" href="switch_db.php?db=demo">' . bs_lucide_icon("graduation-cap.svg", "vs_entry_mark_icon") .
        '<strong>Mit Beispieldaten lernen</strong><small>Beispiel-Besitzer, -Tiere, -Behandlungen und -Rechnungen zum Ausprobieren - ohne echte Patientendaten</small></a>' .
        '<a class="vs_entry_choice_btn" href="switch_db.php?db=neu">' . bs_lucide_icon("hospital.svg", "vs_entry_mark_icon") .
        '<strong>Neue Praxis einrichten</strong><small>Mit den eigenen, echten Praxisdaten starten</small></a>' .
        '</div>'
    ));

    $seite->write();
}

$b = new bs_page_begin("VS-Office [Willkommen] ", "../vs_office_inc/", "../vs_office_inc/head.inc", "../vs_office_inc/body_login.inc");
$b->write();

seite();

$e = new bs_page_end("../vs_office_inc/", "../vs_office_inc/foot_kartei.inc");
$e->write();
?>
