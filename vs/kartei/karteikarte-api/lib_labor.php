<?php
// Hilfsfunktionen und Katalog-Definitionen fuer die Module laborus und
// geraet_labor.
// Eingebunden von ../karteikarte-api.php.
if (!defined('KARTEI26_API')) { http_response_code(404); exit; }

// Wie labus_functions.php::labor_before_save(), aber ueber laborwert_id
// (parametrisiert, aus einer server-seitig gepflegten Auswahlliste) statt
// roh interpoliertem bezeichnung-Textvergleich ("...where bezeichnung=
// '$bezeichnung'"). Liefert bezeichnung/einheit aus dem Katalog sowie die
// anhand Tierart + Normbereich berechnete Bewertung.
function compute_laborus_bewertung($db, $patientId, $laborwertId, $wert)
{
    $db->query_params("SELECT tierart FROM vs_patient WHERE patient_id = $1", [$patientId]);
    $row = $db->fetch_row();
    $db->free_result();
    $tierart = $row[0] ?? '';

    if ($tierart === 'Hund') {
        $db->query_params("SELECT bezeichnung, einheit, untergrenze_hund, obergrenze_hund FROM vs_laborwert WHERE laborwert_id = $1", [$laborwertId]);
    } elseif ($tierart === 'Katze') {
        $db->query_params("SELECT bezeichnung, einheit, untergrenze_katze, obergrenze_katze FROM vs_laborwert WHERE laborwert_id = $1", [$laborwertId]);
    } else {
        $db->query_params("SELECT bezeichnung, einheit, NULL, NULL FROM vs_laborwert WHERE laborwert_id = $1", [$laborwertId]);
    }
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row) return null;
    [$bezeichnung, $einheit, $unten, $oben] = $row;

    if ($unten === null || $oben === null) {
        $bewertung = ($tierart === 'Hund' || $tierart === 'Katze') ? '' : 'keine Normwerte';
    } else {
        $normbereich = '(' . number_format((float)$unten, 2, ',', '') . '-' . number_format((float)$oben, 2, ',', '') . ')';
        if ($wert !== null && (float)$wert < (float)$unten) {
            $bewertung = '- ' . $normbereich;
        } elseif ($wert !== null && (float)$wert > (float)$oben) {
            $bewertung = '+ ' . $normbereich;
        } else {
            $bewertung = $normbereich;
        }
    }
    return ['bezeichnung' => $bezeichnung, 'einheit' => $einheit ?? '', 'bewertung' => $bewertung];
}

// Katalog-Definitionen fuer die Vet-ABC-/Reflovet-Schnelleingabe (2026-08-13
// portiert aus kartei/vetabc_dialog.php bzw. kartei/reflovet_dialog.php,
// dort 15-18 fast identische copy-paste-Bloecke pro Geraet - hier
// parametrisiert). uh/oh/uk/ok = Normbereich Hund/Katze, ot/ut =
// obergrenze_text/untergrenze_text, alles 1:1 aus den Originaldateien
// uebernommen (dienen nur zum EINMALIGEN Seeden von vs_laborwert, falls der
// Katalogeintrag noch fehlt - existiert er schon, gelten die dortigen,
// ggf. seither in stamm.php (Modul "laborwert") editierten Werte).
const VETABC_FELDER = [
    'WBC'  => ['kurz' => 'WBC_vetabc',  'bezeichnung' => 'Leukozyten (VETabc)',        'einheit' => '10³/mm³', 'uh' => 6,   'oh' => 12,   'uk' => 5,   'ok' => 11,  'ot' => 'WBC+',  'ut' => 'WBC-'],
    'RBC'  => ['kurz' => 'RBC_vetabc',  'bezeichnung' => 'Erythrocyten (VETabc)',      'einheit' => 'mill/mm³', 'uh' => 5.5, 'oh' => 8.5,  'uk' => 5,   'ok' => 10,  'ot' => 'RBC+',  'ut' => 'RBC-'],
    'HGB'  => ['kurz' => 'HGB_vetabc',  'bezeichnung' => 'Hämoglobin (VETabc)',        'einheit' => 'g/dl',    'uh' => 15,  'oh' => 20,   'uk' => 8,   'ok' => 17,  'ot' => 'HGB+',  'ut' => 'HGB-'],
    'HCT'  => ['kurz' => 'HCT_vetabc',  'bezeichnung' => 'Hämatokrit (VETabc)',        'einheit' => '%',       'uh' => 44,  'oh' => 57,   'uk' => 17,  'ok' => 47,  'ot' => 'HCT+',  'ut' => 'HCT-'],
    'MCV'  => ['kurz' => 'MCV_vetabc',  'bezeichnung' => 'MCV (VETabc)',               'einheit' => 'µm³',     'uh' => 60,  'oh' => 77,   'uk' => 40,  'ok' => 55,  'ot' => 'MCV+',  'ut' => 'MCV-'],
    'MCH'  => ['kurz' => 'MCH_vetabc',  'bezeichnung' => 'MCH (VETabc)',               'einheit' => 'pg',      'uh' => 17,  'oh' => 23,   'uk' => 13,  'ok' => 17,  'ot' => 'MCH+',  'ut' => 'MCH-'],
    'MCHC' => ['kurz' => 'MCHC_vetabc', 'bezeichnung' => 'MCHC (VETabc)',              'einheit' => 'g/dl',    'uh' => 31,  'oh' => 36,   'uk' => 31,  'ok' => 36,  'ot' => 'MCHC+', 'ut' => 'MCHC-'],
    'RDW'  => ['kurz' => 'RDW_vetabc',  'bezeichnung' => 'RDW (VETabc)',               'einheit' => 'µm³',     'uh' => 14,  'oh' => 17,   'uk' => 17,  'ok' => 22,  'ot' => 'RDW+',  'ut' => 'RDW-',  'bemerkung' => 'Verteilungsstruktur der Erythrozyten'],
    'MPV'  => ['kurz' => 'MPV_vetabc',  'bezeichnung' => 'MPV (VETabc)',               'einheit' => 'µm³',     'uh' => 6.7, 'oh' => 11.1, 'uk' => 6.5, 'ok' => 15,  'ot' => 'MPV+',  'ut' => 'MPV-'],
    'PLT'  => ['kurz' => 'PLT_vetabc',  'bezeichnung' => 'Thrombocyten (VETabc)',      'einheit' => '10³/mm³', 'uh' => 200, 'oh' => 460,  'uk' => 180, 'ok' => 430, 'ot' => 'PLT+',  'ut' => 'PLT-'],
    'pLYM' => ['kurz' => 'pLYM_vetabc', 'bezeichnung' => 'Lymphozyten (VETabc)',       'einheit' => '%',       'uh' => 0,   'oh' => 100,  'uk' => 0,   'ok' => 100, 'ot' => 'LYM+',  'ut' => 'LYM-'],
    'aLYM' => ['kurz' => 'aLYM_vetabc', 'bezeichnung' => 'Lymphozyten abs. (VETabc)',  'einheit' => '10³/mm³', 'uh' => 1,   'oh' => 3.6,  'uk' => 1,   'ok' => 4,   'ot' => 'LYM+',  'ut' => 'LYM-'],
    'pMO'  => ['kurz' => 'pMO_vetabc',  'bezeichnung' => 'Monozyten (VETabc)',         'einheit' => '%',       'uh' => 0,   'oh' => 100,  'uk' => 0,   'ok' => 100, 'ot' => 'MO+',   'ut' => 'MO-'],
    'aMO'  => ['kurz' => 'aMO_vetabc',  'bezeichnung' => 'Monozyten abs. (VETabc)',    'einheit' => '10³/mm³', 'uh' => 0,   'oh' => 0.5,  'uk' => 0,   'ok' => 0.5, 'ot' => 'MO+',   'ut' => 'MO-'],
    'pGRA' => ['kurz' => 'pGRA_vetabc', 'bezeichnung' => 'Granulozyten (VETabc)',      'einheit' => '%',       'uh' => 0,   'oh' => 100,  'uk' => 0,   'ok' => 100, 'ot' => 'GRA+',  'ut' => 'GRA-'],
    'aGRA' => ['kurz' => 'aGRA_vetabc', 'bezeichnung' => 'Granulozyten abs. (VETabc)', 'einheit' => '10³/mm³', 'uh' => 3,   'oh' => 10,   'uk' => 3,   'ok' => 12,  'ot' => 'GRA+',  'ut' => 'GRA-'],
    'pEOS' => ['kurz' => 'pEOS_vetabc', 'bezeichnung' => 'Eosinophile (VETabc)',       'einheit' => '%',       'uh' => 0,   'oh' => 100,  'uk' => 0,   'ok' => 100, 'ot' => 'EOS+',  'ut' => 'EOS-'],
    'aEOS' => ['kurz' => 'aEOS_vetabc', 'bezeichnung' => 'Eosinophile abs. (VETabc)',  'einheit' => '10³/mm³', 'uh' => 0,   'oh' => 100,  'uk' => 0,   'ok' => 100, 'ot' => 'EOS+',  'ut' => 'EOS-'],
];

const REFLOVET_FELDER = [
    'con_alp'         => ['kurz' => 'ALP_con_reflovet',  'bezeichnung' => 'ALP (Reflovet)',          'einheit' => 'U/l',    'uh' => 0,    'oh' => 68,   'uk' => 0,   'ok' => 89,   'ot' => 'ALP+',  'ut' => 'ALP-'],
    'con_amylase'     => ['kurz' => 'amy_con_reflovet',  'bezeichnung' => 'Amylase (Reflovet)',      'einheit' => 'U/l',    'uh' => 0,    'oh' => 1289, 'uk' => 0,   'ok' => 1445, 'ot' => 'AMY+',  'ut' => 'AMY-'],
    'con_bilirubin'   => ['kurz' => 'bili_con_reflovet', 'bezeichnung' => 'Bilirubin (Reflovet)',    'einheit' => 'mg/dl',  'uh' => 0,    'oh' => 0.3,  'uk' => 0,   'ok' => 0.3,  'ot' => 'BILI+', 'ut' => 'BILI-'],
    'con_cholesterin' => ['kurz' => 'chol_con_reflovet', 'bezeichnung' => 'Cholesterin (Reflovet)',  'einheit' => 'mg/dl',  'uh' => 110,  'oh' => 300,  'uk' => 70,  'ok' => 150,  'ot' => 'CHOL+', 'ut' => 'CHOL-'],
    'con_kreatinin'   => ['kurz' => 'krea_con_reflovet', 'bezeichnung' => 'Kreatinin (Reflovet)',    'einheit' => 'mg/dl',  'uh' => 0,    'oh' => 1.8,  'uk' => 0,   'ok' => 1.8,  'ot' => 'KREA+', 'ut' => 'KREA-'],
    'con_ck'          => ['kurz' => 'ck_con_reflovet',   'bezeichnung' => 'CK (Reflovet)',           'einheit' => 'U/l',    'uh' => 0,    'oh' => 107,  'uk' => 0,   'ok' => 100,  'ot' => 'CK+',   'ut' => 'CK-'],
    'con_glukose'     => ['kurz' => 'glu_con_reflovet',  'bezeichnung' => 'Glukose (Reflovet)',      'einheit' => 'mg/dl',  'uh' => 74,   'oh' => 126,  'uk' => 71,  'ok' => 136,  'ot' => 'GLU+',  'ut' => 'GLU-'],
    'con_ggt'         => ['kurz' => 'ggt_con_reflovet',  'bezeichnung' => 'GGT (Reflovet)',          'einheit' => 'U/l',    'uh' => 0,    'oh' => 20,   'uk' => 0,   'ok' => 10,   'ot' => 'GGT+',  'ut' => 'GGT-'],
    'con_got'         => ['kurz' => 'got_con_reflovet',  'bezeichnung' => 'GOT (Reflovet)',          'einheit' => 'U/l',    'uh' => 0,    'oh' => 43,   'uk' => 0,   'ok' => 78,   'ot' => 'GOT+',  'ut' => 'GOT-'],
    'con_gpt'         => ['kurz' => 'gpt_con_reflovet',  'bezeichnung' => 'GPT (Reflovet)',          'einheit' => 'U/l',    'uh' => 0,    'oh' => 74,   'uk' => 0,   'ok' => 89,   'ot' => 'GPT+',  'ut' => 'GPT-', 'bemerkung' => 'beim Rüden bis 89 normal'],
    'con_hb'          => ['kurz' => 'hb_con_reflovet',   'bezeichnung' => 'Hb (Reflovet)',           'einheit' => 'g/dl',   'uh' => 15,   'oh' => 19,   'uk' => 8,   'ok' => 17,   'ot' => 'HB+',   'ut' => 'HB-'],
    'con_k'           => ['kurz' => 'k_con_reflovet',    'bezeichnung' => 'K  (Reflovet)',           'einheit' => 'mval/l', 'uh' => 3.5,  'oh' => 5.1,  'uk' => 3.0, 'ok' => 4.8,  'ot' => 'K+',    'ut' => 'K-'],
    'con_tri'         => ['kurz' => 'tr_con_reflovet',   'bezeichnung' => 'Triglyceride (Reflovet)', 'einheit' => 'mg/dl',  'uh' => 0,    'oh' => 98,   'uk' => 0,   'ok' => 134,  'ot' => 'TRI+',  'ut' => 'TRI-'],
    'con_urea'        => ['kurz' => 'urea_con_reflovet', 'bezeichnung' => 'Harnstoff (Reflovet)',    'einheit' => 'mg/dl',  'uh' => 0,    'oh' => 54,   'uk' => 0,   'ok' => 82,   'ot' => 'UREA+', 'ut' => 'UREA-'],
    'con_bun'         => ['kurz' => 'bun_con_reflovet',  'bezeichnung' => 'Harnstoff-N (Reflovet)',  'einheit' => 'mg/dl',  'uh' => 0,    'oh' => 25.2, 'uk' => 0,   'ok' => 38.3, 'ot' => 'BUN+',  'ut' => 'BUN-'],
];

// Wie das jeweilige "laborwert_id nachschauen, ggf Wert in die
// Laborwertedatenbank ergaenzen"-Duplikat in vetabc_dialog.php/
// reflovet_dialog.php, nur einmal statt 15-18x kopiert.
function ensure_laborwert_katalog($db, $def)
{
    $db->query_params("SELECT laborwert_id FROM vs_laborwert WHERE kurz = $1", [$def['kurz']]);
    $row = $db->fetch_row();
    $db->free_result();
    if ($row) return (int)$row[0];

    $db->query_params(
        "INSERT INTO vs_laborwert (bezeichnung,kurz,einheit,normaltext_hund,normaltext_katze," .
        "untergrenze_hund,obergrenze_hund,untergrenze_katze,obergrenze_katze,obergrenze_text,untergrenze_text,bemerkung) " .
        "VALUES ($1,$2,$3,'','',$4,$5,$6,$7,$8,$9,$10) RETURNING laborwert_id",
        [$def['bezeichnung'], $def['kurz'], $def['einheit'], $def['uh'], $def['oh'], $def['uk'], $def['ok'], $def['ot'], $def['ut'], $def['bemerkung'] ?? '']
    );
    $row = $db->fetch_row();
    $db->free_result();
    return (int)$row[0];
}
