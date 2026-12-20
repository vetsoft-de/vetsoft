<?php
// Hilfsfunktionen fuer das Modul behposition (Sperr-Pruefung, "Alles"-
// Freitextsuche, Schnellerfassungs-Vorschau, Einfuegen je Typ).
// Eingebunden von ../karteikarte-api.php.
if (!defined('KARTEI26_API')) { http_response_code(404); exit; }

require_once __DIR__ . '/../../vs_lib/umwidmung.php';
require_once __DIR__ . '/../../vs_lib/tam_tierart.php';
require_once __DIR__ . '/../../vs_lib/lagerbestand_lib.php';

function behposition_lager_sperre_aktiv()
{
    return defined('lagerbestand_eingabe_sperren') && in_array(strtolower(trim((string)lagerbestand_eingabe_sperren)), ['1', 'ja', 'true'], true);
}

function behposition_lager_typ($typ): ?string
{
    return match ($typ) {
        'M', 'A' => 'medikament',
        'I' => 'impfung',
        default => null,
    };
}

function behposition_lager_link($typ, $id): string
{
    return '../tools/lagerbestand.php?' . http_build_query([
        'typ' => behposition_lager_typ($typ),
        'item_id' => (int)$id,
    ]);
}

function behposition_lager_sperrantwort(string $hinweis, string $link): void
{
    http_response_code(422);
    echo json_encode(['error' => $hinweis, 'lager_links' => [$link]], JSON_UNESCAPED_UNICODE);
    exit();
}

function behposition_lagerhinweis($db, $typ, $id, $menge, $tp = false)
{
    $lagerTyp = behposition_lager_typ($typ);
    if ($lagerTyp === null) return null;
    $bestand = lagerbestand_berechne($db, $lagerTyp, (int)$id);
    if ($bestand === null) return null;
    $verbrauch = lagerbestand_austragungsmenge($lagerTyp, $menge, $tp, $bestand['t_anteil']);
    $rest = round($bestand['bestand'] - $verbrauch, 2);
    if ($bestand['bestand'] > 0 && $rest > 0) return null;
    return 'Achtung: Der berechnete Lagerbestand ist ' . number_format($bestand['bestand'], 2, ',', '.') .
        ($rest < $bestand['bestand'] ? ' und reicht für diese Menge nicht aus.' : '.');
}

function validiere_umwidmung($werte)
{
    if (!is_array($werte)) api_fail(422, 'Bitte die Umwidmung für diesen Fall dokumentieren.');
    $limits = ['indikation'=>500, 'begruendung'=>2000, 'grundlage'=>1000, 'pruefdatum'=>10,
        'tierart'=>100, 'wartezeit'=>500, 'rechnung_text'=>1000, 'beleg_text'=>1000, 'apothekenliste_text'=>10000];
    foreach ($limits as $feld => $max) {
        $text = $werte[$feld] ?? '';
        if (!is_string($text) || mb_strlen($text) > $max || str_contains($text, chr(0))) {
            api_fail(422, "Ungültiger Wert für $feld (maximal $max Zeichen).");
        }
        if (array_key_exists($feld, $werte)) $werte[$feld] = trim($text);
    }
    foreach (['indikation', 'begruendung', 'grundlage', 'pruefdatum'] as $feld) {
        $werte[$feld] = trim((string)($werte[$feld] ?? ''));
    }
    // Alle Angaben sind optionale Vorschläge; mit Okay darf auch ein leerer
    // Dokumentationssatz gespeichert werden.
    $datum = $werte['pruefdatum'];
    if ($datum !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $datum, $m) || !checkdate($m[2], $m[3], $m[1]))) {
        api_fail(422, 'Ungültiges Prüfdatum.');
    }
    $kg = $werte['gewicht'] ?? '';
    if ($kg !== '' && (!is_numeric($kg) || $kg <= 0 || $kg > 99999.999)) api_fail(422, 'Ungültiges Gewicht.');
    return $werte;
}

function umwidmung_signatur($db, $userId)
{
    $db->query_params("SELECT anrede, vorname, name FROM vs_user WHERE user_id=$1", [(int)$userId]);
    $row = $db->fetch_row();
    $db->free_result();
    if (!$row) return '';
    $name = trim(implode(' ', array_filter([
        trim((string)$row[1]), trim((string)$row[2]),
    ], static fn($teil) => $teil !== '')));
    if ($name === '') return '';
    $beruf = $row[0] === 'Frau' ? 'Tierärztin' : ($row[0] === 'Herr' ? 'Tierarzt' : '');
    return $beruf === '' ? $name : $name . ' - ' . $beruf;
}

// Sperr-Pruefung fuer einzelne Leistungspositionen - strenger als
// behandlung_loesch_status(): wie im Original (show_behposition() in
// position_functions.php) sind Positionen schon dann gesperrt (kein
// Hinzufuegen/Aendern/Loeschen mehr), wenn die Behandlung eine Rechnung hat
// ODER wenn bereits gebuchte Zahlungen (vs_bezahlt.gebucht='1') zu ihr
// vorliegen - selbst wenn noch keine Rechnung erstellt wurde. Text 1:1 aus
// dem Original uebernommen. Von behandlung/get (Anzeige-Vorpruefung) UND von
// behposition/create,update,delete sowie behposition/all-confirm
// (tatsaechliche Durchsetzung) gemeinsam genutzt.
function behposition_sperr_status($db, $behandlungId)
{
    $hatRechnung = behandlung_hat_rechnung($db, $behandlungId);

    $db->query_params("SELECT 1 FROM vs_bezahlt WHERE behandlung_id = $1 AND gebucht = '1' LIMIT 1", [$behandlungId]);
    $hatGebuchteZahlung = (bool)$db->fetch_row();
    $db->free_result();

    $gesperrt = $hatRechnung || $hatGebuchteZahlung;

    return [
        'gesperrt' => $gesperrt,
        'hinweis' => $gesperrt
            ? 'Diese Behandlung ist Bestandteil einer Rechnung / Quittung oder Bezahlungen liegen im bereits gebuchten Zeitraum. Positionen können nicht zugefügt, verändert oder gelöscht werden.'
            : null,
    ];
}

// Ruft je nach (bereits validiertem) typ/tp die passende, unveraenderte
// insert_*()-Funktion aus behandlung_position_lib.php auf (fuer die Alles-
// Erfassung, action=behposition/all-confirm).
function insert_position_by_typ($db, $typ, $menge, $id, $tp, $faktor, $patientId, $behandlungId, &$positionId = null, &$lagerLinks = [])
{
    // Die Positions-Funktionen in behandlung_position_lib.php setzen diese Werte in SQL-Text
    // ein - hier auf Ganzzahlen festnageln.
    $patientId = (int)$patientId;
    $behandlungId = (int)$behandlungId;
    $id = (int)$id;
    $warnung = null;
    switch ($typ) {
        case 'L':
            insert_leistung($db, 'L', $menge, $id, $patientId, $behandlungId, $faktor);
            break;
        case 'M':
        case 'A':
            $nameColumn = $tp ? 't_bezeichnung' : 'bezeichnung';
            $db->query_params(
                "SELECT 1 FROM vs_medikament WHERE medikament_id = $1 " .
                "AND $nameColumn IS NOT NULL AND btrim($nameColumn) <> '' FOR UPDATE",
                [$id]
            );
            if (!$db->fetch_row()) api_fail(422, 'Dieses Medikament ist nicht mehr vorhanden.');
            $db->free_result();
            $hinweis = behposition_lagerhinweis($db, $typ, $id, $menge, $tp);
            if ($hinweis !== null) {
                $link = behposition_lager_link($typ, $id);
                if (behposition_lager_sperre_aktiv()) behposition_lager_sperrantwort($hinweis, $link);
                $lagerLinks[$link] = $link;
            }
            $warnung = insert_medikament($db, $typ, $menge, $id, $tp, $patientId, $behandlungId, $positionId);
            $warnung = $hinweis === null ? $warnung : ($warnung ? $warnung . "\n" . $hinweis : $hinweis);
            break;
        case 'I':
            $db->query_params("SELECT 1 FROM vs_impfung WHERE impfung_id = $1 AND bezeichnung IS NOT NULL AND btrim(bezeichnung) <> '' FOR UPDATE", [$id]);
            if (!$db->fetch_row()) api_fail(422, 'Dieser Impfstoff ist nicht mehr vorhanden.');
            $db->free_result();
            $hinweis = behposition_lagerhinweis($db, 'I', $id, $menge, false);
            if ($hinweis !== null) {
                $link = behposition_lager_link($typ, $id);
                if (behposition_lager_sperre_aktiv()) behposition_lager_sperrantwort($hinweis, $link);
                $lagerLinks[$link] = $link;
            }
            insert_impfung($db, 'I', $menge, $id, $patientId, $behandlungId);
            $verfall = impfstoff_verfall_hinweis($db, $id);
            $warnung = $hinweis === null ? $verfall : ($verfall ? $verfall . "\n" . $hinweis : $hinweis);
            break;
        case 'F':
            insert_futter($db, 'F', $menge, $id, $tp, $patientId, $behandlungId);
            break;
        case 'R':
            insert_fremdleistung($db, 'R', $menge, $id, $patientId, $behandlungId);
            break;
        case 'V':
            insert_verbrauchsmaterial($db, 'V', $menge, $id, $patientId, $behandlungId);
            break;
        case 'W':
            insert_waren($db, 'W', $menge, $id, $patientId, $behandlungId);
            break;
        case 'S':
            $db->query_params("SELECT 1 FROM vs_stapos s
                JOIN vs_medikament m ON m.medikament_id=s.position_id
                JOIN vs_med_typ t ON t.med_typ_id=m.med_typ_id
                WHERE s.standard_id=$1 AND s.typ IN ('M','A')
                AND (t.humanarzneimittel='1' OR t.zulassung ILIKE '%Mensch%') LIMIT 1", [$id]);
            if ($db->fetch_row()) api_fail(422, 'Standard enthält Humanarzneimittel. Bitte Positionen einzeln erfassen und Umwidmung prüfen.');
            $db->free_result();
            // Eine inzwischen gesperrte Position darf nicht still aus einem Paket entfallen.
            $db->query_params("SELECT 1 FROM vs_stapos p
                LEFT JOIN vs_medikament m ON m.medikament_id=p.position_id
                LEFT JOIN vs_impfung i ON i.impfung_id=p.position_id
                WHERE p.standard_id=$1 AND (
                    (p.typ IN ('M','A') AND (m.verfuegbar IS DISTINCT FROM '1'
                        OR btrim(coalesce(CASE WHEN p.tp='1' THEN m.t_bezeichnung ELSE m.bezeichnung END,''))=''))
                    OR (p.typ='I' AND (i.verfuegbar IS DISTINCT FROM '1' OR btrim(coalesce(i.bezeichnung,''))=''))
                ) LIMIT 1", [$id]);
            if ($db->fetch_row()) api_fail(422, 'Standardbehandlung enthält nicht verfügbare Positionen. Bitte Stammdaten prüfen.');
            $db->free_result();
            if (behposition_lager_sperre_aktiv()) {
                $db->query_params("SELECT typ, position_id, menge, tp FROM vs_stapos WHERE standard_id=$1 AND typ IN ('M','A','I')", [$id]);
                $stdItems = [];
                while ($stdItem = $db->fetch_row()) $stdItems[] = $stdItem;
                $db->free_result();
                foreach ($stdItems as $stdItem) {
                    $stdType = $stdItem[0];
                    $stdQty = (float)$stdItem[2] * (float)$menge;
                    $stdHint = behposition_lagerhinweis($db, $stdType, (int)$stdItem[1], $stdQty, (bool)$stdItem[3]);
                    if ($stdHint !== null) {
                        behposition_lager_sperrantwort($stdHint, behposition_lager_link($stdType, $stdItem[1]));
                    }
                }
            }
            $warnung = insert_standard($db, 'S', $menge, $id, $patientId, $behandlungId, $faktor);
            // Impfungen in der Standardbehandlung ebenso pruefen wie Einzelbuchungen
            $hinweise = $warnung ? [$warnung] : [];
            $db->query_params("SELECT position_id FROM vs_stapos WHERE standard_id = $1 AND typ = 'I'", [$id]);
            $impfIds = [];
            while ($row = $db->fetch_row()) $impfIds[] = (int)$row[0];
            $db->free_result();
            foreach ($impfIds as $impfId) {
                $h = impfstoff_verfall_hinweis($db, $impfId);
                if ($h) $hinweise[] = $h;
                $lh = behposition_lagerhinweis($db, 'I', $impfId, $menge, false);
                if ($lh) {
                    $hinweise[] = $lh;
                    $link = behposition_lager_link('I', $impfId);
                    $lagerLinks[$link] = $link;
                }
            }
            $warnung = $hinweise ? implode(' ', $hinweise) : null;
            break;
    }
    return $warnung;
}

// ---------- "Alles"-Freitextsuche (Leistungen) ----------
//
// position_functions.php::analyze_all() macht dasselbe, baut die Suche aber
// als ROH INTERPOLIERTES SQL (z.B. "... where bezeichnung like '%" .
// $all_text . "%'") - hier voll vom Client kommender Freitext, eine direkte
// SQL-Injection-Luecke. Deshalb hier nur das reine Parsing (kein SQL)
// uebernommen, die Suche selbst mit ILIKE + query_params() (parametrisiert)
// neu gebaut. Zweistufiger Ablauf wie im Original: erst Picklist zeigen
// (all-search, waehrend des Tippens), dann eine Auswahl bestaetigen
// (all-confirm) - Gross-/Kleinschreibung ist hier bedeutungstragend: z.B.
// "M" = Medikament OP-Packung, "m" = Medikament Teilpackung.
function parse_all_text($text)
{
    $t = (string)$text;
    if ($t === '') {
        return ['error' => 'Bitte einen Suchtext eingeben'];
    }
    // Bei M/A/F ist Gross-/Kleinschreibung bedeutsam (OP-Packung vs.
    // Teilpackung, siehe all_type_map()). Bei allen anderen Typen gibt es im
    // Original (analyze_all()) schlicht keine Grossschreib-Variante - das
    // hier zusaetzlich als Tippfalle beizubehalten waere unnoetig (z.B. ist
    // "S" fuer Standardbehandlung die naheliegendste Schreibweise), deshalb
    // fuer diese Typen die Eingabe auf Kleinbuchstaben normalisieren.
    $caseSensitive = ['M', 'A', 'F', 'm', 'a', 'f'];
    $first = $t[0];
    $typ = in_array($first, $caseSensitive, true) ? $first : mb_strtolower($first);

    $firsts = ['m', 'M', 'A', 'a', 'l', 'i', 'F', 'f', 'r', 's', 'v', 'w'];
    if (!in_array($typ, $firsts, true)) {
        return ['error' => 'Falscher Typ. Erlaubt sind: l,M,m,A,a,i,F,f,r,s,v,w'];
    }
    // Nur M/A/m/a duerfen ein Komma in der Mengenangabe haben (wie im
    // Original) - F/f hat zwar auch eine bedeutungstragende Gross-/
    // Kleinschreibung (OP-Packung/Teilmenge), aber keine Komma-Menge.
    $med = ['M', 'A', 'm', 'a'];
    $zahl = in_array($typ, $med, true)
        ? ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', ',']
        : ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    $i = 1;
    while (isset($t[$i]) && in_array($t[$i], $zahl, true)) $i++;
    $menge = $i > 1 ? (float)str_replace(',', '.', substr($t, 1, $i - 1)) : 1.0;
    $suchtext = rtrim(substr($t, $i));
    if ($suchtext === '') {
        return ['error' => 'Bitte einen Suchtext eingeben'];
    }
    return ['typ' => $typ, 'menge' => $menge, 'suchtext' => $suchtext];
}

// Feste Zuordnung Typ-Buchstabe -> [Tabelle, ID-Spalte, gespeicherter
// vs_behposition.typ-Code, Teilpackung ja/nein]. Kommt nie aus der Anfrage,
// schuetzt so vor SQL-Injection ueber Tabellen-/Spaltennamen.
function all_type_map($typ)
{
    $map = [
        'l' => ['vs_leistung', 'leistung_id', 'L', 0],
        'M' => ['vs_medikament', 'medikament_id', 'M', 0],
        'm' => ['vs_medikament', 'medikament_id', 'M', 1],
        'A' => ['vs_medikament', 'medikament_id', 'A', 0],
        'a' => ['vs_medikament', 'medikament_id', 'A', 1],
        'F' => ['vs_futter', 'futter_id', 'F', 0],
        'f' => ['vs_futter', 'futter_id', 'F', 1],
        'i' => ['vs_impfung', 'impfung_id', 'I', 0],
        'r' => ['vs_fremdleistung', 'fremdleistung_id', 'R', 0],
        'v' => ['vs_verbrauchsmaterial', 'verbrauchsmaterial_id', 'V', 0],
        'w' => ['vs_waren', 'waren_id', 'W', 0],
        's' => ['vs_standard', 'standard_id', 'S', 0],
    ];
    return $map[$typ] ?? null;
}

// Live-Vorschau (Preis + Medikamenteninfos) fuer die Schnellerfassung, analog
// zu dem, was die Klassik beim Waehlen in der Trefferliste per Ajax rechts
// neben der Suche einblendete (siehe kartei.js: all_lb_changed() ->
// handle_all_lb.php -> pos_info.php::create_pos_info_text()). Anders als dort
// hier keine fertige HTML-Zeichenkette, sondern strukturierte Werte (passend
// zum Rest dieser API), damit das Frontend sie mit den eigenen Bootstrap-
// Icons statt der alten GIFs darstellen kann. $id kommt vom Client (id des
// zuvor per all-search gefundenen Treffers) - deshalb hier immer als Ganzzahl
// gecastet, bevor er (auch ueber preis_standard()) in interpolierte SQL
// einfliesst.
function build_all_preview($db, $storedTyp, $tp, $id, $menge, $faktor)
{
    $id = (int)$id;
    if ($id <= 0) return null;
    $menge = (float)$menge;
    if ($menge <= 0) $menge = 1.0;
    $faktor = (float)$faktor;
    if ($faktor < 1 || $faktor > 3) $faktor = 1.0;
    $mwstA = (float)ctp(A);
    $mwstB = (float)ctp(B);

    $out = [
        'bezeichnung' => '', 'preis_brutto' => null, 'mwst_pct' => null, 'faktor' => null,
        'faktor_hinweis' => null, 'warnhinweis' => null, 'dosierung' => null, 'memo' => null,
        'positionen' => null, 'humanarzneimittel' => false, 'apothekenliste_text' => '',
        'umwidmung_grundlage' => defined('umwidmung_grundlage') ? umwidmung_grundlage : 'Erklärung: Verschreibung gem. Art. 112 VO (EU) 2019/6 (Umwidmung)',
        'medikament' => null, 'wirkstoff' => '',
    ];

    switch ($storedTyp) {
        case 'L':
            $db->query_params("SELECT bezeichnung, preis, faktor, faktor_typ, memo FROM vs_leistung WHERE leistung_id = $1", [$id]);
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row) return null;
            $out['bezeichnung'] = $row[0];
            $lFaktor = $faktor;
            $stdFaktor = (float)$row[2];
            if ($stdFaktor != 0) {
                switch ($row[3]) {
                    case 'i':
                        $lFaktor = $stdFaktor;
                        $out['faktor_hinweis'] = "Bei {$row[0]} wird immer der Faktor " . rtrim(rtrim(number_format($stdFaktor, 1, ',', ''), '0'), ',') . " berechnet";
                        break;
                    case 'o':
                        if ($faktor > $stdFaktor) {
                            $lFaktor = $stdFaktor;
                            $out['faktor_hinweis'] = "Bei {$row[0]} ist der Faktor " . number_format($stdFaktor, 1, ',', '') . " die Höchstgrenze";
                        }
                        break;
                    case 'u':
                        if ($faktor < $stdFaktor) {
                            $lFaktor = $stdFaktor;
                            $out['faktor_hinweis'] = "Bei {$row[0]} ist der Faktor " . number_format($stdFaktor, 1, ',', '') . " die Untergrenze";
                        }
                        break;
                }
            }
            $out['faktor'] = $lFaktor;
            $out['mwst_pct'] = $mwstA;
            $out['preis_brutto'] = (float)$row[1] * $menge * $lFaktor * (1 + $mwstA / 100);
            if ($row[4] !== '' && $row[4] !== null) $out['memo'] = $row[4];
            break;

        case 'M':
            $col = $tp ? 't_bezeichnung' : 'bezeichnung';
            $preisCol = $tp ? 't_vk' : 'preis';
            $db->query_params(
                "SELECT m.$col, m.$preisCol, m.warnhinweis, m.dosierung, m.min_menge, COALESCE(t.zulassung, ''), " .
                "COALESCE(t.humanarzneimittel, '0'), " .
                "COALESCE(t.apothekenliste_text, ''), COALESCE(t.bezeichnung, ''), " .
                "COALESCE(t.wirkstoffe, '') " .
                "FROM vs_medikament m LEFT JOIN vs_med_typ t ON t.med_typ_id = m.med_typ_id " .
                "WHERE m.medikament_id = $1",
                [$id]
            );
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row) return null;
            $out['bezeichnung'] = $row[0];
            $out['humanarzneimittel'] = ist_humanarzneimittel($row[6], $row[5]);
            $out['apothekenliste_text'] = (string)$row[7];
            $out['medikament'] = (string)$row[0];
            $out['wirkstoff'] = (string)$row[9];
            $m = $menge;
            $minMenge = (float)$row[4];
            if ($tp && $minMenge > 0) {
                $m = ceil($m);
                if ($m < $minMenge) $m = $minMenge;
            }
            $out['lagerhinweis'] = behposition_lagerhinweis($db, 'M', $id, $m, $tp);
            $out['mwst_pct'] = $mwstA;
            $out['preis_brutto'] = (float)$row[1] * $m * (1 + $mwstA / 100);
            if ($row[2] !== '' && $row[2] !== null) $out['warnhinweis'] = $row[2];
            if ($row[3] !== '' && $row[3] !== null) $out['dosierung'] = $row[3];
            break;

        case 'A':
            $col = $tp ? 't_bezeichnung' : 'bezeichnung';
            $preisCol = $tp ? 't_vk' : 'preis';
            $db->query_params(
                "SELECT m.$col, m.$preisCol, m.warnhinweis, m.dosierung, COALESCE(t.zulassung, ''), " .
                "COALESCE(t.humanarzneimittel, '0'), " .
                "COALESCE(t.apothekenliste_text, ''), COALESCE(t.bezeichnung, ''), " .
                "COALESCE(t.wirkstoffe, '') " .
                "FROM vs_medikament m LEFT JOIN vs_med_typ t ON t.med_typ_id = m.med_typ_id " .
                "WHERE m.medikament_id = $1",
                [$id]
            );
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row) return null;
            $out['bezeichnung'] = $row[0];
            $out['humanarzneimittel'] = ist_humanarzneimittel($row[5], $row[4]);
            $out['lagerhinweis'] = behposition_lagerhinweis($db, 'A', $id, $menge, false);
            $out['apothekenliste_text'] = (string)$row[6];
            $out['medikament'] = (string)$row[0];
            $out['wirkstoff'] = (string)$row[8];
            $out['mwst_pct'] = $mwstA;
            $out['preis_brutto'] = (float)$row[1] * $menge * (1 + $mwstA / 100);
            if ($row[2] !== '' && $row[2] !== null) $out['warnhinweis'] = $row[2];
            if ($row[3] !== '' && $row[3] !== null) $out['dosierung'] = $row[3];
            break;

        case 'F':
            $col = $tp ? 't_bezeichnung' : 'bezeichnung';
            $preisCol = $tp ? 't_vk' : 'preis';
            $db->query_params("SELECT $col, $preisCol, memo FROM vs_futter WHERE futter_id = $1", [$id]);
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row) return null;
            $out['bezeichnung'] = $row[0];
            $out['mwst_pct'] = $mwstB;
            $out['preis_brutto'] = (float)$row[1] * $menge * (1 + $mwstB / 100);
            if ($row[2] !== '' && $row[2] !== null) $out['memo'] = $row[2];
            break;

        case 'I':
            $db->query_params("SELECT bezeichnung, preis, memo, charge FROM vs_impfung WHERE impfung_id = $1", [$id]);
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row) return null;
            $out['bezeichnung'] = $row[0];
            $out['lagerhinweis'] = behposition_lagerhinweis($db, 'I', $id, $menge, false);
            $out['mwst_pct'] = $mwstA;
            $out['preis_brutto'] = (float)$row[1] * $menge * (1 + $mwstA / 100);
            if ($row[3] !== '' && $row[3] !== null) $out['warnhinweis'] = 'Aktuelle Charge: ' . $row[3];
            $verfall = impfstoff_verfall_hinweis($db, $id);
            if ($verfall) $out['warnhinweis'] = $verfall;
            if ($row[2] !== '' && $row[2] !== null) $out['memo'] = $row[2];
            break;

        case 'R':
        case 'V':
        case 'W':
            $tableMap = [
                'R' => ['vs_fremdleistung', 'fremdleistung_id'],
                'V' => ['vs_verbrauchsmaterial', 'verbrauchsmaterial_id'],
                'W' => ['vs_waren', 'waren_id'],
            ];
            [$table, $idCol] = $tableMap[$storedTyp];
            $db->query_params("SELECT bezeichnung, preis, memo FROM $table WHERE $idCol = $1", [$id]);
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row) return null;
            $out['bezeichnung'] = $row[0];
            $out['mwst_pct'] = $mwstA;
            $out['preis_brutto'] = (float)$row[1] * $menge * (1 + $mwstA / 100);
            if ($row[2] !== '' && $row[2] !== null) $out['memo'] = $row[2];
            break;

        case 'S':
            $db->query_params("SELECT bezeichnung, memo FROM vs_standard WHERE standard_id = $1", [$id]);
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row) return null;
            $out['bezeichnung'] = $row[0];
            $sFaktor = $faktor;
            $sBem = '';
            // preis_standard() ist die bestehende (komplexe) Paketpreis-Logik
            // aus der Klassik - bewusst wiederverwendet statt neu
            // nachgebaut, um das GOT-Faktor-Verhalten fuer Standard-
            // behandlungen nicht versehentlich abweichen zu lassen.
            $preis = preis_standard($db, $id, $sFaktor, $sBem);
            $out['faktor'] = (float)$sFaktor;
            if (trim($sBem) !== '') $out['faktor_hinweis'] = trim(strip_tags($sBem));
            $out['preis_brutto'] = (float)$preis;
            if ($row[1] !== '' && $row[1] !== null) $out['memo'] = $row[1];
            $db->query_params("SELECT typ, menge, bezeichnung FROM vs_stapos WHERE standard_id = $1", [$id]);
            $positionen = [];
            while ($srow = $db->fetch_row()) {
                $positionen[] = ['typ' => $srow[0], 'menge' => (float)$srow[1], 'bezeichnung' => $srow[2]];
            }
            $db->free_result();
            $out['positionen'] = $positionen;
            break;

        default:
            return null;
    }

    return $out;
}
