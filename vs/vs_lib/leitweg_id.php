<?php
/*
 *      leitweg_id.php
 *      Pruefung der Leitweg-ID (Kaeuferreferenz BT-10 bei XRechnungen an
 *      Behoerden) nach der KoSIT-Spezifikation "Leitweg-ID" (Format 2.0):
 *
 *        Grobadressierung - Feinadressierung - Pruefziffer
 *        2-12 Ziffern       optional, 1-30     2 Ziffern
 *                           A-Z / 0-9
 *
 *      Die Pruefziffer wird nach ISO/IEC 7064 Mod 97-10 ueber Grob- und
 *      Feinadressierung (ohne Bindestriche, Buchstaben A=10 ... Z=35)
 *      gebildet. Der KoSIT-Validator prueft nur, dass BT-10 gefuellt ist -
 *      Tippfehler fielen sonst erst beim Rechnungseingang der Behoerde auf.
 */

// Grossschreibung und Leerzeichen am Rand bereinigen (Feinadressierung ist
// laut Spezifikation in Grossbuchstaben zu fuehren).
function leitweg_id_normalisieren($id)
{
    return strtoupper(trim((string)$id));
}

// Rest einer beliebig langen Ziffernfolge modulo 97 (ohne bcmath).
function leitweg_id_mod97($ziffern)
{
    $rest = 0;
    foreach (str_split($ziffern, 7) as $teil) {
        $rest = (int)($rest . $teil) % 97;
    }
    return $rest;
}

// Pruefziffer (zweistellig) fuer Grob- plus Feinadressierung ohne Bindestriche.
function leitweg_id_pruefziffer($adresse)
{
    $ziffern = '';
    foreach (str_split(strtoupper($adresse)) as $zeichen) {
        $ziffern .= ctype_digit($zeichen) ? $zeichen : (string)(ord($zeichen) - 55);
    }
    return sprintf('%02d', 98 - leitweg_id_mod97($ziffern . '00'));
}

// Liefert null, wenn die ID gueltig ist, sonst eine Fehlermeldung fuer
// den Nutzer. Erwartet eine bereits normalisierte ID.
function leitweg_id_fehler($id)
{
    if (strlen($id) > 46) {
        return 'Die Leitweg-ID ist zu lang (höchstens 46 Zeichen).';
    }
    if (!preg_match('/^([0-9]{2,12})(?:-([A-Z0-9]{1,30}))?-([0-9]{2})$/', $id, $m)) {
        return 'Die Leitweg-ID hat kein gültiges Format. Erwartet wird z. B. 04011000-12345-03 '
            . '(2–12 Ziffern, optional 1–30 Buchstaben/Ziffern, 2-stellige Prüfziffer, getrennt durch Bindestriche).';
    }
    $erwartet = leitweg_id_pruefziffer($m[1] . $m[2]);
    if ($m[3] !== $erwartet) {
        return 'Die Prüfziffer der Leitweg-ID stimmt nicht (' . $m[3] . ') – bitte mit der Behörde abgleichen.';
    }
    return null;
}
