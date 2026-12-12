<?php
/*
 *      zahlung-abgabe-api.php
 *      REST-API fuer die Seite "Zahlungseingänge". 2026-08-14:
 *      tools/zahlung_abgabe.php (Klassik) geloescht, nachdem hier alle vier
 *      Formate nachgezogen waren (siehe unten) - die Original-Kommentare
 *      unten ("1:1 aus zahlung_abgabe.php") beschreiben weiterhin, woher
 *      die Fachlogik/Kontenzuordnung stammt.
 *
 *      export-Action deckt vom Original alle vier Klassik-Formate ab:
 *      DATEV-Standard (exp_format=2), beide Lexware-Formate (exp_format=1
 *      "Split", exp_format=3 "Einzel", jeweils inkl. Typ S/Sparkassenkonto)
 *      sowie exp_format=4 (DATEV-ASCII MIT der komplexen Teilzahlungs-
 *      Aufteilung, siehe zahlung_split_teilzahlung()/
 *      zahlung_export_datev_teilzahlung() unten - 1:1 aus
 *      zahlung_abgabe.php::make_brutto_bez() uebernommen, keine eigene
 *      Neu-Interpretation der Verteilungslogik). Welches Format
 *      tatsaechlich erzeugt wird, entscheidet zur Laufzeit die
 *      vs_config-Konstante exp_format (Default: DATEV-Standard, wie im
 *      Original). 2026-08-14: exp_format=4 nachgezogen - bis dahin fiel
 *      dieser Fall stillschweigend auf das exp_format=2-Format zurueck
 *      (der else-Zweig unten kannte keinen eigenen Fall dafuer), was bei
 *      entsprechend konfigurierten Instanzen falsche Buchungsdaten
 *      exportiert haette.
 *
 *      exp_format=5 (NEU, gibt es in der Klassik nicht): echtes
 *      DATEV-Standardformat "EXTF" (Buchungsstapel, Formatkategorie 21,
 *      Version 700) nach der oeffentlichen DATEV-Schnittstellenbeschreibung,
 *      mit Kopf- und Spaltenkopfzeile - im Unterschied zu exp_format=2, das
 *      nur ein selbstgestricktes, nicht DATEV-zertifiziertes Semikolon-
 *      Format ohne diese Zeilen ist. Reduzierter Spaltensatz (20
 *      Kernspalten Umsatz bis Beleglink, siehe zahlung_export_datev_extf());
 *      Kostenstellen (KOST1/2) und Auslandsbezug (EU-USt-ID etc.) NICHT
 *      abgedeckt. UNGETESTET gegen echte DATEV-Software (kein Zugriff auf
 *      einen DATEV-Client zur Verifikation) - vor erstem Praxis-Einsatz per
 *      DATEV-Testimport bzw. mit dem Steuerberater verifizieren. Die
 *      datev_*-Werte in vs_config (Firma:Fibu) sind Dummy-Platzhalter
 *      (siehe tools/sql/2026-08-10_datev_extf_config.sql) - der Export
 *      traegt eine Warnung direkt ins Bezeichnungsfeld der DATEV-Kopfzeile
 *      ein, solange datev_berater_nr noch auf dem Dummy-Wert steht.
 *
 *      2026-08-10: Beim Portieren zwei Bugs in der Klassik-Vorlage
 *      gefunden und hier korrigiert (nicht in zahlung_abgabe.php selbst
 *      angefasst): (1) im exp_format=3-Karte-Zweig wurde die Praxis-Zeile
 *      per "$memotext = $memotext2 . ..." STATT eines Appends geschrieben -
 *      das loescht bei jeder Kartenzahlung mit Praxisanteil alle bereits
 *      gesammelten Bar-Buchungszeilen. Kommentar der Klassik direkt darueber
 *      ("praxis geht nicht in memotext, sondern in memotext2") bestaetigt,
 *      dass ein Append gemeint war. (2) im exp_format=1-Ueberweisung-Zweig
 *      wurde eine aggregierte Kurz-Query ohne Betrag/Besitzername verwendet,
 *      obwohl der Code $row[5]/$row[6] (Betrag/Name) referenziert - hier
 *      durchgehend die vollstaendige Zeilen-Query wie bei Bar/Karte
 *      verwendet.
 *
 *      2026-08-14: beim Nachziehen von exp_format=4 einen dritten Bug in
 *      zahlung_abgabe.php::make_brutto_bez() gefunden und in
 *      zahlung_split_teilzahlung() NICHT repliziert: die aeussere
 *      Bedingung enthielt "OR ($teilzahlungen_gesamt=0 AND ...)" - eine
 *      ZUWEISUNG (=) statt eines Vergleichs (==). Da eine Zuweisung als
 *      Ausdruck den zugewiesenen (hier: falsy) Wert 0 zurueckgibt, ist
 *      dieser zweite OR-Zweig immer falsch, unabhaengig vom tatsaechlichen
 *      Betrag. Effekt: bei der ALLERERSTEN Teilzahlung einer Behandlung
 *      (teilzahlungen_gesamt startet bei 0) greift keiner der vier
 *      Verteilungs-Zweige, die Funktion faellt in den else-Zweig und
 *      exportiert die VOLLE Behandlungssumme je Kategorie, obwohl u.U. nur
 *      ein Teilbetrag bezahlt wurde - das ueberzeichnet Leistungs-/
 *      Medikamentenumsatz im Buchhaltungsexport. Live-verifiziert gegen
 *      vetsoft_neu (Vergleichsskript mit einer bewusst 1:1 fehlerhaften
 *      Kopie der Originalfunktion): alle 58 von 10662 Testzahlungen mit
 *      abweichendem Ergebnis erklaeren sich exakt durch diesen einen Bug,
 *      keine weiteren Abweichungen gefunden.
 *
 *      Sonst deckt diese API Tagesliste (Report, aggregiert je datum+typ,
 *      mit Detail-Drilldown je Zeile) und Buchungszeitraum (gebucht-Flag
 *      setzen) ab. Gate wie im Original: can_view_umsatz.
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php";
include_once "../vs_office_inc/config.inc.php";

// DATEV-ASCII-Buchungsstapel fuer Bar/Karte/Ueberweisung - Feldaufbau und
// Fibu-Kontenzuordnung exakt aus zahlung_abgabe.php::tagesumsaetze()
// (exp_format==2-Zweig) uebernommen, keine eigene Neu-Interpretation: das
// ist ein externes Buchhaltungs-Importformat, an dem nichts zu verbessern
// ist. Konto2 (Praxis/Arznei/Futter) ist je Zahlungsart konstant, nur das
// Gegenkonto (Kasse/Bank) und die Textpraefixe unterscheiden sich - siehe
// die Tabelle unten statt dreifacher Kopie des Original-Codes.
function zahlung_export_datev($db, $von, $bis)
{
    $arten = [
        'B' => ['konto1_praxis' => fibu_kasse, 'konto1_med' => fibu_kasse,
            'text_praxis' => 'Praxis', 'text_arznei' => 'Arzneimittel', 'text_futter' => 'Tierfutter'],
        'K' => ['konto1_praxis' => fibu_bank_praxis, 'konto1_med' => fibu_bank_apo,
            'text_praxis' => 'EC-Praxis', 'text_arznei' => 'EC-Arzneimittel', 'text_futter' => 'EC-Tierfutter'],
        'U' => ['konto1_praxis' => fibu_bank_praxis, 'konto1_med' => fibu_bank_apo,
            'text_praxis' => 'Praxis', 'text_arznei' => 'Arzneimittel', 'text_futter' => 'Tierfutter'],
    ];
    $zeilen = '';
    foreach ($arten as $art => $k) {
        $db->query_params(
            "SELECT b.datum, (b.brutto_a - COALESCE(b.brutto_abgabemed,0)) AS leistung, " .
            "COALESCE(b.brutto_abgabemed,0) AS abgabemed, b.brutto_b AS futter, bes.name " .
            "FROM vs_bezahlt b JOIN vs_behandlung beh ON b.behandlung_id = beh.behandlung_id " .
            "JOIN vs_patient pat ON beh.patient_id = pat.patient_id " .
            "JOIN vs_besitzer bes ON pat.besitzer_id = bes.besitzer_id " .
            "WHERE b.datum >= $1 AND b.datum <= $2 AND b.typ = $3 ORDER BY b.datum",
            [$von, $bis, $art]
        );
        while ($row = $db->fetch_row()) {
            // 2026-08-10 Bugfix: vs_db liefert Datumswerte bereits als
            // dd.mm.yyyy zurueck (verifiziert per Live-Query), nicht als
            // yyyy-mm-dd - mit dem falschen Quellformat lieferte
            // changedateformat() hier bislang verstuemmelte Daten.
            $datum = changedateformat($row[0], 'dd.mm.yyyy', 'ddmm');
            $name = $row[4];
            if ((float)$row[1] > 0) {
                $zeilen .= ptc($row[1]) . ";{$art};;;;;{$k['konto1_praxis']};" . fibu_praxis . ";;{$datum};;;;{$k['text_praxis']} {$name};" . chr(13);
            }
            if ((float)$row[2] > 0) {
                $zeilen .= ptc($row[2]) . ";{$art};;;;;{$k['konto1_med']};" . fibu_arznei . ";;{$datum};;;;{$k['text_arznei']} {$name};" . chr(13);
            }
            if ((float)$row[3] > 0) {
                $zeilen .= ptc($row[3]) . ";{$art};;;;;{$k['konto1_med']};" . fibu_futter . ";;{$datum};;;;{$k['text_futter']} {$name};" . chr(13);
            }
        }
        $db->free_result();
    }
    return $zeilen;
}

// Aus which_sql(3,...) in zahlung_abgabe.php uebernommen (parametrisiert
// statt Stringverkettung) - liefert je Zahlung zusaetzlich die fuer
// zahlung_split_teilzahlung() noetigen Kontext-Summen: die je Behandlung
// aufgelaufene Leistungs-/Medikamentensumme (pos_l/pos_m, ueber
// vs_behposition), die Summe bereits vorangegangener Teilzahlungen
// derselben Behandlung (bez_teil) sowie brutto_a/brutto_abgabemed der
// gesamten Behandlung (nicht nur dieser einen Zahlung).
function zahlung_teilzahlung_rows($db, $von, $bis, $art)
{
    $db->query_params(
        "SELECT b.datum, (b.brutto_a - COALESCE(b.brutto_abgabemed,0)) AS brutto_leistung, " .
        "COALESCE(b.brutto_abgabemed,0) AS brutto_abgabemed, b.brutto_b AS brutto_b, b.betrag AS betrag, " .
        "bes.name AS name, pos_l.brutto_l AS brutto_l, pos_m.brutto_m AS brutto_m, " .
        "bez_teil.teilzahlungen_gesamt AS teilzahlungen_gesamt, " .
        "beh.brutto_a AS beh_brutto_a, beh.brutto_abgabemed AS beh_brutto_abgabemed, " .
        "b.bezahlt_id AS bezahlt_id, r.rechnungnummer AS rechnungnummer " .
        "FROM vs_bezahlt b " .
        "LEFT JOIN vs_rechnung r ON b.rechnung_id = r.rechnung_id " .
        "LEFT JOIN (SELECT behandlung_id, SUM(brutto) AS brutto_l FROM vs_behposition WHERE typ='L' GROUP BY behandlung_id) AS pos_l " .
        "ON b.behandlung_id = pos_l.behandlung_id " .
        "LEFT JOIN (SELECT behandlung_id, SUM(brutto) AS brutto_m FROM vs_behposition WHERE typ='M' OR typ='I' GROUP BY behandlung_id) AS pos_m " .
        "ON b.behandlung_id = pos_m.behandlung_id " .
        "LEFT JOIN (SELECT bez.bezahlt_id, SUM(bez1.betrag) AS teilzahlungen_gesamt " .
        "FROM vs_bezahlt bez JOIN vs_bezahlt bez1 ON bez1.bezahlt_id < bez.bezahlt_id AND bez.behandlung_id = bez1.behandlung_id " .
        "GROUP BY bez.bezahlt_id) AS bez_teil ON b.bezahlt_id = bez_teil.bezahlt_id " .
        "JOIN vs_behandlung beh ON b.behandlung_id = beh.behandlung_id " .
        "JOIN vs_patient pat ON beh.patient_id = pat.patient_id " .
        "JOIN vs_besitzer bes ON pat.besitzer_id = bes.besitzer_id " .
        "WHERE b.datum >= $1 AND b.datum <= $2 AND b.typ = $3 ORDER BY b.datum",
        [$von, $bis, $art]
    );
    $rows = [];
    while ($row = $db->fetch_array()) $rows[] = $row;
    $db->free_result();
    return $rows;
}

// 1:1 aus zahlung_abgabe.php::make_brutto_bez() - verteilt den Betrag EINER
// Zahlung anteilig auf vier Buckets (abgegebene Medikamente/Leistung/
// angewendete Medikamente/Sonstiges), je nachdem wo die bereits gezahlte
// Gesamtsumme (Teilzahlungen + aktuelle Zahlung) innerhalb der vier
// Kategorien der Behandlungssumme liegt - eine Wasserfall-Verteilung in
// fester Reihenfolge abgegebene Medikamente -> Leistung -> angewendete
// Medikamente -> Sonstiges. Bewusst 1:1 uebernommen (keine eigene
// Neu-Interpretation der Kaskade), nur auf benannte Array-Keys statt
// $row[N] umgestellt.
function zahlung_split_teilzahlung($row)
{
    $teilzahlungenGesamt = (float)($row['teilzahlungen_gesamt'] ?? 0);
    $betrag = (float)($row['betrag'] ?? 0);
    $bruttoABeh = (float)($row['beh_brutto_a'] ?? 0);
    $bruttoAbgabemedBeh = (float)($row['beh_brutto_abgabemed'] ?? 0);
    $bruttoBehandlungLeistung = (float)($row['brutto_l'] ?? 0);
    $bruttoBehandlungAngMed = (float)($row['brutto_m'] ?? 0);
    $bruttoBehandlungSonstige = $bruttoABeh - $bruttoAbgabemedBeh - $bruttoBehandlungLeistung - $bruttoBehandlungAngMed;

    $abgabemedBez = 0.0;
    $leistungBez = 0.0;
    $angmedBez = 0.0;
    $sonstBez = 0.0;

    if (($teilzahlungenGesamt != 0 && $teilzahlungenGesamt < $bruttoABeh) || ($teilzahlungenGesamt == 0 && $betrag < $bruttoABeh)) {
        // Teilzahlungen kleiner als abgegebene Medikamente
        if ($bruttoAbgabemedBeh != 0 && $teilzahlungenGesamt < $bruttoAbgabemedBeh) {
            if ($teilzahlungenGesamt + $betrag <= $bruttoAbgabemedBeh) {
                $abgabemedBez = $betrag;
            } else {
                $abgabemedBez = $bruttoAbgabemedBeh - $teilzahlungenGesamt;
                $betrag -= $abgabemedBez;
                if ($betrag <= $bruttoBehandlungLeistung) {
                    $leistungBez = $betrag;
                } else {
                    $leistungBez = $bruttoBehandlungLeistung;
                    $betrag -= $bruttoBehandlungLeistung;
                    if ($betrag <= $bruttoBehandlungAngMed) {
                        $angmedBez = $betrag;
                    } else {
                        $angmedBez = $bruttoBehandlungAngMed;
                        $betrag -= $bruttoBehandlungAngMed;
                        $rest = $bruttoABeh - $bruttoAbgabemedBeh - $bruttoBehandlungLeistung - $bruttoBehandlungAngMed;
                        $sonstBez = $betrag <= $rest ? $betrag : $rest;
                    }
                }
            }
        }
        // Teilzahlungen zwischen abgegebenen Medikamenten und Leistung
        if ($bruttoBehandlungLeistung != 0 && $teilzahlungenGesamt > $bruttoAbgabemedBeh && $teilzahlungenGesamt < ($bruttoAbgabemedBeh + $bruttoBehandlungLeistung)) {
            if ($teilzahlungenGesamt + $betrag <= ($bruttoAbgabemedBeh + $bruttoBehandlungLeistung)) {
                $leistungBez = $betrag;
            } else {
                $leistungBez = $bruttoAbgabemedBeh + $bruttoBehandlungLeistung - $teilzahlungenGesamt;
                $betrag -= $leistungBez;
                if ($betrag <= $bruttoBehandlungAngMed) {
                    $angmedBez = $betrag;
                } else {
                    $angmedBez = $bruttoBehandlungAngMed;
                    $betrag -= $bruttoBehandlungAngMed;
                    $rest = $bruttoABeh - $bruttoAbgabemedBeh - $bruttoBehandlungLeistung - $bruttoBehandlungAngMed;
                    $sonstBez = $betrag <= $rest ? $betrag : $rest;
                }
            }
        }
        // Teilzahlungen zwischen Leistung und angewendeten Medikamenten
        if ($bruttoBehandlungAngMed != 0 && $teilzahlungenGesamt > $bruttoAbgabemedBeh + $bruttoBehandlungLeistung
            && $teilzahlungenGesamt < ($bruttoAbgabemedBeh + $bruttoBehandlungLeistung + $bruttoBehandlungAngMed)) {
            if ($teilzahlungenGesamt + $betrag <= ($bruttoAbgabemedBeh + $bruttoBehandlungLeistung + $bruttoBehandlungAngMed)) {
                $angmedBez = $betrag;
            } else {
                $angmedBez = $bruttoAbgabemedBeh + $bruttoBehandlungLeistung + $bruttoBehandlungAngMed - $teilzahlungenGesamt;
                $betrag -= $angmedBez;
                $rest = $bruttoABeh - $bruttoAbgabemedBeh - $bruttoBehandlungLeistung - $bruttoBehandlungAngMed;
                $sonstBez = $betrag <= $rest ? $betrag : $rest;
            }
        }
        // Teilzahlungen zwischen angewendeten Medikamenten und Sonstigem
        if ($bruttoBehandlungSonstige != 0 && $teilzahlungenGesamt > $bruttoAbgabemedBeh + $bruttoBehandlungLeistung + $bruttoBehandlungAngMed
            && $teilzahlungenGesamt <= $bruttoABeh) {
            $sonstBez = ($teilzahlungenGesamt + $betrag <= $bruttoABeh) ? $betrag : $bruttoBehandlungSonstige;
        }
    } else {
        // Keine Teilzahlungen vorhanden (oder Betrag deckt die gesamte
        // Behandlung ab) - komplette Behandlungssumme je Bucket.
        $abgabemedBez = $bruttoAbgabemedBeh;
        $leistungBez = $bruttoBehandlungLeistung;
        $angmedBez = $bruttoBehandlungAngMed;
        $sonstBez = $bruttoBehandlungSonstige;
    }

    return [round($abgabemedBez, 2), round($leistungBez, 2), round($angmedBez, 2), round($sonstBez, 2)];
}

// exp_format=4 (DATEV-ASCII mit Teilzahlungs-Aufsplittung ueber
// zahlung_split_teilzahlung()) - 1:1 aus zahlung_abgabe.php::tagesumsaetze()
// Abschnitten "1 b"/"2 b"/"3 b" uebernommen. Anders als zahlung_export_datev()
// (exp_format=2) wird hier je Zahlungsart NUR EIN Gegenkonto verwendet (auch
// fuer Medikamente/Futter) - so im Original, kein Uebertragungsfehler.
function zahlung_export_datev_teilzahlung($db, $von, $bis)
{
    $arten = [
        'B' => ['konto' => fibu_kasse, 'praefix' => 'B'],
        'K' => ['konto' => fibu_bank_karte, 'praefix' => 'EC'],
        'U' => ['konto' => fibu_bank_u, 'praefix' => 'U'],
    ];
    $zeilen = '';
    foreach ($arten as $art => $k) {
        foreach (zahlung_teilzahlung_rows($db, $von, $bis, $art) as $row) {
            $datum = changedateformat($row['datum'], 'dd.mm.yyyy', 'ddmm');
            $name = $row['name'];
            $rNr = $row['rechnungnummer'];
            $bId = $row['bezahlt_id'];
            $bruttoLeistung = (float)($row['brutto_leistung'] ?? 0);

            if ($bruttoLeistung != 0) {
                [$abgabemedBez, $leistungBez, $angmedBez, $sonstBez] = zahlung_split_teilzahlung($row);
                $vz = $bruttoLeistung < 0 ? -1 : 1;
                if ($leistungBez > 0) {
                    $zeilen .= ptc($vz * $leistungBez) . ";{$art};;;;;{$k['konto']};" . fibu_praxis_leistung . ";;{$datum};;;;{$k['praefix']} L RNr {$rNr} BId {$bId} {$name};" . chr(13);
                }
                if ($angmedBez > 0) {
                    $zeilen .= ptc($vz * $angmedBez) . ";{$art};;;;;{$k['konto']};" . fibu_praxis_arznei_angewendet . ";;{$datum};;;;{$k['praefix']} A a RNr {$rNr} BId {$bId} {$name};" . chr(13);
                }
                if ($sonstBez > 0) {
                    $zeilen .= ptc($vz * $sonstBez) . ";{$art};;;;;{$k['konto']};" . fibu_praxis_sonstige . ";;{$datum};;;;{$k['praefix']} s RNr {$rNr} BId {$bId} {$name};" . chr(13);
                }
            }

            // Abgegebene Medikamente/Futter - direkt aus der Zeile, nicht
            // ueber die Kaskade (wie im Original).
            $bruttoAbgabemed = (float)($row['brutto_abgabemed'] ?? 0);
            $bruttoFutter = (float)($row['brutto_b'] ?? 0);
            if ($bruttoAbgabemed != 0) {
                $vz = $bruttoAbgabemed < 0 ? -1 : 1;
                $zeilen .= ptc($vz * abs($bruttoAbgabemed)) . ";{$art};;;;;{$k['konto']};" . fibu_praxis_arznei_abgegeben . ";;{$datum};;;;{$k['praefix']} A ag RNr {$rNr} BId {$bId} {$name};" . chr(13);
            }
            if ($bruttoFutter != 0) {
                $vz = $bruttoFutter < 0 ? -1 : 1;
                $zeilen .= ptc($vz * abs($bruttoFutter)) . ";{$art};;;;;{$k['konto']};" . fibu_futter . ";;{$datum};;;;{$k['praefix']} Fu RNr {$rNr} BId {$bId} {$name};" . chr(13);
            }
        }
    }
    return $zeilen;
}

// Eine Zeile je Zahlung mit Betrag und Besitzername - Basis fuer Bar/Karte/
// Ueberweisung in beiden Lexware-Formaten. Aus which_sql(2,...) in
// zahlung_abgabe.php uebernommen (die "lange" Variante mit Besitzer-Join).
function zahlung_lexware_rows($db, $von, $bis, $art)
{
    $db->query_params(
        "SELECT b.datum, (b.brutto_a - COALESCE(b.brutto_abgabemed,0)) AS leistung, " .
        "COALESCE(b.brutto_abgabemed,0) AS abgabemed, b.brutto_b AS futter, b.betrag, bes.name " .
        "FROM vs_bezahlt b JOIN vs_behandlung beh ON b.behandlung_id = beh.behandlung_id " .
        "JOIN vs_patient pat ON beh.patient_id = pat.patient_id " .
        "JOIN vs_besitzer bes ON pat.besitzer_id = bes.besitzer_id " .
        "WHERE b.datum >= $1 AND b.datum <= $2 AND b.typ = $3 ORDER BY b.datum",
        [$von, $bis, $art]
    );
    $rows = [];
    while ($row = $db->fetch_row()) $rows[] = $row;
    $db->free_result();
    return $rows;
}

// Je Tag aufsummiert, ohne Betrag/Besitzername - Basis fuer den Typ-S-Zweig
// von exp_format=3 (aus which_sql(1,...) uebernommen).
function zahlung_lexware_rows_aggregiert($db, $von, $bis, $art)
{
    $db->query_params(
        "SELECT b.datum, SUM(b.brutto_a - COALESCE(b.brutto_abgabemed,0)) AS leistung, " .
        "SUM(COALESCE(b.brutto_abgabemed,0)) AS abgabemed, SUM(b.brutto_b) AS futter " .
        "FROM vs_bezahlt b WHERE b.datum >= $1 AND b.datum <= $2 AND b.typ = $3 " .
        "GROUP BY b.datum ORDER BY b.datum",
        [$von, $bis, $art]
    );
    $rows = [];
    while ($row = $db->fetch_row()) $rows[] = $row;
    $db->free_result();
    return $rows;
}

// Wie check_split() in zahlung_abgabe.php: true, wenn mehr als einer der
// drei Betraege > 0 ist (dann Splitbuchung statt Einzelzeile noetig).
function zahlung_lexware_check_split($praxis, $arznei, $futter)
{
    $i = 0;
    if ($praxis > 0) $i++;
    if ($arznei > 0) $i++;
    if ($futter > 0) $i++;
    return $i > 1;
}

// Bar-Buchungen - identisch fuer Lexware Split (exp_format=1) und Einzel
// (exp_format=3), aus zahlung_abgabe.php Abschnitt "1 c Lexware Format"
// uebernommen. Das dortige "Bar:"-Literal vor der Schleife wurde weggelassen
// - es klebte ohne Trennzeichen an das Datum der ersten Zeile und
// verstuemmelte damit deren Datumsfeld.
function zahlung_lexware_bar($db, $von, $bis, &$memotext, &$memotext2)
{
    foreach (zahlung_lexware_rows($db, $von, $bis, 'B') as $row) {
        $datum = $row[0];
        if ((float)$row[1] > 0) {
            $memotext .= "{$datum};0;Praxis;" . ptc($row[1]) . ";" . fibu_kasse . ";" . fibu_praxis . ";" . fibu_waehrung . chr(13);
        }
        if ((float)$row[2] > 0) {
            $memotext2 .= "{$datum};0;Arzneimittel;" . ptc($row[2]) . ";" . fibu_kasse . ";" . fibu_arznei . ";" . fibu_waehrung . chr(13);
        }
        if ((float)$row[3] > 0) {
            $memotext2 .= "{$datum};0;Tierfutter;" . ptc($row[3]) . ";" . fibu_kasse . ";" . fibu_futter . ";" . fibu_waehrung . chr(13);
        }
    }
}

// Lexware Format "Split" (exp_format=1) - Karte/Ueberweisung/Sparkassenkonto
// werden bei gemischten Betraegen (Praxis+Arznei+Futter auf einer Zahlung)
// als eine Hauptzeile + Unterzeilen exportiert statt als Einzelzeilen. Aus
// zahlung_abgabe.php Abschnitten "2 c"/"3 c"/"4 c Lexware Format Split"
// uebernommen (Bugfix ggue. Original bei Ueberweisung, siehe Datei-Kopf).
function zahlung_export_lexware_split($db, $von, $bis)
{
    $memotext = '';
    $memotext2 = '';
    zahlung_lexware_bar($db, $von, $bis, $memotext, $memotext2);

    foreach (zahlung_lexware_rows($db, $von, $bis, 'K') as $row) {
        $datum = $row[0];
        $leistung = (float)$row[1];
        $abgabemed = (float)$row[2];
        $futter = (float)$row[3];
        if (zahlung_lexware_check_split($leistung, $abgabemed, $futter)) {
            $memotext .= "{$datum};0;EC-Cash gesplittet;" . ptc($row[4]) . ";" . fibu_bank_apo . ";0;" . fibu_waehrung . chr(13);
            if ($leistung > 0) $memotext .= ";;Praxis;" . ptc($row[1]) . ";;" . fibu_transit_aag_praxis . ";" . fibu_waehrung . chr(13);
            if ($abgabemed > 0) $memotext .= ";;Arzneimittel;" . ptc($row[2]) . ";;" . fibu_arznei . ";" . fibu_waehrung . chr(13);
            if ($futter > 0) $memotext .= ";;Tierfutter;" . ptc($row[3]) . ";;" . fibu_futter . ";" . fibu_waehrung . chr(13);
        } else {
            if ($leistung > 0) $memotext .= "{$datum};0;EC-Praxis;" . ptc($row[1]) . ";" . fibu_bank_apo . ";" . fibu_transit_aag_praxis . ";" . fibu_waehrung . chr(13);
            if ($abgabemed > 0) $memotext2 .= "{$datum};0;EC-Arzneimittel;" . ptc($row[2]) . ";" . fibu_bank_apo . ";" . fibu_arznei . ";" . fibu_waehrung . chr(13);
            if ($futter > 0) $memotext2 .= "{$datum};0;EC-Tierfutter;" . ptc($row[3]) . ";" . fibu_bank_apo . ";" . fibu_futter . ";" . fibu_waehrung . chr(13);
        }
    }

    foreach (zahlung_lexware_rows($db, $von, $bis, 'U') as $row) {
        $datum = $row[0];
        $leistung = (float)$row[1];
        $abgabemed = (float)$row[2];
        $futter = (float)$row[3];
        $name = $row[5];
        if (zahlung_lexware_check_split($leistung, $abgabemed, $futter)) {
            $memotext .= "{$datum};0;Überweisung gesplittet;{$name};" . ptc($row[4]) . ";" . fibu_bank_praxis . ";0;" . fibu_waehrung . chr(13);
            if ($leistung > 0) $memotext .= ";;Praxis;" . ptc($row[1]) . ";;" . fibu_praxis . ";" . fibu_waehrung . chr(13);
            if ($abgabemed > 0) $memotext .= ";;Arzneimittel;" . ptc($row[2]) . ";;" . fibu_transit . ";" . fibu_waehrung . chr(13);
            if ($futter > 0) $memotext .= ";;Tierfutter;" . ptc($row[3]) . ";;" . fibu_transit_b . ";" . fibu_waehrung . chr(13);
        } else {
            if ($leistung > 0) $memotext .= "{$datum};0;Praxis-Überweisung;" . ptc($row[1]) . ";" . fibu_bank_praxis . ";" . fibu_praxis . ";" . fibu_waehrung . chr(13);
            if ($abgabemed > 0) $memotext2 .= "{$datum};0;Arzneimittel-Überweisung;" . ptc($row[2]) . ";" . fibu_bank_praxis . ";" . fibu_transit . ";" . fibu_waehrung . chr(13);
            if ($futter > 0) $memotext2 .= "{$datum};0;Tierfutter-Überweisung;" . ptc($row[3]) . ";" . fibu_bank_praxis . ";" . fibu_transit_b . ";" . fibu_waehrung . chr(13);
        }
    }

    foreach (zahlung_lexware_rows($db, $von, $bis, 'S') as $row) {
        $datum = $row[0];
        $leistung = (float)$row[1];
        $abgabemed = (float)$row[2];
        $futter = (float)$row[3];
        $name = $row[5];
        if (zahlung_lexware_check_split($leistung, $abgabemed, $futter)) {
            $memotext .= "{$datum};0;{$name};" . ptc($row[4]) . ";" . fibu_bank2_praxis . ";0;" . fibu_waehrung . chr(13);
            if ($leistung > 0) $memotext .= ";;Praxis;" . ptc($row[1]) . ";;" . fibu_praxis . ";" . fibu_waehrung . chr(13);
            if ($abgabemed > 0) $memotext .= ";;Arzneimittel;" . ptc($row[2]) . ";;" . fibu_transit . ";" . fibu_waehrung . chr(13);
            if ($futter > 0) $memotext .= ";;Tierfutter;" . ptc($row[3]) . ";;" . fibu_transit_b . ";" . fibu_waehrung . chr(13);
        } else {
            if ($leistung > 0) $memotext .= "{$datum};0;{$name};" . ptc($row[1]) . ";" . fibu_bank2_praxis . ";" . fibu_praxis . ";" . fibu_waehrung . chr(13);
            if ($abgabemed > 0) $memotext2 .= "{$datum};0;{$name};" . ptc($row[2]) . ";" . fibu_bank2_praxis . ";" . fibu_transit . ";" . fibu_waehrung . chr(13);
            if ($futter > 0) $memotext2 .= "{$datum};0;{$name};" . ptc($row[3]) . ";" . fibu_bank2_praxis . ";" . fibu_transit_b . ";" . fibu_waehrung . chr(13);
        }
    }

    return $memotext . $memotext2;
}

// Lexware Format "Einzel" (exp_format=3) - jede Zahlung als eigene Zeile,
// Karte/Ueberweisung/Sparkassenkonto laufen ueber das Transitkonto der
// Apotheke. Aus zahlung_abgabe.php Abschnitten "2 c"/"3 d"/"4 b Lexware
// Format Einzel" uebernommen (Bugfix ggue. Original bei Karte, siehe
// Datei-Kopf).
function zahlung_export_lexware_einzel($db, $von, $bis)
{
    $memotext = '';
    $memotext2 = '';
    zahlung_lexware_bar($db, $von, $bis, $memotext, $memotext2);

    foreach (zahlung_lexware_rows($db, $von, $bis, 'K') as $row) {
        $datum = $row[0];
        if ((float)$row[1] > 0) {
            $memotext2 .= "{$datum};0;EC-Praxis;" . ptc($row[1]) . ";" . fibu_bank_apo . ";" . fibu_transit_aag_praxis . ";" . fibu_waehrung . chr(13);
        }
        if ((float)$row[2] > 0) {
            $memotext2 .= "{$datum};0;EC-Arzneimittel;" . ptc($row[2]) . ";" . fibu_bank_apo . ";" . fibu_arznei . ";" . fibu_waehrung . chr(13);
        }
        if ((float)$row[3] > 0) {
            $memotext2 .= "{$datum};0;EC-Tierfutter;" . ptc($row[3]) . ";" . fibu_bank_apo . ";" . fibu_futter . ";" . fibu_waehrung . chr(13);
        }
    }

    foreach (zahlung_lexware_rows($db, $von, $bis, 'U') as $row) {
        $datum = $row[0];
        if ((float)$row[1] > 0) {
            $memotext .= "{$datum};0;Praxis-Überweisung;" . ptc($row[1]) . ";" . fibu_bank_praxis . ";" . fibu_praxis . ";" . fibu_waehrung . chr(13);
        }
        if ((float)$row[2] > 0) {
            $memotext2 .= "{$datum};0;Arzneimittel-Überweisung;" . ptc($row[2]) . ";" . fibu_bank_praxis . ";" . fibu_transit . ";" . fibu_waehrung . chr(13);
        }
        if ((float)$row[3] > 0) {
            $memotext2 .= "{$datum};0;Tierfutter-Überweisung;" . ptc($row[3]) . ";" . fibu_bank_praxis . ";" . fibu_transit_b . ";" . fibu_waehrung . chr(13);
        }
    }

    // Aggregiert wie im Original (which_sql(1,...)) - anders als alle
    // uebrigen Zweige hier zusaetzlich mit >0-Wachen versehen (Original
    // schrieb hier unbedingt, auch bei 0,00-Betraegen; S kommt praktisch
    // nicht vor, siehe Datei-Kopf).
    foreach (zahlung_lexware_rows_aggregiert($db, $von, $bis, 'S') as $row) {
        $datum = $row[0];
        if ((float)$row[1] > 0) {
            $memotext .= "{$datum};0;Praxis;" . ptc($row[1]) . ";" . fibu_bank2_praxis . ";" . fibu_praxis . ";" . fibu_waehrung . chr(13);
        }
        if ((float)$row[2] > 0) {
            $memotext2 .= "{$datum};0;Arzneimittel;" . ptc($row[2]) . ";" . fibu_bank2_praxis . ";" . fibu_transit . ";" . fibu_waehrung . chr(13);
        }
        if ((float)$row[3] > 0) {
            $memotext2 .= "{$datum};0;Tierfutter;" . ptc($row[3]) . ";" . fibu_bank2_praxis . ";" . fibu_transit_b . ";" . fibu_waehrung . chr(13);
        }
    }

    return $memotext . $memotext2;
}

// Feldtrenner ";" und Anfuehrungszeichen innerhalb eines DATEV-Textfelds
// werden per CSV-Konvention durch verdoppelte Anfuehrungszeichen escaped.
function datev_quote($s)
{
    return '"' . str_replace('"', '""', (string)$s) . '"';
}

// Echtes DATEV-EXTF-Standardformat (Buchungsstapel) - siehe Warnung im
// Datei-Kopf. Reduzierter Spaltensatz: nur die 20 Kernspalten (Umsatz bis
// Beleglink), keine Kostenstellen/Auslandsspalten. BU-Schluessel bleibt
// leer (setzt automatische USt-Verschluesselung auf dem Erloeskonto im
// Kontenrahmen voraus - falls die Praxis-Erloeskonten keine
// USt-Automatik hinterlegt haben, muss die Kanzlei das nachtragen).
function zahlung_export_datev_extf($db, $von, $bis)
{
    $beraterNr = defined('datev_berater_nr') ? constant('datev_berater_nr') : '1001';
    $mandantNr = defined('datev_mandant_nr') ? constant('datev_mandant_nr') : '1';
    $sachkontenlaenge = defined('datev_sachkontenlaenge') ? constant('datev_sachkontenlaenge') : '4';
    $wjBeginnMMDD = defined('datev_wj_beginn') ? constant('datev_wj_beginn') : '0101';
    $waehrung = defined('fibu_waehrung') ? constant('fibu_waehrung') : 'EUR';

    // Wirtschaftsjahr-Beginn-Datum (YYYYMMDD) aus $von + WJ-Beginn (TTMM)
    // ableiten: das WJ, in dem $von liegt, beginnt im selben Kalenderjahr
    // wie $von, wenn $von auf/nach dem WJ-Beginn-Tag liegt, sonst im Jahr davor.
    $vonJahr = (int)substr($von, 0, 4);
    $vonMonat = (int)substr($von, 5, 2);
    $vonTag = (int)substr($von, 8, 2);
    $wjTag = (int)substr($wjBeginnMMDD, 0, 2);
    $wjMonat = (int)substr($wjBeginnMMDD, 2, 2);
    $wjJahr = ($vonMonat > $wjMonat || ($vonMonat == $wjMonat && $vonTag >= $wjTag)) ? $vonJahr : $vonJahr - 1;
    $wjBeginnDatum = sprintf('%04d%02d%02d', $wjJahr, $wjMonat, $wjTag);

    $bezeichnung = "Kasseneingang {$von} bis {$bis}";
    if ($beraterNr === '1001' && $mandantNr === '1') {
        // Dummy-Konfiguration (siehe tools/sql/2026-08-10_datev_extf_config.sql)
        // noch nicht durch die Kanzlei korrigiert - Warnung direkt ins
        // (DATEV-konforme) Bezeichnungsfeld der Kopfzeile, damit sie beim
        // Import/in DATEV-Logs sichtbar bleibt statt nur im Server-Log.
        $bezeichnung = "ACHTUNG DUMMY-BERATER-/MANDANTENNUMMER, VOR IMPORT MIT KANZLEI KORRIGIEREN - " . $bezeichnung;
    }

    $erzeugtAm = date('YmdHis') . '000';
    $vonKompakt = str_replace('-', '', $von);
    $bisKompakt = str_replace('-', '', $bis);

    $header = datev_quote('EXTF') . ';700;21;' . datev_quote('Buchungsstapel') . ';7;' . $erzeugtAm . ';;' .
        datev_quote('VS') . ';' . datev_quote('vetsoft') . ';;' .
        $beraterNr . ';' . $mandantNr . ';' . $wjBeginnDatum . ';' . $sachkontenlaenge . ';' .
        $vonKompakt . ';' . $bisKompakt . ';' . datev_quote($bezeichnung) . ';;1;;0;' . datev_quote($waehrung) .
        ';;;;;;;;;;' . "\r\n";

    $spalten = datev_quote('Umsatz (ohne Soll/Haben-Kz)') . ';' . datev_quote('Soll/Haben-Kennzeichen') . ';' .
        datev_quote('WKZ Umsatz') . ';' . datev_quote('Kurs') . ';' . datev_quote('Basis-Umsatz') . ';' .
        datev_quote('WKZ Basis-Umsatz') . ';' . datev_quote('Konto') . ';' .
        datev_quote('Gegenkonto (ohne BU-Schlüssel)') . ';' . datev_quote('BU-Schlüssel') . ';' .
        datev_quote('Belegdatum') . ';' . datev_quote('Belegfeld 1') . ';' . datev_quote('Belegfeld 2') . ';' .
        datev_quote('Skonto') . ';' . datev_quote('Buchungstext') . ';' . datev_quote('Postensperre') . ';' .
        datev_quote('Diverse Adressnummer') . ';' . datev_quote('Geschäftspartnerbank') . ';' .
        datev_quote('Sachverhalt') . ';' . datev_quote('Zinssperre') . ';' . datev_quote('Beleglink') . "\r\n";

    $arten = [
        'B' => ['konto1_praxis' => fibu_kasse, 'konto1_med' => fibu_kasse,
            'text_praxis' => 'Praxis', 'text_arznei' => 'Arzneimittel', 'text_futter' => 'Tierfutter'],
        'K' => ['konto1_praxis' => fibu_bank_praxis, 'konto1_med' => fibu_bank_apo,
            'text_praxis' => 'EC-Praxis', 'text_arznei' => 'EC-Arzneimittel', 'text_futter' => 'EC-Tierfutter'],
        'U' => ['konto1_praxis' => fibu_bank_praxis, 'konto1_med' => fibu_bank_apo,
            'text_praxis' => 'Praxis', 'text_arznei' => 'Arzneimittel', 'text_futter' => 'Tierfutter'],
    ];
    $zeilen = '';
    foreach ($arten as $art => $k) {
        foreach (zahlung_lexware_rows($db, $von, $bis, $art) as $row) {
            $tag = substr($row[0], 0, 2);
            $monat = substr($row[0], 3, 2);
            $belegdatum = $tag . $monat;
            $name = $row[5];
            if ((float)$row[1] > 0) {
                $zeilen .= number_format((float)$row[1], 2, ',', '') . ';' . datev_quote('S') . ';;;;;' .
                    $k['konto1_praxis'] . ';' . fibu_praxis . ';;' . $belegdatum . ';' . datev_quote($name) .
                    ';;;' . datev_quote("{$k['text_praxis']} {$name}") . ';;;;;;' . "\r\n";
            }
            if ((float)$row[2] > 0) {
                $zeilen .= number_format((float)$row[2], 2, ',', '') . ';' . datev_quote('S') . ';;;;;' .
                    $k['konto1_med'] . ';' . fibu_arznei . ';;' . $belegdatum . ';' . datev_quote($name) .
                    ';;;' . datev_quote("{$k['text_arznei']} {$name}") . ';;;;;;' . "\r\n";
            }
            if ((float)$row[3] > 0) {
                $zeilen .= number_format((float)$row[3], 2, ',', '') . ';' . datev_quote('S') . ';;;;;' .
                    $k['konto1_med'] . ';' . fibu_futter . ';;' . $belegdatum . ';' . datev_quote($name) .
                    ';;;' . datev_quote("{$k['text_futter']} {$name}") . ';;;;;;' . "\r\n";
            }
        }
    }

    return $header . $spalten . $zeilen;
}

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? '';

    if ($module !== 'zahlung_abgabe') {
        api_fail(400, 'Unbekannte Ressource');
    }

    if (!$perm['can_view_umsatz']) {
        api_fail(403, 'Keine Berechtigung für Zahlungseingänge');
    }

    if ($method === 'GET' && $action === 'tagesliste') {
        $von = $_GET['von'] ?? date('Y-m-01');
        $bis = $_GET['bis'] ?? date('Y-m-d');

        $db->query_params(
            "SELECT z.datum, z.typ, w.bezeichnung, " .
            "SUM(z.brutto_a - COALESCE(z.brutto_abgabemed, 0)) AS leistung, " .
            "SUM(COALESCE(z.brutto_abgabemed, 0)) AS arznei, " .
            "SUM(z.brutto_b) AS futter, SUM(z.betrag) AS gesamt, COUNT(*) AS anzahl " .
            "FROM vs_bezahlt z LEFT JOIN vs_zahlweise w ON w.kurz = z.typ " .
            "WHERE z.datum >= $1 AND z.datum <= $2 " .
            "GROUP BY z.datum, z.typ, w.bezeichnung " .
            "ORDER BY z.datum DESC, z.typ",
            [$von, $bis]
        );
        $result = [];
        $gesamtsumme = 0.0;
        while ($row = $db->fetch_row()) {
            $gesamt = round((float)$row[6], 2);
            $gesamtsumme += $gesamt;
            $result[] = [
                'datum' => field_to_json($row[0], ['type' => 'date']),
                'typ' => $row[1],
                'typ_bezeichnung' => $row[2] ?? $row[1],
                'leistung' => round((float)$row[3], 2),
                'arznei' => round((float)$row[4], 2),
                'futter' => round((float)$row[5], 2),
                'gesamt' => $gesamt,
                'anzahl' => (int)$row[7],
            ];
        }
        $db->free_result();
        echo json_encode(['items' => $result, 'gesamtsumme' => round($gesamtsumme, 2), 'von' => $von, 'bis' => $bis], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'GET' && $action === 'export') {
        $von = $_GET['von'] ?? date('Y-m-01');
        $bis = $_GET['bis'] ?? date('Y-m-d');
        // Wie in der Klassik (zahlung_abgabe.php::tagesumsaetze()) entscheidet
        // die vs_config-Konstante exp_format, welches Format erzeugt wird.
        // Default "2" (DATEV-Standard) wie im Original.
        $format = defined('exp_format') ? (string)constant('exp_format') : '2';
        $lexware_konten = ['fibu_kasse', 'fibu_bank_apo', 'fibu_bank_praxis', 'fibu_bank2_praxis',
            'fibu_praxis', 'fibu_arznei', 'fibu_futter', 'fibu_transit', 'fibu_transit_b',
            'fibu_transit_aag_praxis', 'fibu_waehrung'];
        if ($format === '1') {
            foreach ($lexware_konten as $c) {
                if (!defined($c)) api_fail(500, "Fibu-Konto '$c' ist nicht in vs_config konfiguriert (siehe zahlung_abgabe.php-Kopfkommentar).");
            }
            $csv = zahlung_export_lexware_split($db, $von, $bis);
        } elseif ($format === '3') {
            foreach ($lexware_konten as $c) {
                if (!defined($c)) api_fail(500, "Fibu-Konto '$c' ist nicht in vs_config konfiguriert (siehe zahlung_abgabe.php-Kopfkommentar).");
            }
            $csv = zahlung_export_lexware_einzel($db, $von, $bis);
        } elseif ($format === '5') {
            foreach (['fibu_kasse', 'fibu_bank_praxis', 'fibu_bank_apo', 'fibu_praxis', 'fibu_arznei', 'fibu_futter',
                'datev_berater_nr', 'datev_mandant_nr', 'datev_sachkontenlaenge', 'datev_wj_beginn'] as $c) {
                if (!defined($c)) api_fail(500, "Konto/Parameter '$c' ist nicht in vs_config konfiguriert (siehe tools/sql/2026-08-10_datev_extf_config.sql).");
            }
            $csv = zahlung_export_datev_extf($db, $von, $bis);
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="EXTF_Buchungsstapel.csv"');
            echo $csv;
            exit;
        } elseif ($format === '4') {
            // 2026-08-14: bis hierhin fehlte dieser Zweig komplett - $format
            // fiel bei exp_format=4 stillschweigend in den else-Zweig unten
            // (einfaches DATEV-Format ohne Teilzahlungs-Aufsplittung), was
            // bei konfigurierten exp_format=4-Instanzen falsche Buchungsdaten
            // exportiert haette.
            foreach (['fibu_kasse', 'fibu_bank_karte', 'fibu_bank_u', 'fibu_praxis_leistung',
                'fibu_praxis_arznei_angewendet', 'fibu_praxis_sonstige', 'fibu_praxis_arznei_abgegeben', 'fibu_futter'] as $c) {
                if (!defined($c)) api_fail(500, "Fibu-Konto '$c' ist nicht in vs_config konfiguriert (siehe zahlung_abgabe.php-Kopfkommentar).");
            }
            $csv = zahlung_export_datev_teilzahlung($db, $von, $bis);
        } else {
            foreach (['fibu_kasse', 'fibu_bank_praxis', 'fibu_bank_apo', 'fibu_praxis', 'fibu_arznei', 'fibu_futter'] as $c) {
                if (!defined($c)) api_fail(500, "Fibu-Konto '$c' ist nicht in vs_config konfiguriert (siehe zahlung_abgabe.php-Kopfkommentar).");
            }
            $csv = zahlung_export_datev($db, $von, $bis);
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="Kasseneingang.csv"');
        echo $csv;
        exit;
    } elseif ($method === 'GET' && $action === 'detail') {
        $datum = $_GET['datum'] ?? '';
        $typ = $_GET['typ'] ?? '';
        if ($datum === '' || $typ === '') {
            api_fail(422, 'datum und typ erforderlich');
        }

        $db->query_params(
            "SELECT z.bezahlt_id, z.datum, z.betrag, z.brutto_a, z.brutto_b, z.brutto_abgabemed, " .
            "z.gebucht, b.besitzer_id, b.name, b.vorname, p.name, h.diagnose " .
            "FROM vs_bezahlt z, vs_behandlung h, vs_patient p, vs_besitzer b " .
            "WHERE z.behandlung_id = h.behandlung_id AND h.patient_id = p.patient_id " .
            "AND p.besitzer_id = b.besitzer_id AND z.datum = $1 AND z.typ = $2 " .
            "ORDER BY z.bezahlt_id",
            [$datum, $typ]
        );
        $result = [];
        while ($row = $db->fetch_row()) {
            $result[] = [
                'bezahlt_id' => (int)$row[0],
                'datum' => field_to_json($row[1], ['type' => 'date']),
                'betrag' => round((float)$row[2], 2),
                'brutto_a' => round((float)$row[3], 2),
                'brutto_b' => round((float)$row[4], 2),
                'brutto_abgabemed' => round((float)($row[5] ?? 0), 2),
                'gebucht' => $row[6] === '1',
                'besitzer_id' => (int)$row[7],
                'besitzer_name' => $row[8],
                'besitzer_vorname' => $row[9] ?? '',
                'patient_name' => $row[10],
                'diagnose' => $row[11] ?? '',
            ];
        }
        $db->free_result();
        echo json_encode(['items' => $result], JSON_UNESCAPED_UNICODE);
    } elseif ($method === 'POST' && $action === 'set_buchung') {
        $body = json_decode(file_get_contents('php://input'), true) ?? [];
        $von = $body['von'] ?? '';
        $bis = $body['bis'] ?? '';
        if ($von === '' || $bis === '' || !array_key_exists('gebucht', $body)) {
            api_fail(422, 'von, bis und gebucht sind erforderlich');
        }
        $gebucht = $body['gebucht'] ? '1' : '0';

        $db->query_params(
            "UPDATE vs_bezahlt SET gebucht = $1 WHERE datum >= $2 AND datum <= $3",
            [$gebucht, $von, $bis]
        );
        if ($db->result === false) {
            api_fail(422, 'Buchungszeitraum konnte nicht geändert werden.');
        }
        $anzahl = pg_affected_rows($db->result);
        $db->free_result();
        echo json_encode(['success' => true, 'anzahl' => $anzahl], JSON_UNESCAPED_UNICODE);
    } else {
        api_fail(400, 'Ungültige Anfrage');
    }

    $db->close();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
