<?php
/*
 *      impfstoff_verfall_lib.php
 *      Warnung vor abgelaufenen / bald ablaufenden Impfstoff-Chargen.
 *
 *      vs_impfung.verfalldatum gehoert zur aktuellen Charge (wird beim
 *      Lagerzugang in tools/lagerbestand-api.php mitgepflegt). Genutzt von:
 *      - kartei/karteikarte-api.php: Hinweis in der Schnellerfassungs-
 *        Vorschau und nach dem Buchen einer Impfung
 *      - tools/lagerbestand-api.php (action=verfall/list): Kachel auf der
 *        Startseite
 *
 *      Fuer die Startseiten-Liste zaehlen nur Impfstoffe "in Gebrauch"
 *      (in den letzten IMPFSTOFF_IN_GEBRAUCH_MONATE gebucht oder eingelagert):
 *      die Kataloge enthalten viele Altbestands-Eintraege mit Verfalldaten von
 *      vor 15 Jahren, die sonst die Liste fluten wuerden.
 */

const IMPFSTOFF_VERFALL_VORLAUF_TAGE = 60;
const IMPFSTOFF_IN_GEBRAUCH_MONATE = 12;

// Hinweistext fuer genau einen Impfstoff, oder null, wenn die Charge noch
// laenger als IMPFSTOFF_VERFALL_VORLAUF_TAGE haltbar ist bzw. kein
// Verfalldatum gepflegt ist.
function impfstoff_verfall_hinweis($db, $impfungId)
{
    $db->query_params(
        // to_char: die Praxis-DBs laufen mit DateStyle "German" (dd.mm.yyyy)
        "SELECT bezeichnung, charge, to_char(verfalldatum, 'YYYY-MM-DD'), verfalldatum - CURRENT_DATE FROM vs_impfung WHERE impfung_id = $1",
        [(int)$impfungId]
    );
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row || $row[2] === null) return null;
    return impfstoff_verfall_text($row[0], $row[1], $row[2], (int)$row[3]);
}

function impfstoff_verfall_text($bezeichnung, $charge, $verfalldatum, $restTage)
{
    if ($restTage > IMPFSTOFF_VERFALL_VORLAUF_TAGE) return null;
    $datum = implode('.', array_reverse(explode('-', $verfalldatum)));
    $wer = trim($bezeichnung . ($charge ? " (Charge $charge)" : ''));
    if ($restTage < 0) return "ACHTUNG: $wer ist seit $datum abgelaufen!";
    if ($restTage === 0) return "ACHTUNG: $wer läuft heute ab!";
    return "$wer läuft am $datum ab (in $restTage Tag" . ($restTage === 1 ? '' : 'en') . ").";
}

// Alle Impfstoffe in Gebrauch, deren Charge abgelaufen ist oder innerhalb
// des Vorlaufs ablaeuft - abgelaufene zuerst.
function impfstoffe_verfall_liste($db)
{
    $db->query_params(
        "SELECT i.impfung_id, i.bezeichnung, i.charge, to_char(i.verfalldatum, 'YYYY-MM-DD'), i.verfalldatum - CURRENT_DATE " .
        "FROM vs_impfung i " .
        "WHERE i.verfalldatum IS NOT NULL AND i.verfalldatum <= CURRENT_DATE + $1::int " .
        // IN statt korreliertem EXISTS: vs_behposition hat keinen Index auf
        // typ/faktor, EXISTS lief auf der Praxis-DB ~470 ms, IN ~10 ms.
        // faktor = zweckentfremdete impfung_id (siehe insert_impfung()).
        "AND (i.impfung_id IN (SELECT p.faktor::int FROM vs_behandlung b JOIN vs_behposition p ON p.behandlung_id = b.behandlung_id " .
        "                      WHERE p.typ = 'I' AND b.datum >= CURRENT_DATE - make_interval(months => $2::int)) " .
        "  OR i.impfung_id IN (SELECT z.impfung_id FROM vs_impfung_zugang z " .
        "                      WHERE z.datum >= CURRENT_DATE - make_interval(months => $2::int))) " .
        "ORDER BY i.verfalldatum, i.bezeichnung",
        [IMPFSTOFF_VERFALL_VORLAUF_TAGE, IMPFSTOFF_IN_GEBRAUCH_MONATE]
    );
    $liste = [];
    while ($row = $db->fetch_row()) {
        $restTage = (int)$row[4];
        $liste[] = [
            'impfung_id' => (int)$row[0],
            'bezeichnung' => $row[1] ?? '',
            'charge' => $row[2] ?? '',
            'verfalldatum' => $row[3],
            'rest_tage' => $restTage,
            'abgelaufen' => $restTage < 0,
        ];
    }
    $db->free_result();
    return $liste;
}
