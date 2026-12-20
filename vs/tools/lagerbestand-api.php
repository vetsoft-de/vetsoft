<?php
/*
 *      lagerbestand-api.php
 *      REST-API fuer die Seite Lagerbestand (lagerbestand.php).
 *
 *      Bildet nach, was im klassischen System tatsaechlich an
 *      Lagerbestandsfuehrung existiert: tools/med_bilanz.php (Medikamente)
 *      und tools/impfung_bilanz.php (Impfungen) berechnen ueber einen
 *      gewaehlten Zeitraum "Zugang" (vs_med_zugang/vs_impfung_zugang, manuell
 *      erfasste Lieferungen) minus "Abgang" (vs_behposition, ueber die
 *      Zweckentfremdung des faktor-Feldes als medikament_id/impfung_id - wie
 *      in position_functions.php dokumentiert) zu einem laufenden "Bestand"
 *      innerhalb des Zeitraums. tools/med_zugang.php bzw. der analoge Dialog
 *      fuer Impfungen erfassen neue Lieferungen.
 *
 *      Futter/Verbrauchsmaterial/Waren haben im klassischen System KEINE
 *      entsprechende Zugangstabelle/Bilanz - fuer diese Kataloge existiert
 *      also nichts, was hier nachgebaut werden koennte, und sie bleiben
 *      deshalb aussen vor.
 *
 *      Original baut alle Abfragen per Stringverkettung roh aus $_REQUEST
 *      (SQL-Injection-Luecke) - hier durchgaengig parametrisiert
 *      (query_params()).
 *
 *      Zwei Nebenfunktionen der Originale jetzt nachgebaut (siehe
 *      lagerbestand_apply_medikament_kaskade()/
 *      lagerbestand_apply_impfung_kaskade() weiter unten):
 *      - med_zugang.php: optionale Preisanpassung von vs_medikament
 *        (epreis/preis/t_vk/t_ek) ueber dieselbe GOT-Preisstaffel wie das
 *        Original (Funktion "vk()", 1:1 uebernommen).
 *      - impfung_zugang.php: optionale Aktualisierung von
 *        vs_impfung.charge/verfalldatum/epreis.
 *      Beide sind vorher bewusst weggelassen worden ("reine
 *      Lagerbestandsfuehrung") - ohne sie war die Zugangserfassung fuer
 *      Medikamente/Impfungen im Vergleich zum Original unvollstaendig
 *      (fehlende Preis-/Chargenpflege).
 */

ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

include_once "../vs_lib/vs_db_objects.php";
include_once "../vs_lib/api_common.php";
include_once "../vs_lib/bs_form_objects.php"; // wg. changedateformat() (Verfalldatum-Formatierung im Kaskaden-Memo)
include_once "../vs_office_inc/config.inc.php";
include_once "../vs_lib/impfstoff_verfall_lib.php";
include_once "../vs_lib/lagerbestand_lib.php";

// typ-spezifische Tabellen-/Spaltennamen - Whitelist, verhindert dass typ als
// Tabellen-/Spaltenname roh in SQL landet.
function lagerbestand_typ_map($typ)
{
    $map = [
        'medikament' => [
            'katalogTable' => 'vs_medikament', 'katalogId' => 'medikament_id',
            'zugangTable' => 'vs_med_zugang', 'zugangId' => 'med_zugang_id', 'zugangFk' => 'medikament_id',
            'hatTeilpackung' => true,
            // vs_behposition.typ: 'M' = abgegeben, 'A' = angewendet (siehe
            // insert_medikament() in behandlung_position_lib.php).
            'posTypen' => ['M', 'A'],
        ],
        'impfung' => [
            'katalogTable' => 'vs_impfung', 'katalogId' => 'impfung_id',
            'zugangTable' => 'vs_impfung_zugang', 'zugangId' => 'impfung_zugang_id', 'zugangFk' => 'impfung_id',
            'hatTeilpackung' => false,
            // vs_behposition.typ: 'I' = Impfung (siehe insert_impfung()).
            'posTypen' => ['I'],
        ],
    ];
    return $map[$typ] ?? null;
}

function lagerbestand_ausbuchung_gruende()
{
    return [
        'Nichtverkauf',
        'verfallen',
        'beschädigt',
        'entsorgt',
        'zurückgerufen',
        'historische Altlast',
    ];
}

function lagerbestand_gueltiges_datum($wert): bool
{
    if (!is_string($wert) || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $wert)) return false;
    [$jahr, $monat, $tag] = array_map('intval', explode('-', $wert));
    return checkdate($monat, $tag, $jahr);
}

// Medikamentenabgaben sind artikelbezogen. Die Liste zeigt bekannte
// Verfalldaten zur Prüfung und berechnet keinen Chargen-Restbestand.
function medikamente_verfall_liste($db): array
{
    $db->query_params(
        "WITH lieferungen AS (
            SELECT medikament_id, COALESCE(NULLIF(btrim(charge), ''), '') AS charge,
                   verfalldatum, SUM(menge) AS menge
            FROM vs_med_zugang
            WHERE verfalldatum <= CURRENT_DATE + $1::int
            GROUP BY medikament_id, COALESCE(NULLIF(btrim(charge), ''), ''), verfalldatum
        ), ausbuchungen AS (
            SELECT item_id, COALESCE(charge, '') AS charge, verfalldatum, SUM(menge) AS menge
            FROM vs_lager_ausbuchung WHERE typ = 'medikament' AND verfalldatum IS NOT NULL
            GROUP BY item_id, COALESCE(charge, ''), verfalldatum
        )
        SELECT l.medikament_id, m.bezeichnung, l.charge, to_char(l.verfalldatum, 'YYYY-MM-DD'),
               l.verfalldatum - CURRENT_DATE
        FROM lieferungen l
        JOIN vs_medikament m ON m.medikament_id = l.medikament_id
        LEFT JOIN ausbuchungen a ON a.item_id = l.medikament_id AND a.charge = l.charge AND a.verfalldatum = l.verfalldatum
        WHERE l.menge > COALESCE(a.menge, 0)
        ORDER BY l.verfalldatum, m.bezeichnung, l.charge",
        [IMPFSTOFF_VERFALL_VORLAUF_TAGE]
    );
    $liste = [];
    while ($row = $db->fetch_row()) {
        $liste[] = [
            'typ' => 'medikament',
            'item_id' => (int)$row[0],
            'bezeichnung' => $row[1],
            'charge' => $row[2],
            'verfalldatum' => $row[3],
            'abgelaufen' => (int)$row[4] < 0,
            'rest_tage' => (int)$row[4],
        ];
    }
    $db->free_result();
    return $liste;
}

// 1:1 aus tools/med_zugang.php::vk() - GOT-Preisstaffel fuer Vet-Arzneimittel
// (bzw. vereinfachte Formel fuer Humanarzneimittel). $vk/$t_vk werden per
// Referenz zurueckgegeben wie im Original.
function lagerbestand_vk($ek, $hum, $anteil, &$vk, &$t_vk)
{
    if ($hum == 1) {
        $vk = ($ek * 1.03) + 8.1;
        $t_vk = $ek * $anteil * 2;
    } else {
        $t_vk = $ek * $anteil * 2;
        if ($ek <= 1.22) $vk = $ek * 1.68;
        if ($ek > 1.22 && $ek <= 1.34) $vk = $ek + 0.83;
        if ($ek > 1.35 && $ek <= 3.88) $vk = $ek * 1.62;
        if ($ek > 3.88 && $ek <= 4.22) $vk = $ek + 2.41;
        if ($ek > 4.22 && $ek <= 7.30) $vk = $ek * 1.57;
        if ($ek > 7.30 && $ek <= 8.67) $vk = $ek + 4.16;
        if ($ek > 8.67 && $ek <= 12.14) $vk = $ek * 1.48;
        if ($ek > 12.14 && $ek <= 13.55) $vk = $ek + 5.83;
        if ($ek > 13.55 && $ek <= 19.42) $vk = $ek * 1.43;
        if ($ek > 19.42 && $ek <= 22.57) $vk = $ek + 8.35;
        if ($ek > 22.58 && $ek <= 29.14) $vk = $ek * 1.37;
        if ($ek > 29.14 && $ek <= 35.94) $vk = $ek + 10.78;
        if ($ek > 35.94 && $ek <= 51.13) $vk = $ek * 1.3;
        if ($ek > 51.13 && $ek <= 127.82) $vk = 66.47 + (($ek - 51.13) * 1.25);
        if ($ek > 127.83) $vk = 66.47 + 95.85 + (($ek - 127.83) * 1.2);
    }
}

// 1:1 aus tools/med_zugang.php (a_post_ins/a_post_edit, "Preisanpassung
// des Medikamentes"): bei preisAendern='1' immer, bei '2' nur wenn der
// neue Preis hoeher als der bisherige ist (preisAendern='0' ruft diese
// Funktion gar nicht erst auf). $human wird wie im Original berechnet,
// aber NICHT an lagerbestand_vk() durchgereicht (das Original uebergibt an
// dieser Stelle fest "0" statt der eigenen $human-Variable - siehe
// med_zugang.php Zeile ~380 "vk($vso_preis, 0, ...)" - hier bewusst
// genauso uebernommen, kein Verhaltensbruch durch eine "Korrektur").
// Gibt true zurueck, wenn tatsaechlich aktualisiert wurde (false, wenn die
// Preissteigerungs-Bedingung nicht zutraf) - der Aufrufer nutzt das fuer eine
// ebenso praezise Rueckmeldung wie im Original (dort erscheint der
// "wurde angepasst"-Hinweis auch nur, wenn die Bedingung tatsaechlich griff).
function lagerbestand_apply_medikament_kaskade($db, $medikamentId, $preis, $preisAendern, $userKurz)
{
    $db->query_params(
        "SELECT epreis, memo_bilanz, t_anteil, t_verpackung FROM vs_medikament WHERE medikament_id = $1",
        [$medikamentId]
    );
    $med = $db->fetch_row();
    $db->free_result();
    if (!$med) return false;
    [$altPreis, $memoBilanz, $tAnteil, $tVerpackung] = $med;

    if (!($preis > (float)$altPreis || $preisAendern === '1')) return false;

    $tEk = $preis * (float)$tAnteil;
    $vk = null;
    $tVk = null;
    lagerbestand_vk($preis, 0, (float)$tAnteil, $vk, $tVk);
    $tVk = $tVk + (float)$tVerpackung;
    $memoZusatz = "Preisanpassung am " . date('d.m.Y') . " ($userKurz). Alter Preis: " .
        number_format((float)$altPreis, 2, ',', '') . " €, neuer Preis: " . number_format($preis, 2, ',', '') . " €";

    $db->query_params(
        "UPDATE vs_medikament SET epreis=$1, preis=$2, t_vk=$3, t_ek=$4, memo_bilanz=$5 WHERE medikament_id=$6",
        [$preis, $vk, $tVk, $tEk, $memoBilanz . $memoZusatz, $medikamentId]
    );
    $db->free_result();
    return true;
}

// 1:1 aus tools/impfung_zugang.php (a_post_ins/a_post_edit, "Aktualisierung
// des Impfstoffes"): anders als bei Medikamenten keine Preissteigerungs-
// Bedingung - bei chargeAendern='1' wird immer aktualisiert.
function lagerbestand_apply_impfung_kaskade($db, $impfungId, $charge, $verfalldatum, $preis, $userKurz)
{
    $db->query_params("SELECT charge, memo_bilanz, verfalldatum FROM vs_impfung WHERE impfung_id = $1", [$impfungId]);
    $impfung = $db->fetch_row();
    $db->free_result();
    if (!$impfung) return false;
    [$alteCharge, $memoBilanz, $altesVerfalldatum] = $impfung;

    // Verfalldatum kommt vom Frontend im ISO-Format (<input type="date">),
    // fuer die Memo-Anzeige auf dasselbe deutsche Format wie das aus der DB
    // gelesene alte Verfalldatum bringen (datestyle=german, siehe
    // vs_db_objects.php).
    $verfalldatumDisplay = $verfalldatum ? changedateformat($verfalldatum, 'yyyy-mm-dd', 'dd.mm.yyyy') : '';
    $memoZusatz = "Aktualisierung am " . date('d.m.Y') . " ($userKurz). Alte Charge: $alteCharge, neue Charge: $charge" .
        "  Altes Verfalldatum: $altesVerfalldatum, neues Verfalldatum: $verfalldatumDisplay";

    $db->query_params(
        "UPDATE vs_impfung SET charge=$1, verfalldatum=$2, epreis=$3, memo_bilanz=$4 WHERE impfung_id=$5",
        [$charge, $verfalldatum, $preis, $memoBilanz . $memoZusatz, $impfungId]
    );
    $db->free_result();
    return true;
}

try {
    $db = new vs_db();
    $db->connect();

    $perm = api_require_login($db);

    $method = $_SERVER['REQUEST_METHOD'];
    $path = explode('/', trim($_GET['action'] ?? '', '/'));
    $module = $path[0] ?? '';
    $action = $path[1] ?? 'list';
    $id = $path[2] ?? null;

    // ========== LOOKUPS ==========
    if ($module === 'lookups' && $method === 'GET') {
        // bezeichnung ist NULL bei einer zweistelligen Anzahl Altbestands-
        // Zeilen (auf der Test-DB 343 vs_medikament-Zeilen betroffen) - roh
        // durchgereicht wuerde das 'label' => null ergeben, worauf die
        // clientseitige Typeahead-Filterung (Aufruf von .toLowerCase())
        // mit einem Fatal Error abbricht. Auf leeren String abbilden.
        $db->query("SELECT medikament_id, bezeichnung, verfuegbar FROM vs_medikament WHERE bezeichnung IS NOT NULL AND btrim(bezeichnung) <> '' ORDER BY bezeichnung");
        $medikament = [];
        while ($row = $db->fetch_row()) $medikament[] = ['value' => (int)$row[0], 'label' => $row[1], 'verfuegbar' => $row[2] === '1'];
        $db->free_result();

        $db->query("SELECT impfung_id, bezeichnung, verfuegbar FROM vs_impfung WHERE bezeichnung IS NOT NULL AND btrim(bezeichnung) <> '' ORDER BY bezeichnung");
        $impfung = [];
        while ($row = $db->fetch_row()) $impfung[] = ['value' => (int)$row[0], 'label' => $row[1], 'verfuegbar' => $row[2] === '1'];
        $db->free_result();

        $db->query("SELECT name FROM vs_lieferant ORDER BY name");
        $lieferant = [];
        while ($row = $db->fetch_row()) $lieferant[] = $row[0];
        $db->free_result();

        echo json_encode(['medikament' => $medikament, 'impfung' => $impfung, 'lieferant' => $lieferant], JSON_UNESCAPED_UNICODE);

    // ========== VERFALL (Startseiten-Kachel) ==========
    } elseif ($module === 'verfall' && $method === 'GET') {
        $liste = impfstoffe_verfall_liste($db);
        if ($action === 'alle') {
            foreach ($liste as &$eintrag) {
                $eintrag['typ'] = 'impfung';
                $eintrag['item_id'] = $eintrag['impfung_id'];
            }
            unset($eintrag);
            $liste = array_merge($liste, medikamente_verfall_liste($db));
            usort($liste, fn($a, $b) => [$a['verfalldatum'], $a['bezeichnung']] <=> [$b['verfalldatum'], $b['bezeichnung']]);
        }
        echo json_encode($liste, JSON_UNESCAPED_UNICODE);

    // ========== BILANZ ==========
    } elseif ($module === 'bilanz' && $method === 'GET') {
        $typ = $_GET['typ'] ?? '';
        $itemId = $_GET['item_id'] ?? null;
        $beginn = $_GET['beginn'] ?? null;
        $ende = $_GET['ende'] ?? null;
        $t = lagerbestand_typ_map($typ);
        if (!$t) api_fail(400, 'Unbekannter Typ');
        if (!$itemId || !$beginn || !$ende) api_fail(400, 'item_id/beginn/ende sind erforderlich');

        $bewegungen = [];
        $vor = lagerbestand_berechne($db, $typ, (int)$itemId, date('Y-m-d', strtotime($beginn . ' -1 day')), 6);
        $bestandVorZeitraum = $vor ? $vor['bestand'] : 0.0;

        // Zugaenge (manuell erfasste Lieferungen)
        $db->query_params(
            "SELECT datum, menge, lieferant, {$t['zugangId']} FROM {$t['zugangTable']} WHERE {$t['zugangFk']} = $1 AND datum >= $2 AND datum <= $3",
            [$itemId, $beginn, $ende]
        );
        while ($row = $db->fetch_row()) {
            $bewegungen[] = [
                'datum' => $row[0], 'menge' => (float)$row[1],
                'bemerkung' => 'Zugang' . (($row[2] ?? '') !== '' ? " ({$row[2]})" : ''),
                'zugang_id' => (int)$row[3],
            ];
        }
        $db->free_result();

        // Abgaenge (aus Leistungen dieser Behandlung, ueber das
        // zweckentfremdete "faktor"-Feld als Katalog-id - siehe
        // position_functions.php insert_medikament()/insert_impfung()).
        // Bei Medikamenten zusaetzlich Teilpackungs-Umrechnung (t_anteil).
        $tAnteil = 1.0;
        if ($t['hatTeilpackung']) {
            $db->query_params("SELECT t_anteil FROM {$t['katalogTable']} WHERE {$t['katalogId']} = $1", [$itemId]);
            $katRow = $db->fetch_row();
            $db->free_result();
            $tAnteil = $katRow && $katRow[0] !== null ? (float)$katRow[0] : 1.0;
        }

        $cols = $t['hatTeilpackung']
            ? "b.datum, p.menge, p.ziffer, bes.name, bes.vorname, bes.wohnort, pat.name"
            : "b.datum, p.menge, bes.name, bes.vorname, bes.wohnort, pat.name";
        // p.typ-Filter noetig, weil medikament_id und impfung_id unabhaengige
        // Sequenzen sind, die sich im zweckentfremdeten faktor-Feld
        // ueberschneiden koennen - ohne den Filter wuerden bei numerisch
        // uebereinstimmender id faelschlich Positionen des jeweils anderen
        // Katalogs mitgezaehlt (wie im Original tools/impfung_bilanz.php,
        // das "and p.typ='I'" filterte - tools/med_bilanz.php filterte nie
        // nach typ, siehe Kopfkommentar).
        $typParams = [];
        $typPlaceholders = [];
        $n = 3;
        foreach ($t['posTypen'] as $pt) {
            $typParams[] = $pt;
            $typPlaceholders[] = '$' . (++$n);
        }
        $db->query_params(
            "SELECT $cols FROM vs_behposition p " .
            "JOIN vs_behandlung b ON p.behandlung_id = b.behandlung_id " .
            "JOIN vs_patient pat ON b.patient_id = pat.patient_id " .
            "JOIN vs_besitzer bes ON pat.besitzer_id = bes.besitzer_id " .
            "WHERE p.faktor = $1 AND b.datum >= $2 AND b.datum <= $3 " .
            "AND p.typ IN (" . implode(',', $typPlaceholders) . ")",
            array_merge([$itemId, $beginn, $ende], $typParams)
        );
        while ($row = $db->fetch_row()) {
            if ($t['hatTeilpackung']) {
                [$datum, $menge, $ziffer, $besName, $besVorname, $besWohnort, $patName] = $row;
                $istTp = $ziffer === '1';
                $mengeAbgang = $istTp ? ((float)$menge * $tAnteil) : (float)$menge;
                $art = $istTp ? 'TP' : 'OP';
            } else {
                [$datum, $menge, $besName, $besVorname, $besWohnort, $patName] = $row;
                $mengeAbgang = (float)$menge;
                $art = '';
            }
            $bewegungen[] = [
                'datum' => $datum, 'menge' => -$mengeAbgang,
                'bemerkung' => trim("Abgabe $art") . " – $patName, Bes. $besVorname $besName, $besWohnort",
            ];
        }
        $db->free_result();

        // Ausbuchungen, Gegenbuchungen und Bestandskorrekturen bleiben im Journal getrennt.
        $korrigierteZugaenge = [];
        $db->query("SELECT to_regclass('vs_lager_ausbuchung') IS NOT NULL");
        $ausbuchungRow = $db->fetch_row();
        $ausbuchungTableVorhanden = $ausbuchungRow && ($ausbuchungRow[0] === true || $ausbuchungRow[0] === 't');
        $db->free_result();
        if ($ausbuchungTableVorhanden) {
            // Ältere Datenbanken können die Bilanz auch vor der neuen Migration weiterhin lesen.
            $db->query_params(
                "SELECT a.datum, a.menge, a.grund, a.memo, a.lager_ausbuchung_id,
                        COALESCE(to_jsonb(a)->>'korrektur_zugang_id', to_jsonb(ursprung)->>'korrektur_zugang_id'), a.gegenbuchung_fuer
                 FROM vs_lager_ausbuchung a
                 LEFT JOIN vs_lager_ausbuchung ursprung ON ursprung.lager_ausbuchung_id = a.gegenbuchung_fuer
                 WHERE a.typ = $1 AND a.item_id = $2 AND a.datum >= $3 AND a.datum <= $4
                 ORDER BY a.datum, a.lager_ausbuchung_id",
                [$typ, $itemId, $beginn, $ende]
            );
            while ($row = $db->fetch_row()) {
                [$datum, $menge, $grund, $memo, $ausbuchungId, $zugangId, $gegenbuchungFuer] = $row;
                $istBestandskorrektur = $zugangId !== null;
                if ($istBestandskorrektur && $gegenbuchungFuer === null) {
                    $korrigierteZugaenge[(int)$zugangId] = true;
                }
                $bemerkung = $istBestandskorrektur || $gegenbuchungFuer !== null ? $grund : "Ausbuchung – {$grund}";
                if (trim((string)$memo) !== '') $bemerkung .= " – " . trim((string)$memo);
                $bewegungen[] = [
                    'datum' => $datum,
                    'menge' => -(float)$menge,
                    'bemerkung' => $bemerkung,
                    'ausbuchung_id' => (int)$ausbuchungId,
                    'bestandskorrektur' => $istBestandskorrektur,
                    'zugang_id' => $istBestandskorrektur && $gegenbuchungFuer === null ? (int)$zugangId : null,
                ];
            }
            $db->free_result();
        }

        // Bei gleichem Datum die Korrektur direkt vor dem zugehörigen Zugang ausweisen.
        $sortierschluessel = static function (array $bewegung) use ($korrigierteZugaenge): array {
            $zugang = $bewegung['zugang_id'] ?? 0;
            $paar = isset($korrigierteZugaenge[$zugang]);
            return [strtotime($bewegung['datum']), $paar, $paar ? $zugang : 0, !isset($bewegung['ausbuchung_id']) && $paar];
        };
        usort($bewegungen, fn($a, $b) => $sortierschluessel($a) <=> $sortierschluessel($b));
        $bestand = (float)$bestandVorZeitraum;
        $zugangSumme = $abgangSumme = $korrekturSumme = 0.0;
        foreach ($bewegungen as &$m) {
            $menge = $m['menge'];
            $bestand += $menge;
            $m['bestand'] = round($bestand, 2);
            if (!empty($m['bestandskorrektur'])) {
                $korrekturSumme += $menge;
                $m['menge'] = round($menge, 6);
            } else {
                $m['menge'] = round($menge, 2);
                $zugangSumme += max(0, $m['menge']);
                $abgangSumme += max(0, -$m['menge']);
            }
        }
        unset($m);

        echo json_encode([
            'bewegungen' => $bewegungen,
            'zugang_summe' => round($zugangSumme, 2),
            'abgang_summe' => round($abgangSumme, 2),
            'bestandskorrektur_summe' => round($korrekturSumme, 6),
            'bestand' => round($bestand, 2),
            'bestand_vor_zeitraum' => round($bestandVorZeitraum, 2),
        ], JSON_UNESCAPED_UNICODE);

    // ========== AUSBUCHUNG ==========
    } elseif ($module === 'ausbuchung' || $module === 'abgang') {
        if ($method === 'GET' && $action === 'list') {
            $typ = $_GET['typ'] ?? '';
            $itemId = $_GET['item_id'] ?? null;
            if (!lagerbestand_typ_map($typ)) api_fail(400, 'Unbekannter Typ');
            if (!$itemId) api_fail(400, 'item_id ist erforderlich');
            $db->query_params(
                "SELECT a.lager_ausbuchung_id, a.datum, a.menge, a.grund, a.memo, a.u_kurz, a.angelegt_am,
                        a.charge, a.verfalldatum, a.gegenbuchung_fuer, g.lager_ausbuchung_id AS gegenbuchung_id
                 FROM vs_lager_ausbuchung a
                 LEFT JOIN vs_lager_ausbuchung g ON g.gegenbuchung_fuer = a.lager_ausbuchung_id
                 WHERE a.typ = $1 AND a.item_id = $2
                 ORDER BY a.datum DESC, a.lager_ausbuchung_id DESC",
                [$typ, (int)$itemId]
            );
            $result = [];
            while ($row = $db->fetch_array()) {
                $result[] = [
                    'id' => (int)$row['lager_ausbuchung_id'],
                    'datum' => $row['datum'],
                    'menge' => (float)$row['menge'],
                    'grund' => $row['grund'],
                    'memo' => $row['memo'] ?? '',
                    'user_kurz' => $row['u_kurz'] ?? '',
                    'angelegt_am' => $row['angelegt_am'],
                    'charge' => $row['charge'],
                    'verfalldatum' => $row['verfalldatum'],
                    'gegenbuchung_fuer' => $row['gegenbuchung_fuer'] !== null ? (int)$row['gegenbuchung_fuer'] : null,
                    'gegenbuchung_id' => $row['gegenbuchung_id'] !== null ? (int)$row['gegenbuchung_id'] : null,
                ];
            }
            $db->free_result();
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'POST' && $action === 'create') {
            if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Ausbuchen');
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            $typ = $data['typ'] ?? '';
            $itemId = (int)($data['item_id'] ?? 0);
            $datum = $data['datum'] ?? '';
            $datum = $datum === '' ? date('Y-m-d') : $datum;
            $menge = is_numeric($data['menge'] ?? null) ? (float)$data['menge'] : 0;
            $grund = trim((string)($data['grund'] ?? ''));
            $grundAliases = [
                'nichtverkauf' => 'Nichtverkauf',
                'Nichtverkauf' => 'Nichtverkauf',
                'verfallen' => 'verfallen',
                'beschaedigt' => 'beschädigt',
                'beschädigt' => 'beschädigt',
                'historische_altlast' => 'historische Altlast',
                'historische Altlast' => 'historische Altlast',
            ];
            $grund = $grundAliases[$grund] ?? $grund;
            $memo = trim((string)($data['memo'] ?? ''));
            $charge = $data['charge'] ?? '';
            $verfalldatum = $data['verfalldatum'] ?? '';
            $t = is_string($typ) ? lagerbestand_typ_map($typ) : null;
            if (!$t) api_fail(400, 'Unbekannter Typ');
            if ($itemId <= 0) api_fail(422, 'Bitte einen Lagerartikel wählen.');
            if (!lagerbestand_gueltiges_datum($datum)) api_fail(422, 'Ungültiges Buchungsdatum');
            if ($datum > date('Y-m-d')) api_fail(422, 'Ausbuchungen in der Zukunft sind nicht möglich.');
            if ($verfalldatum !== '' && !lagerbestand_gueltiges_datum($verfalldatum)) {
                api_fail(422, 'Ungültiges Verfalldatum');
            }
            if (!is_string($charge) || mb_strlen($charge) > 100 || mb_strlen($memo) > 500) {
                api_fail(422, 'Charge oder Memo ist zu lang oder ungültig.');
            }
            $charge = trim($charge);
            if (!is_finite($menge) || $menge < 0.001 || $menge > 999999999.999
                    || abs($menge - round($menge, 3)) > 0.0000001) {
                api_fail(422, 'Bitte eine positive Ausbuchungsmenge mit höchstens drei Nachkommastellen eingeben.');
            }
            if (!in_array($grund, lagerbestand_ausbuchung_gruende(), true)) {
                api_fail(422, 'Ungültiger Ausbuchungsgrund');
            }

            $db->query("BEGIN");
            $db->query_params(
                "SELECT 1 FROM {$t['katalogTable']} WHERE {$t['katalogId']} = $1 FOR UPDATE",
                [$itemId]
            );
            if (!$db->fetch_row()) {
                $db->free_result();
                $db->query("ROLLBACK");
                api_fail(404, 'Ausgewählter Lagerartikel wurde nicht gefunden');
            }
            $db->free_result();

            $bestandVorher = lagerbestand_berechne($db, $typ, $itemId, null, 6);
            $bestandVorherWert = $bestandVorher ? (float)$bestandVorher['bestand'] : 0.0;
            if ($menge > $bestandVorherWert + 0.000001) {
                $db->query("ROLLBACK");
                if ($bestandVorherWert <= 0) {
                    $bestandAnzeige = rtrim(rtrim(number_format($bestandVorherWert, 6, ',', '.'), '0'), ',');
                    api_fail(422, "Der berechnete Bestand beträgt $bestandAnzeige. Ausbuchen ist nur bei positivem Bestand möglich.");
                }
                api_fail(422, 'Die Ausbuchungsmenge darf den Bestand nicht überschreiten');
            }

            $amBuchungstag = lagerbestand_berechne($db, $typ, $itemId, $datum, 6);
            if ($menge > $amBuchungstag['bestand'] + 0.000001) {
                $db->query("ROLLBACK");
                api_fail(422, 'Am Buchungstag reicht der Bestand für diese Menge nicht aus.');
            }

            $db->query_params(
                "INSERT INTO vs_lager_ausbuchung " .
                "(typ, item_id, datum, menge, grund, memo, u_kurz, user_id, charge, verfalldatum) " .
                "VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9,$10) " .
                "RETURNING lager_ausbuchung_id",
                [$typ, $itemId, $datum, $menge, $grund, $memo, $perm['kurz'], $perm['user_id'],
                    $charge !== '' ? $charge : null, $verfalldatum !== '' ? $verfalldatum : null]
            );
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row) {
                $db->query("ROLLBACK");
                api_fail(500, 'Abgangsbuchung konnte nicht erstellt werden');
            }
            $ausbuchungId = (int)$row[0];

            $bestandNachher = lagerbestand_berechne($db, $typ, $itemId, null, 6);
            $bestandNachherWert = $bestandNachher ? (float)$bestandNachher['bestand'] : 0.0;
            $vollstaendigAusgebucht = $bestandNachherWert <= 0.000001;
            $db->query("COMMIT");

            http_response_code(201);
            echo json_encode([
                'id' => $ausbuchungId,
                'success' => true,
                'datum' => $datum,
                'menge' => round($menge, 3),
                'grund' => $grund,
                'memo' => $memo,
                'bestand_vorher' => round($bestandVorherWert, 3),
                'bestand_nachher' => round(max(0.0, $bestandNachherWert), 3),
                'vollstaendig_ausgebucht' => $vollstaendigAusgebucht,
                'verfuegbarkeit_nein' => false,
            ], JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'POST' && $action === 'rueckgaengig' && $id) {
            if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung für Gegenbuchungen');
            // Der eindeutige Bezug schützt auch bei gleichzeitigem Rückgängig vor doppelter Gutschrift.
            $db->query_params(
                "INSERT INTO vs_lager_ausbuchung
                    (typ, item_id, datum, menge, grund, u_kurz, user_id, charge, verfalldatum, gegenbuchung_fuer)
                 SELECT typ, item_id, GREATEST(CURRENT_DATE, datum), -menge, 'Gegenbuchung zu #' || lager_ausbuchung_id,
                        $2, $3, charge, verfalldatum, lager_ausbuchung_id
                 FROM vs_lager_ausbuchung a
                 WHERE lager_ausbuchung_id = $1 AND gegenbuchung_fuer IS NULL
                   AND (menge > 0 OR to_jsonb(a)->>'korrektur_zugang_id' IS NOT NULL)
                 ON CONFLICT (gegenbuchung_fuer) DO NOTHING
                 RETURNING lager_ausbuchung_id",
                [(int)$id, $perm['kurz'], $perm['user_id']]
            );
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row) api_fail(409, 'Die Ausbuchung wurde bereits korrigiert oder kann nicht rückgängig gemacht werden.');
            http_response_code(201);
            echo json_encode(['success' => true, 'id' => (int)$row[0]]);
        } else {
            api_fail(400, 'Ungültige Anfrage');
        }

    // ========== ZUGANG (manuelle Lieferungserfassung) ==========
    } elseif ($module === 'zugang') {
        if ($method === 'GET' && $action === 'list') {
            $typ = $_GET['typ'] ?? '';
            $itemId = $_GET['item_id'] ?? null;
            $t = lagerbestand_typ_map($typ);
            if (!$t) api_fail(400, 'Unbekannter Typ');
            if (!$itemId) api_fail(400, 'item_id ist erforderlich');

            $db->query_params(
                "SELECT {$t['zugangId']}, datum, menge, lieferant, memo, charge, to_char(verfalldatum, 'YYYY-MM-DD') AS verfalldatum, preis FROM {$t['zugangTable']} " .
                "WHERE {$t['zugangFk']} = $1 ORDER BY datum DESC, {$t['zugangId']} DESC",
                [$itemId]
            );
            $result = [];
            while ($row = $db->fetch_array()) {
                $item = ['id' => (int)$row[$t['zugangId']], 'datum' => $row['datum'], 'menge' => (float)$row['menge'], 'lieferant' => $row['lieferant'] ?? '', 'memo' => $row['memo'] ?? ''];
                $item['charge'] = $row['charge'] ?? '';
                $item['verfalldatum'] = $row['verfalldatum'] ?? '';
                $item['preis'] = (float)($row['preis'] ?? 0);
                $result[] = $item;
            }
            $db->free_result();
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'POST' && $action === 'create') {
            if (!$perm['can_insert']) api_fail(403, 'Keine Berechtigung zum Anlegen');
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            $typ = $data['typ'] ?? '';
            $t = lagerbestand_typ_map($typ);
            if (!$t) api_fail(400, 'Unbekannter Typ');
            $itemId = $data['item_id'] ?? null;
            $datum = $data['datum'] ?? null;
            $menge = $data['menge'] ?? null;
            if (!$itemId || !$datum || $menge === null || $menge === '') {
                api_fail(422, 'item_id/datum/menge sind erforderlich');
            }
            $menge = (float)$menge;
            if (!is_finite($menge) || $menge <= 0) api_fail(422, 'Die Menge muss größer als 0 sein');
            $lieferant = $data['lieferant'] ?? '';
            $memo = $data['memo'] ?? '';
            $preis = (float)($data['preis'] ?? 0);

            $charge = $data['charge'] ?? '';
            $verfalldatum = $data['verfalldatum'] ?? '';
            if ($typ === 'medikament' && $verfalldatum !== '' && !lagerbestand_gueltiges_datum($verfalldatum)) {
                api_fail(422, 'Ungültiges Verfalldatum');
            }
            if (!is_string($charge) || mb_strlen($charge) > ($typ === 'medikament' ? 100 : 20)) {
                api_fail(422, 'Ungültige Charge');
            }
            $charge = trim($charge);
            $verfalldatum = $verfalldatum !== '' ? $verfalldatum : null;
            $db->query("BEGIN");
            // Derselbe Artikel-Lock wie bei Ausbuchung und Behandlungsabgabe.
            $db->query_params(
                "SELECT 1 FROM {$t['katalogTable']} WHERE {$t['katalogId']} = $1 FOR UPDATE",
                [$itemId]
            );
            $artikel = $db->fetch_row();
            $db->free_result();
            if (!$artikel) {
                $db->query("ROLLBACK");
                api_fail(404, 'Ausgewählter Lagerartikel wurde nicht gefunden');
            }
            $korrekturMenge = 0.0;
            if (($data['minusbestand_nullsetzen'] ?? false) === true) {
                $vorLieferung = lagerbestand_berechne($db, $typ, $itemId, $datum, 6);
                $korrekturMenge = max(0.0, -$vorLieferung['bestand']);
                if ($korrekturMenge > 0) {
                    $db->query("SELECT 1 FROM pg_attribute WHERE attrelid = to_regclass('vs_lager_ausbuchung')
                                AND attname = 'korrektur_zugang_id' AND NOT attisdropped");
                    $spalte = $db->fetch_row();
                    $db->free_result();
                    if (!$spalte) {
                        $db->query("ROLLBACK");
                        api_fail(409, 'Bitte zuerst die Migration 2026-12-20_lager_minusbestand_korrektur.sql anwenden.');
                    }
                }
            }

            $db->query_params(
                "INSERT INTO {$t['zugangTable']} ({$t['zugangFk']}, datum, menge, lieferant, memo, charge, verfalldatum, preis, user_id)
                 VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9) RETURNING {$t['zugangId']}",
                [$itemId, $datum, $menge, $lieferant, $memo, $charge, $verfalldatum, $preis, $perm['user_id']]
            );
            $row = $db->fetch_row();
            $db->free_result();
            if (!$row) {
                $db->query("ROLLBACK");
                api_fail(500, 'Lieferung konnte nicht angelegt werden.');
            }
            $newId = (int)$row[0];
            $korrekturId = null;
            if ($korrekturMenge > 0) {
                // In der bestehenden Bewegungstabelle entspricht ein negativer Abgang einem Zugang.
                $db->query_params(
                    "INSERT INTO vs_lager_ausbuchung
                        (typ, item_id, datum, menge, grund, memo, u_kurz, user_id, korrektur_zugang_id)
                     VALUES ($1,$2,$3,$4,'Bestandskorrektur auf 0',$5,$6,$7,$8)
                     RETURNING lager_ausbuchung_id",
                    [$typ, $itemId, $datum, -$korrekturMenge, "Vor Lieferung #$newId", $perm['kurz'], $perm['user_id'], $newId]
                );
                $korrektur = $db->fetch_row();
                $db->free_result();
                if (!$korrektur) {
                    $db->query("ROLLBACK");
                    api_fail(500, 'Die Bestandskorrektur konnte nicht gebucht werden. Die Lieferung wurde verworfen.');
                }
                $korrekturId = (int)$korrektur[0];
            }

            // Optionale Preis-/Chargenpflege des Katalogeintrags - siehe
            // lagerbestand_apply_medikament_kaskade()/
            // _impfung_kaskade() oben.
            $kaskadeHinweis = null;
            if ($typ === 'medikament' && ($data['preis_aendern'] ?? '2') !== '0') {
                if (lagerbestand_apply_medikament_kaskade($db, $itemId, $preis, (string)($data['preis_aendern'] ?? '2'), $perm['kurz'])) {
                    $kaskadeHinweis = 'Medikamentenpreis wurde angepasst';
                }
            } elseif ($typ === 'impfung' && ($data['charge_aendern'] ?? '1') !== '0') {
                if (lagerbestand_apply_impfung_kaskade($db, $itemId, $charge, $verfalldatum, $preis, $perm['kurz'])) {
                    $kaskadeHinweis = 'Charge/Verfalldatum/Einkaufspreis wurden aktualisiert';
                }
            }
            $db->query("COMMIT");
            if (!$db->result || pg_result_status($db->result, PGSQL_STATUS_STRING) !== 'COMMIT') {
                api_fail(500, 'Die Lieferung konnte nicht gespeichert werden.');
            }
            $db->free_result();

            http_response_code(201);
            echo json_encode([
                'id' => $newId, 'success' => true, 'kaskade_hinweis' => $kaskadeHinweis,
                'bestandskorrektur_id' => $korrekturId,
                'bestandskorrektur_menge' => $korrekturMenge,
            ]);
        } elseif ($method === 'PUT' && $action === 'update' && $id) {
            // 1:1 aus tools/med_zugang.php/impfung_zugang.php (a_post_edit):
            // bestehenden Zugang aendern statt loeschen+neu anlegen (erhaelt
            // die Datensatz-Identity) - inkl. optionaler Preis-/
            // Chargenkaskade wie bei create.
            if (!$perm['can_edit']) api_fail(403, 'Keine Berechtigung zum Ändern');
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
            $typ = $data['typ'] ?? '';
            $t = lagerbestand_typ_map($typ);
            if (!$t) api_fail(400, 'Unbekannter Typ');
            $itemId = $data['item_id'] ?? null;
            $datum = $data['datum'] ?? null;
            $menge = $data['menge'] ?? null;
            if (!$itemId || !$datum || $menge === null || $menge === '') {
                api_fail(422, 'item_id/datum/menge sind erforderlich');
            }
            $menge = (float)$menge;
            if (!is_finite($menge) || $menge <= 0) api_fail(422, 'Die Menge muss größer als 0 sein');
            $lieferant = $data['lieferant'] ?? '';
            $memo = $data['memo'] ?? '';
            $preis = (float)($data['preis'] ?? 0);

            $charge = $data['charge'] ?? '';
            $verfalldatum = $data['verfalldatum'] ?? '';
            if ($typ === 'medikament' && $verfalldatum !== '' && !lagerbestand_gueltiges_datum($verfalldatum)) {
                api_fail(422, 'Ungültiges Verfalldatum');
            }
            if (!is_string($charge) || mb_strlen($charge) > ($typ === 'medikament' ? 100 : 20)) {
                api_fail(422, 'Ungültige Charge');
            }
            $charge = trim($charge);
            $verfalldatum = $verfalldatum !== '' ? $verfalldatum : null;
            $db->query("BEGIN");
            $db->query_params(
                "UPDATE {$t['zugangTable']} SET {$t['zugangFk']}=$1, datum=$2, menge=$3, lieferant=$4, memo=$5,
                        charge=$6, verfalldatum=$7, preis=$8 WHERE {$t['zugangId']}=$9",
                [$itemId, $datum, $menge, $lieferant, $memo, $charge, $verfalldatum, $preis, $id]
            );
            if ($db->result === false) api_fail(422, 'Zugang konnte nicht geändert werden.');
            $db->free_result();

            // Optionale Preis-/Chargenpflege des Katalogeintrags - siehe
            // lagerbestand_apply_medikament_kaskade()/
            // _impfung_kaskade() oben.
            $kaskadeHinweis = null;
            if ($typ === 'medikament' && ($data['preis_aendern'] ?? '2') !== '0') {
                if (lagerbestand_apply_medikament_kaskade($db, $itemId, $preis, (string)($data['preis_aendern'] ?? '2'), $perm['kurz'])) {
                    $kaskadeHinweis = 'Medikamentenpreis wurde angepasst';
                }
            } elseif ($typ === 'impfung' && ($data['charge_aendern'] ?? '1') !== '0') {
                if (lagerbestand_apply_impfung_kaskade($db, $itemId, $charge, $verfalldatum, $preis, $perm['kurz'])) {
                    $kaskadeHinweis = 'Charge/Verfalldatum/Einkaufspreis wurden aktualisiert';
                }
            }
            $db->query("COMMIT");

            echo json_encode(['id' => (int)$id, 'success' => true, 'kaskade_hinweis' => $kaskadeHinweis]);
        } elseif ($method === 'DELETE' && $action === 'delete' && $id) {
            if (!$perm['can_delete']) api_fail(403, 'Keine Berechtigung zum Löschen');
            $typ = $_GET['typ'] ?? '';
            $t = lagerbestand_typ_map($typ);
            if (!$t) api_fail(400, 'Unbekannter Typ');

            $db->query_params("DELETE FROM {$t['zugangTable']} WHERE {$t['zugangId']} = $1", [$id]);
            $db->free_result();
            echo json_encode(['success' => true, 'id' => (int)$id]);
        } else {
            api_fail(400, 'Ungültige Anfrage');
        }
    } else {
        api_fail(400, 'Unbekannte Ressource');
    }

    $db->close();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
