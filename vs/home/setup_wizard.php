<?php
/*
 *      setup_wizard.php
 *
 *      Ersteinrichtungs-Assistent fuer eine neue Praxis: Schritt 1
 *      fragt die Praxis-Basisdaten ab (schreibt direkt in vs_config,
 *      kein Datei-Generieren mehr noetig), Schritt 2 legt den ersten
 *      Mitarbeiter/Admin-Account an.
 *
 *      Sicherheitshinweis: bewusst OHNE office_login()-Gate, da beim
 *      allerersten Aufruf noch kein Benutzer existiert. Stattdessen
 *      wird bei JEDEM Aufruf (auch beim Speichern) frisch geprueft,
 *      dass die aktive Datenbank wirklich noch 0 Benutzer hat - sobald
 *      der erste Mitarbeiter angelegt ist, sperrt sich diese Seite
 *      selbst.
 */

include_once "../vs_lib/bs_visual_objects.php";
include_once "../vs_lib/bs_form_objects.php";
include_once "../vs_office_inc/config.inc.php";

extract($_REQUEST, EXTR_PREFIX_ALL | EXTR_REFS, 'vso');
if (function_exists('vs_request_ids_normalisieren')) { vs_request_ids_normalisieren(); }

$db = new vs_db();
$db->connect();

function assert_keine_benutzer($db)
{
    $db->query("SELECT count(*) FROM vs_user");
    $row = $db->fetch_row();
    $db->free_result();
    if ($row === null || (int)$row[0] > 0) {
        header("Location: ../home/login_form.php");
        exit();
    }
}

assert_keine_benutzer($db);

$PRAXIS_FELDER = [
    "zeile1"  => "Name (Vor-/Nachname oder Praxisname)",
    "zeile2"  => "Adresszusatz",
    "zeile3"  => "Strasse, Hausnummer",
    "zeile4"  => "PLZ, Ort",
    "zeile5"  => "Telefon",
    "zeile6"  => "E-Mail",
    "zeile7"  => "Konto, BLZ",
    "zeile8"  => "IBAN",
    "zeile9"  => "BIC",
    "zeile10" => "Bank",
    "zeile11" => "USt-ID",
    "rechnung_nr_prefix" => "Pr&auml;fix Einzelrechnungen",
    "sr_nr_pre"          => "Pr&auml;fix Sammelrechnungen",
];

// Liest die aktuellen Werte, zeigt aber ein Feld leer an, solange es noch
// unveraendert auf dem mitgelieferten Auslieferungs-Default steht (frische
// "neu"-Datenbank) - sonst muesste man bei jeder Neueinrichtung zuerst die
// Muster-Platzhalter ("Fritz Mueller", "Kleintierpraxis", ...) manuell
// loeschen, bevor man die eigenen Praxisdaten eintippen kann.
function praxis_werte_lesen($db, $felder)
{
    $werte = [];
    foreach ($felder as $name => $label) {
        $db->query_params("SELECT var_value, var_default_value FROM vs_config WHERE var_name=$1", array($name));
        $row = $db->fetch_row();
        $db->free_result();
        if ($row === null) {
            $werte[$name] = "";
        } elseif ($row[0] === $row[1]) {
            $werte[$name] = "";
        } else {
            $werte[$name] = $row[0];
        }
    }
    return $werte;
}

function praxis_form($werte, $felder)
{
    $t = new bs_form_x("praxis_setup", count($felder) + 1);
    $t->set_bg_color("");
    $t->set_cellspacing(2);
    $i = 1;
    foreach ($felder as $name => $label) {
        $t->add_control($i, new bs_edit($name, 40, 200, $werte[$name], $label, class: "form-floating"));
        $i++;
    }
    $t->add_control($i, new bs_hidden("action", "a_save_praxis"));
    $t->add_control($i, new bs_submit("submit", "Weiter zum Mitarbeiter anlegen &rarr;", "true", class: "btn vs_entry_btn"));
    return $t;
}

function mitarbeiter_form()
{
    $t = new bs_form_x("mitarbeiter_setup", 3);
    $t->set_bg_color("");
    $t->set_cellspacing(2);
    $t->add_control(1, new bs_edit("db_user", 15, 30, "", "Benutzername (Login)", class: "form-floating"));
    $t->add_control(1, new bs_edit("pw", 15, 30, "", "Passwort", type: "password", class: "form-floating"));
    $t->add_control(1, new bs_edit("kurz", 2, 2, "", "K&uuml;rzel (2 Zeichen)", class: "form-floating"));
    $t->add_control(2, new bs_edit("vorname", 15, 30, "", "Vorname", class: "form-floating"));
    $t->add_control(2, new bs_edit("name", 15, 30, "", "Nachname", class: "form-floating"));
    $t->add_control(3, new bs_hidden("action", "a_save_user"));
    $t->add_control(3, new bs_submit("submit", "Einrichtung abschlie&szlig;en", "true", class: "btn vs_entry_btn"));
    return $t;
}

function seite($inner, $meldung = "")
{
    $seite = new bs_div("", "", "", "", "", "vs_entry_card vs_entry_card-wide", "vs_entry_card vs_entry_card-wide");

    $seite->add(new bs_text(
        '<div class="vs_entry_mark">' . bs_lucide_icon("hospital.svg", "vs_entry_mark_icon") . '</div>' .
        '<h1 class="vs_entry_title vs_entry_display">Praxis einrichten</h1>' .
        '<p class="vs_entry_subtitle">Ersteinrichtungs-Assistent</p>' .
        '<p><a href="switch_db.php?db=demo">&larr; Doch nur mit Beispieldaten lernen? Zur&uuml;ck zur Auswahl</a></p>'
    ));

    if ($meldung !== "") {
        $seite->add(new bs_text($meldung));
    }
    $seite->add($inner);
    $seite->write();
}

$b = new bs_page_begin("VS-Office [Ersteinrichtung] ", "../vs_office_inc/", "../vs_office_inc/head.inc", "../vs_office_inc/body_login.inc");
$b->write();

if (!isset($vso_action)) {
    $vso_action = "";
}

switch ($vso_action) {
    case "a_save_praxis":
        foreach ($PRAXIS_FELDER as $name => $label) {
            $varname = "vso_" . $name;
            $wert = isset($$varname) ? $$varname : "";
            $db->query_params("UPDATE vs_config SET var_value=$1 WHERE var_name=$2", array($wert, $name));
        }
        // Absender-Feld wird aus Name/Strasse/PLZ+Ort abgeleitet (wie im bisherigen Muster)
        $absender = ($vso_zeile1 ?? "") . ", " . ($vso_zeile3 ?? "") . ", " . ($vso_zeile4 ?? "");
        $db->query_params("UPDATE vs_config SET var_value=$1 WHERE var_name='absender'", array($absender));
        $db->free_result();

        seite(mitarbeiter_form(), '<div class="vs_entry_message vs_entry_message-success">' . bs_lucide_icon("circle-check.svg", "vs_entry_message_icon") . ' Praxisdaten gespeichert.</div>');
        break;

    case "a_save_user":
        assert_keine_benutzer($db); // erneute Pruefung unmittelbar vor dem Insert

        $vso_db_user = trim($vso_db_user ?? "");
        $vso_pw = $vso_pw ?? "";
        $vso_kurz = trim($vso_kurz ?? "");
        $vso_name = trim($vso_name ?? "");
        $vso_vorname = trim($vso_vorname ?? "");

        if ($vso_db_user === "" || $vso_pw === "" || $vso_kurz === "") {
            seite(mitarbeiter_form(), '<div class="vs_entry_message vs_entry_message-error">' . bs_lucide_icon("circle-alert.svg", "vs_entry_message_icon") . ' Benutzername, Passwort und K&uuml;rzel werden ben&ouml;tigt.</div>');
            break;
        }

        $pwHash = password_hash($vso_pw, PASSWORD_BCRYPT, ['cost' => 12]);

        $db->query_params(
            "INSERT INTO vs_user (db_user,pw,kurz,name,vorname," .
            "can_insert,can_edit,can_delete,can_view_umsatz,can_view_abrechnung," .
            "kk_beh_ins,kk_beh_del,kk_beh_edit,kk_pos_ins,kk_pos_del,kk_pos_edit," .
            "kk_bez_ins,kk_bez_del,kk_bez_edit,is_tierarzt,is_sysadmin,aktiv,user_chat_color) VALUES (" .
            "\$1,\$2,\$3,\$4,\$5, '1','1','1','1','1', '1','1','1','1','1','1', '1','1','1','0','1','1','blue')",
            array($vso_db_user, $pwHash, $vso_kurz, $vso_name, $vso_vorname)
        );
        $db->free_result();

        seite(
            new bs_text(
                '<div class="vs_entry_message vs_entry_message-success">' . bs_lucide_icon("circle-check.svg", "vs_entry_message_icon") . ' Fertig! Der Account wurde angelegt.</div>' .
                '<a class="btn vs_entry_btn" href="../home/login_form.php">Jetzt einloggen &rarr;</a>'
            ),
            ''
        );
        break;

    default:
        $werte = praxis_werte_lesen($db, $PRAXIS_FELDER);
        seite(
            praxis_form($werte, $PRAXIS_FELDER),
            '<div class="vs_entry_message vs_entry_message-info">Schritt 1 von 2: Praxis-Basisdaten. Diese erscheinen sp&auml;ter auf Rechnungen und Briefen - k&ouml;nnen jederzeit im Admin-Bereich ge&auml;ndert werden.</div>'
        );
        break;
}

$e = new bs_page_end("../vs_office_inc/", "../vs_office_inc/foot_kartei.inc");
$e->write();

$db->close();
?>
