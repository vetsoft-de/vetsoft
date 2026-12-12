<?php
// Hilfsfunktionen fuer das Modul behandlung (Gewicht, Loesch-Vorpruefung,
// letzter Besuch, Platzhalter-Merge fuer Textbausteine/Mustertexte).
// Eingebunden von ../karteikarte-api.php.
if (!defined('KARTEI26_API')) { http_response_code(404); exit; }

// Wie kartei.php a_karte_post_ins_behandlung/a_karte_post_edit_behandlung:
// Gewicht auf maximal 999 begrenzen.
function cap_gewicht($name, $value)
{
    if ($name === 'pat_gewicht' && is_numeric($value) && $value > 999) {
        return 999;
    }
    return $value;
}

// rechnung_id ist 0 (kein Vorgang), eine positive vs_rechnung.rechnung_id
// (Sammelrechnung) oder das Sentinel -1000 (Quittung/Einzelrechnung wurde
// erstellt, siehe beh_quittung.php/behbez_quittung.php) - alles ausser 0
// bedeutet "hat Rechnung". rechnung_neu ist ein transienter Arbeits-Marker
// (haelt kurzzeitig die besitzer_id waehrend eine neue Sammel-/Einzelrechnung
// in Klassik-rechnung.php zusammengestellt wird, siehe rechnung_neu()/
// einzelrechnung_neu() dort - steht danach wieder auf 0/NULL, daher in Ruhe
// praktisch immer leer). Die Neuanlage (rechnung-api.php) hat ihre
// eigene INSERT-Logik und braucht diesen Marker nicht, ordnet Positionen
// aber ebenfalls ueber rechnung_id zu (deckt der erste Teil dieser
// Bedingung ab). Stand 2026-08-10: rechnung/rechnung_switch.php war ein
// eigenstaendiges Duplikat derselben rechnung_neu()/einzelrechnung_neu()-
// Funktionen ohne jeden Menuepunkt/Link - gefahrlos geloescht, da Klassik-rechnung.php
// (weiterhin live, "klassisch bleibt unveraendert") derselbe Marker/Code
// bereits abdeckt.
function behandlung_hat_rechnung($db, $behandlungId)
{
    $db->query_params("SELECT rechnung_id, rechnung_neu FROM vs_behandlung WHERE behandlung_id = $1", [$behandlungId]);
    $beh = $db->fetch_row();
    $db->free_result();
    return $beh && ((int)($beh[0] ?? 0) !== 0 || (int)($beh[1] ?? 0) !== 0);
}

// Zentrale Loesch-Vorpruefung fuer eine Behandlung - von behandlung/get
// (damit das Frontend den Papierkorb gar nicht erst anzeigt/anbietet, statt
// den Nutzer erst klicken zu lassen und dann mit 422 abzuweisen) UND von
// behandlung/delete (als tatsaechliche Durchsetzung) gemeinsam genutzt, damit
// beide Stellen nie auseinanderlaufen koennen.
function behandlung_loesch_status($db, $behandlungId)
{
    $hatRechnung = behandlung_hat_rechnung($db, $behandlungId);

    $checks = [
        'vs_behdoc' => 'Dokumente',
        'vs_roentgen' => 'Röntgenbilder',
        'vs_laborus' => 'Laborwerte',
        'vs_behposition' => 'Leistungen',
    ];
    $blockierendeAbhaengigkeit = null;
    foreach ($checks as $table => $label) {
        $db->query_params("SELECT 1 FROM $table WHERE behandlung_id = $1 LIMIT 1", [$behandlungId]);
        $exists = $db->fetch_row();
        $db->free_result();
        if ($exists) { $blockierendeAbhaengigkeit = $label; break; }
    }

    if ($hatRechnung) {
        $grund = 'für diese Behandlung wurde bereits eine Rechnung erstellt';
    } elseif ($blockierendeAbhaengigkeit) {
        $grund = "es gibt noch $blockierendeAbhaengigkeit zu dieser Behandlung";
    } else {
        $grund = null;
    }

    return [
        'hat_rechnung' => $hatRechnung,
        'kann_loeschen' => $grund === null,
        'loesch_hinweis' => $grund,
    ];
}

// Wie kartei.php a_karte_post_ins_behandlung/a_karte_post_edit_behandlung:
// letzterbesuch (Patient + Besitzer) und Gewicht (Patient) mitziehen, wenn
// diese Behandlung die zeitlich neueste ist.
function sync_patient_besitzer_besuch($db, $patientId, $datum, $gewicht)
{
    if (!$datum) return;
    $db->query_params(
        "SELECT besitzer_id, (letzterbesuch IS NULL OR letzterbesuch <= $1::date) AS is_latest " .
        "FROM vs_patient WHERE patient_id = $2",
        [$datum, $patientId]
    );
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row || $row[1] !== 't') return;

    $db->query_params("UPDATE vs_patient SET letzterbesuch = $1 WHERE patient_id = $2", [$datum, $patientId]);
    $db->free_result();
    if ($gewicht !== null && $gewicht !== '' && (float)$gewicht > 0) {
        $db->query_params("UPDATE vs_patient SET gewicht = $1 WHERE patient_id = $2", [cap_gewicht('pat_gewicht', $gewicht), $patientId]);
        $db->free_result();
    }
    $db->query_params("UPDATE vs_besitzer SET letzterbesuch = $1 WHERE besitzer_id = $2", [$datum, $row[0]]);
    $db->free_result();
}

// Wie handle_textbaustein_insert.php::func_handle_textbaustein_insert() bzw.
// handle_vorlage_insert.php::func_handle_vorlage_insert() (beide identisch) -
// hier einmal gemeinsam und parametrisiert (Original baut die WHERE-Klauseln
// per Stringverkettung roh aus $_REQUEST, klassische SQL-Injection-Luecke),
// ersetzt Platzhalter im Textbaustein-/Mustertext-Text durch echte
// Besitzer-/Patient-/Behandlungsdaten.
function merge_placeholders($db, $besitzerId, $patientId, $behandlungId, $text)
{
    $bes = ['', '', '', '', '', '', '', ''];
    if ($besitzerId) {
        $db->query_params("SELECT name,vorname,anrede,briefanrede,titel,strasse,plz,wohnort FROM vs_besitzer WHERE besitzer_id = $1", [$besitzerId]);
        $row = $db->fetch_row();
        $db->free_result();
        if ($row) $bes = $row;
    }
    $pat = ['', '', '', '', '', '', ''];
    if ($patientId) {
        $db->query_params("SELECT name,rasse,tierart,farbe,geburtstag,geschlecht,id FROM vs_patient WHERE patient_id = $1", [$patientId]);
        $row = $db->fetch_row();
        $db->free_result();
        if ($row) $pat = $row;
    }
    $beh = ['', '', '', '0', '0', '0'];
    if ($behandlungId) {
        $db->query_params("SELECT datum,diagnose,text,brutto,netto,bezahlt FROM vs_behandlung WHERE behandlung_id = $1", [$behandlungId]);
        $row = $db->fetch_row();
        $db->free_result();
        if ($row) $beh = $row;
    }

    $replacements = [
        '{BESNAME}' => $bes[0], '{BESVORNAME}' => $bes[1], '{BESANREDE}' => $bes[2],
        '{BESBRIEFANREDE}' => $bes[3], '{BESTITEL}' => $bes[4], '{BESSTRASSE}' => $bes[5],
        '{BESPLZ}' => $bes[6], '{BESORT}' => $bes[7],
        '{PATNAME}' => $pat[0], '{PATRASSE}' => $pat[1], '{PATTIERART}' => $pat[2],
        '{PATFARBE}' => $pat[3], '{PATGEBURTSTAG}' => $pat[4], '{PATGESCHLECHT}' => $pat[5], '{PATID}' => $pat[6],
        '{BEHDATUM}' => $beh[0], '{BEHDIAGNOSE}' => $beh[1], '{BEHTEXT}' => $beh[2],
        '{BEHBRUTTO}' => ptc($beh[3]), '{BEHNETTO}' => ptc($beh[4]), '{BEHBEZAHLT}' => ptc($beh[5]),
        '{HEUTE}' => today(),
    ];
    return str_replace(array_keys($replacements), array_values($replacements), $text);
}
