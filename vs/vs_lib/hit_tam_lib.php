<?php
/*
 *      hit_tam_lib.php
 *      HI-Tier TAM (Antibiotika-Meldung nach TAMG, Entitaet TAM_XABAW):
 *      Fachlogik und REST-Zugriff fuer kartei/tamg-meldungen-api.php.
 *      Bewusst ohne DB-Zugriff und ohne Ausgabe - nur Rechnen, Zusammenbauen
 *      und der eigentliche HTTP-Aufruf.
 *
 *      Quellen (Stand 2026-10-01):
 *        https://www4.hi-tier.de/Entwicklung/Konzept/Sonstiges/TAM002.htm
 *        https://www.hi-tier.de/HitTest3/swagger  (REST v3, /api/hit/{entity})
 *        /api/datadict/Codes/TAMB_FORM, TAMA_AME, TAMX_ABAW (Codesets)
 */

const HIT_TAM_BASE_URLS = [
    'prod' => 'https://www.hi-tier.de/HitCom3',
    'test' => 'https://www.hi-tier.de/HitTest3',
];

const HIT_TAM_KATALOG_URL = 'https://www4.hi-tier.de/Entwicklung/Dateibereich/TAM_ARZNX.CSV';

// Codeset TAMA_AME (Masseinheit) - 0 "ohne Einheit" und 30 "Stern" sind als
// Meldeeinheit nicht sinnvoll und deshalb nicht waehlbar.
const HIT_TAM_EINHEITEN = [
    10 => 'mg',
    11 => 'g',
    12 => 'kg',
    20 => 'ml',
    21 => 'l',
    31 => 'Stück',
    32 => 'Impfdosis',
];

// Codeset TAMB_FORM (Nutzungsart), soweit fuer die Tierarzt-Meldung relevant.
const HIT_TAM_FORMEN = [
    111 => 'Hunde',
    112 => 'Katzen',
    121 => 'Schafe',
    122 => 'Ziegen',
    123 => 'Pferde',
    124 => 'Kaninchen (Mast)',
    131 => 'Gänse',
    132 => 'Enten',
    141 => 'Regenbogenforelle',
    142 => 'Karpfen',
    143 => 'Atlantischer Lachs',
    144 => 'Wolfsbarsch',
    145 => 'Goldbrasse',
];

// Spalten der TAM_ARZNX.CSV, die je Tierart die Zulassung anzeigen.
const HIT_TAM_CSV_TIERARTEN = [
    'TAMA_RIND' => 'Rind', 'TAMA_SCHW' => 'Schwein', 'TAMA_HUHN' => 'Huhn', 'TAMA_PUTE' => 'Pute',
    'TAMA_HUND' => 'Hund', 'TAMA_KATZE' => 'Katze', 'TAMA_HUMAN' => 'Human', 'TAMA_SCHAF' => 'Schaf',
    'TAMA_ZIEGE' => 'Ziege', 'TAMA_PFERD' => 'Pferd', 'TAMA_HASE' => 'Kaninchen', 'TAMA_GEFL' => 'Geflügel',
    'TAMA_FISCH' => 'Fisch',
];

// Kalenderhalbjahr im HIT-Format: zweistelliges Jahr + 1|2 (z.B. 2026-03-15
// -> 261). $isoDate = 'YYYY-MM-DD'.
function hit_tam_periode($isoDate)
{
    $jahr = (int)substr($isoDate, 2, 2);
    $monat = (int)substr($isoDate, 5, 2);
    return $jahr * 10 + ($monat <= 6 ? 1 : 2);
}

// TAMG-Stufe zur Nutzungsart: 1 = Rind/Schwein/Huhn/Pute (Halter-bezogen,
// braucht die Betriebsnummer des Halters), 2 = Pferd/Schaf/Ziege/Kaninchen/
// sonst. Gefluegel/Fische, 3 = Hund/Katze, 0 = nicht meldefaehig.
function hit_tam_stufe($form)
{
    $form = (int)$form;
    if ($form === 111 || $form === 112) return 3;
    if ($form >= 121 && $form <= 145) return 2;
    if ($form >= 11 && $form <= 82) return 1;
    return 0;
}

// Stufe 2 ist seit 01.01.2026 mitteilungspflichtig. Stufe 3 (Hund/Katze) war
// es 2025, ist es seit der TAMG-Aenderung zum 01.01.2026 aber erst wieder
// fuer Daten ab 2029 (erste Meldung bis 14.01.2030).
function hit_tam_meldepflichtig($form, $isoDate)
{
    $stufe = hit_tam_stufe($form);
    if ($stufe === 2) return $isoDate >= '2026-01-01';
    if ($stufe === 3) return $isoDate >= '2029-01-01';
    return false;
}

// Menge in der Meldeeinheit. vs_behposition.menge zaehlt bei ziffer='1'
// Teilpackungs-Einheiten (z.B. Tabletten, ml), sonst ganze Packungen - die
// werden ueber vs_medikament.op_menge_tp erst in Teilpackungen umgerechnet.
function hit_tam_menge($menge, $istTeilpackung, $opMengeTp, $mengeJeTp)
{
    $tp = (float)$menge;
    if (!$istTeilpackung) {
        $tp *= max(1, (int)$opMengeTp);
    }
    return round($tp * (float)$mengeJeTp, 3);
}

// $p: bnr, datum (ISO), typ ('M' angewendet / 'A' abgegeben), znr, enr, pid,
// form, lfnr, menge, einheit, behat (optional). Nur Stufe 2/3 - dort bleibt
// die Halter-Betriebsnummer 0 und der Tierarzt ist der Urheber selbst.
function hit_tam_build_payload($p)
{
    [$j, $m, $t] = explode('-', $p['datum']);
    $payload = [
        'BNR15' => $p['bnr'],
        'BNR15_HA' => '0',
        'BNR15_TA' => $p['bnr'],
        'TAM_PERIOD' => (string)hit_tam_periode($p['datum']),
        'TAMX_AWDAT' => "$t.$m.$j",
        'TAMA_ZNR' => $p['znr'],
        'TAMA_PID' => (string)$p['pid'],
        'TAMB_FORM' => (string)$p['form'],
        'TAMX_LFNR' => (string)$p['lfnr'],
        'TAMX_ABAW' => $p['typ'] === 'A' ? '1' : '2',
        'TAMX_TIANZ' => '1',
        'TAMX_AWMEN' => (float)$p['menge'],
        'TAMX_AW_ME' => (string)$p['einheit'],
    ];
    if (!empty($p['enr'])) {
        $payload['TAMA_ENR'] = (string)$p['enr'];
    }
    if (!empty($p['behat'])) {
        $payload['TAMX_BEHAT'] = (string)(int)$p['behat'];
    }
    return $payload;
}

// Schluesselfelder einer gemeldeten Zeile - das, was ein Storno braucht.
function hit_tam_storno_payload($payload)
{
    $keys = ['BNR15', 'BNR15_HA', 'TAM_PERIOD', 'TAMX_AWDAT', 'TAMA_ZNR', 'TAMB_FORM', 'TAMX_LFNR'];
    return array_intersect_key($payload, array_flip($keys));
}

// $cfg: base, bnr, pin. Anmeldung per Basic-Auth, damit die PIN nicht im
// Query-String (und damit in Proxy-/Server-Logs) landet.
function hit_tam_request($cfg, $method, $pfad, $query = [], $body = null)
{
    $url = rtrim($cfg['base'], '/') . '/api/hit/' . $pfad;
    if (!empty($query)) {
        $url .= '?' . http_build_query($query);
    }
    $ch = curl_init($url);
    $headers = ['Accept: application/json'];
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_USERPWD => $cfg['bnr'] . ':' . $cfg['pin'],
    ]);
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $raw = curl_exec($ch);
    $fehler = $raw === false ? curl_error($ch) : null;
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

    $json = $raw === false ? null : json_decode($raw, true);
    return ['http' => $http, 'raw' => $raw === false ? '' : $raw, 'json' => is_array($json) ? $json : null, 'fehler' => $fehler];
}

// HIT kennzeichnet jede Antwortzeile mit einer Schwere: 0 Erfolg, 1 Hinweis,
// 2 Nachfrage (Satz wurde NICHT gespeichert, bis die Nachfrage bestaetigt
// wird), 3 Fehler, 4 Abbruch. Gespeichert ist also nur bei Schwere <= 1.
function hit_tam_auswerten($res)
{
    if ($res['fehler'] !== null) {
        return ['ok' => false, 'schwere' => 4, 'nachfrage' => false, 'texte' => ['HI-Tier nicht erreichbar: ' . $res['fehler']], 'guid' => null];
    }
    $json = $res['json'];
    if ($json === null) {
        $kurz = trim(mb_substr(strip_tags($res['raw']), 0, 200));
        return ['ok' => false, 'schwere' => 4, 'nachfrage' => false, 'texte' => ["Unerwartete Antwort von HI-Tier (HTTP {$res['http']})" . ($kurz !== '' ? ": $kurz" : '')], 'guid' => null];
    }

    // HIT antwortet in zwei Formen: Abfragen (GET) mit statistik.maxschwere
    // + anmeldung[]/antworten[] {text, schwere, plausi}, Meldungen und
    // Stornos (POST/DELETE) mit MaxSchwere + Fehlerliste[] {Message, Schwere,
    // Plausinummer, BetroffeneSpalten}. Passt keine von beiden, gilt die
    // Antwort als Fehler - niemals als "gespeichert".
    $zeilen = [];
    foreach (['anmeldung', 'antworten', 'Fehlerliste'] as $liste) {
        if (is_array($json[$liste] ?? null)) $zeilen = array_merge($zeilen, $json[$liste]);
    }
    $gesamt = $json['MaxSchwere'] ?? $json['statistik']['maxschwere'] ?? null;
    if ($gesamt === null && empty($zeilen)) {
        $kurz = (string)($json['Message'] ?? $json['message'] ?? mb_substr($res['raw'], 0, 200));
        return ['ok' => false, 'schwere' => 4, 'nachfrage' => false, 'texte' => ["Unerwartete Antwort von HI-Tier (HTTP {$res['http']}): $kurz"], 'guid' => null];
    }

    $schwere = (int)$gesamt;
    $guid = null;
    $bewertet = [];
    foreach ($zeilen as $z) {
        if (!is_array($z)) continue;
        $s = (int)($z['Schwere'] ?? $z['schwere'] ?? 0);
        $text = trim((string)($z['Message'] ?? $z['text'] ?? ''));
        $plausi = $z['Plausinummer'] ?? $z['plausi'] ?? null;
        $schwere = max($schwere, $s);
        $bewertet[] = [$s, $text . ($plausi !== null ? " (Plausi $plausi)" : '')];
        // Die vergebene GUID steht nur im Hinweistext zur Spalte GUID.
        if (in_array('GUID', (array)($z['BetroffeneSpalten'] ?? []), true) && preg_match('/Wert=([0-9a-fA-F-]{36})/', $text, $m)) {
            $guid = $m[1];
        }
    }
    if ($res['http'] >= 400) {
        $schwere = max($schwere, 3);
    }

    // Bei Erfolg schickt HIT ein Dutzend Hinweise der Schwere 1 (automatisch
    // ergaenzte Felder, Abmeldung) - die interessieren niemanden. Gezeigt
    // wird nur, was die Meldung aufgehalten hat.
    $texte = [];
    if ($schwere >= 2) {
        foreach ($bewertet as [$s, $text]) {
            if ($s >= 2) $texte[] = $text;
        }
        if (empty($texte)) $texte[] = "HI-Tier meldet Schwere $schwere (HTTP {$res['http']})";
    }

    return ['ok' => $schwere <= 1, 'schwere' => $schwere, 'nachfrage' => $schwere === 2, 'texte' => $texte, 'guid' => $guid];
}

// Liest die amtliche Liste (TAM_ARZNX.CSV: Semikolon-getrennt, cp1252,
// Dezimalkomma, Datum TT.MM.JJJJ) in Zeilen fuer vs_tam_arznei. Spalten
// werden ueber die Kopfzeile gesucht, nicht ueber die Position - HI-Tier
// haengt immer wieder neue Tierart-Spalten an.
function hit_tam_parse_katalog_csv($inhalt)
{
    if (!mb_check_encoding($inhalt, 'UTF-8')) {
        $inhalt = mb_convert_encoding($inhalt, 'UTF-8', 'Windows-1252');
    }
    $inhalt = preg_replace('/^\xEF\xBB\xBF/', '', $inhalt);

    $fh = fopen('php://temp', 'r+');
    fwrite($fh, $inhalt);
    rewind($fh);

    $kopf = fgetcsv($fh, null, ';', '"', '');
    if (!is_array($kopf)) {
        fclose($fh);
        throw new RuntimeException('Datei ist leer');
    }
    $idx = array_flip(array_map('trim', $kopf));
    foreach (['TAMA_ZNR', 'TAMA_ENR', 'TAMA_PID', 'TAMA_NAME', 'TAMA_VON'] as $pflicht) {
        if (!isset($idx[$pflicht])) {
            fclose($fh);
            throw new RuntimeException("Spalte $pflicht fehlt - das ist keine TAM_ARZNX.CSV");
        }
    }

    $feld = function ($zeile, $name) use ($idx) {
        return isset($idx[$name]) ? trim((string)($zeile[$idx[$name]] ?? '')) : '';
    };
    $datum = function ($wert) {
        return preg_match('/^(\d{2})\.(\d{2})\.(\d{4})/', $wert, $m) ? "$m[3]-$m[2]-$m[1]" : null;
    };
    $zahl = function ($wert) {
        return $wert === '' ? null : (float)str_replace(',', '.', $wert);
    };

    $zeilen = [];
    while (($z = fgetcsv($fh, null, ';', '"', '')) !== false) {
        if ($z === [null] || $feld($z, 'TAMA_ZNR') === '') continue;
        $von = $datum($feld($z, 'TAMA_VON'));
        if ($von === null || !ctype_digit($feld($z, 'TAMA_ENR')) || !ctype_digit($feld($z, 'TAMA_PID'))) continue;

        $tierarten = [];
        foreach (HIT_TAM_CSV_TIERARTEN as $spalte => $name) {
            if ($feld($z, $spalte) === '1') $tierarten[] = $name;
        }
        $zeilen[] = [
            'znr' => $feld($z, 'TAMA_ZNR'),
            'enr' => (int)$feld($z, 'TAMA_ENR'),
            'pid' => (int)$feld($z, 'TAMA_PID'),
            'name' => mb_substr($feld($z, 'TAMA_NAME'), 0, 160),
            'hersteller' => mb_substr($feld($z, 'TAMA_PNAME'), 0, 210),
            'einheit' => $feld($z, 'TAMA_AME') === '' ? null : (int)$feld($z, 'TAMA_AME'),
            'packungsmenge' => $zahl($feld($z, 'TAMA_PG')),
            'packungseinheit' => $feld($z, 'TAMA_PGE') === '' ? null : (int)$feld($z, 'TAMA_PGE'),
            'katalog' => $feld($z, 'TAMA_KAT') === '' ? null : (int)$feld($z, 'TAMA_KAT'),
            'upd' => $feld($z, 'TAMA_UPD') === '' ? null : mb_substr($feld($z, 'TAMA_UPD'), 0, 36),
            'packung' => $feld($z, 'TAMA_PBE'),
            'tierarten' => mb_substr(implode(', ', $tierarten), 0, 120),
            'gueltig_von' => $von,
            'gueltig_bis' => $datum($feld($z, 'TAMA_BIS')),
        ];
    }
    fclose($fh);
    return $zeilen;
}

function hit_tam_download_katalog()
{
    $ch = curl_init(HIT_TAM_KATALOG_URL);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 120,
        CURLOPT_FOLLOWLOCATION => true,
    ]);
    $raw = curl_exec($ch);
    $fehler = $raw === false ? curl_error($ch) : null;
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($raw === false || $http !== 200) {
        throw new RuntimeException('Arzneimittelliste konnte nicht von hi-tier.de geladen werden' . ($fehler ? ": $fehler" : " (HTTP $http)"));
    }
    return $raw;
}

// ---------------------------------------------------------------------------
// Zuordnungs-Vorschlaege: eigene Abgabeeinheit <-> amtliche Packung.
//
// Es gibt keine gemeinsame Kennung (die Felder barcode/delta/barsoi_pnr sind
// in der Praxis leer), verglichen wird deshalb der Name: Markenwort,
// Wirkstaerke, Darreichungsform, Packungsgroesse. Das ist eine Heuristik -
// sie liefert Vorschlaege, die ein Mensch bestaetigt, keine Zuordnung.
// ---------------------------------------------------------------------------

// Woerter, die nichts ueber das Praeparat aussagen (Darreichung, Packung,
// Zieltierart) und deshalb nicht als Markenwort zaehlen.
const HIT_TAM_FUELLWOERTER = [
    'tab', 'tabl', 'tbl', 'tabletten', 'tablette', 'kautabletten', 'filmtabletten', 'stueck', 'stk', 'fl', 'tub', 'op',
    'mg', 'ml', 'kg', 'fuer', 'und', 'mit', 'zum', 'zur', 'der', 'die', 'das', 'bis', 'vet', 'tiere',
    'hunde', 'hund', 'katzen', 'katze', 'rinder', 'schweine', 'schafe', 'pferde',
    'injektionsloesung', 'injektionssuspension', 'loesung', 'suspension', 'eingeben', 'herstellung', 'einer',
];

function hit_tam_text_norm($text)
{
    $t = mb_strtolower((string)$text);
    $t = strtr($t, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
    // "1 A Pharma" und Packungsgroessen-Kuerzel N1-N3 sind keine Wirkstaerken.
    $t = preg_replace('/\b1\s*a[\s-]+pharma\b/', ' einsapharma ', $t);
    $t = preg_replace('/\bn[123]\b/', ' ', $t);
    // Dezimalkomma nur bei 1-2 Nachkommastellen ("2,5 %"), nicht "400,200".
    $t = preg_replace('/(\d),(\d{1,2})(?!\d)/', '$1.$2', $t);
    $t = preg_replace('/(\d)\.0+(?!\d)/', '$1', $t);
    // "25mg", "Vet200", "flav.150mg" in Wort und Zahl trennen.
    $t = preg_replace('/([a-z])(\d)/', '$1 $2', $t);
    $t = preg_replace('/(\d)([a-z%])/', '$1 $2', $t);
    return $t;
}

function hit_tam_woerter($norm)
{
    $woerter = [];
    foreach (preg_split('/[^a-z]+/', $norm, -1, PREG_SPLIT_NO_EMPTY) as $w) {
        if (strlen($w) >= 2 && !in_array($w, HIT_TAM_FUELLWOERTER, true)) $woerter[$w] = true;
    }
    return array_keys($woerter);
}

// Zerlegt die eigene Bezeichnung: Markenwoerter, Wirkstaerken (in mg bzw.
// mg/ml - Prozent wird umgerechnet), Packungsgroessen, Darreichungsform.
function hit_tam_med_merkmale($praeparat, $bezeichnung, $tpEinheit, $opMengeTp)
{
    $norm = hit_tam_text_norm($praeparat . ' | ' . $bezeichnung);
    $woerter = hit_tam_woerter($norm);

    $staerken = [];
    $packungen = [];
    $form = null;
    preg_match_all('/(\d+(?:\.\d+)?)\s*(mg\s*\/\s*ml|%|[a-z]+)?/', $norm, $treffer, PREG_SET_ORDER);
    foreach ($treffer as $t) {
        $zahl = (float)$t[1];
        $einheit = preg_replace('/\s+/', '', $t[2] ?? '');
        if ($einheit === '%') {
            $staerken[(string)($zahl * 10)] = true;
            $form = $form ?? 'fluessig';
        } elseif (preg_match('/^(tab|tbl|tabl|tabletten|tablette|kaps|stk|stueck)/', $einheit)) {
            $packungen[(string)$zahl] = true;
            if ($einheit[0] === 't' || $einheit[0] === 'k') $form = 'fest';
        } elseif ($einheit === 'ml' || $einheit === 'fl' || $einheit === 'tub') {
            $packungen[(string)$zahl] = true;
            if ($einheit === 'ml') $form = 'fluessig';
        } else {
            $staerken[(string)$zahl] = true;
        }
    }
    if (preg_match('/\b(tab|tbl|tabl|tabletten|tablette)\b/', $norm)) $form = 'fest';

    $tp = hit_tam_text_norm($tpEinheit);
    if ($form === null) {
        if (preg_match('/^(tab|tbl|kaps|drag)/', $tp)) $form = 'fest';
        elseif (preg_match('/^ml/', $tp)) $form = 'fluessig';
    }
    if ((int)$opMengeTp > 1) $packungen[(string)(float)$opMengeTp] = true;

    return [
        'woerter' => $woerter,
        'staerken' => array_map('floatval', array_keys($staerken)),
        'packungen' => array_map('floatval', array_keys($packungen)),
        'form' => $form,
        // Zaehlt die Teilpackung einzelne Tabletten/ml oder die ganze Packung?
        'tp_ist_einzeln' => (bool)preg_match('/^(tab|tbl|kaps|drag|ml|stk|stueck)/', $tp),
    ];
}

// Bereitet die amtliche Liste einmal fuer viele Vergleiche vor: je
// Zulassungsnummer Woerter, Zahlen und die (neuesten) Packungen.
// $zeilen: znr, enr, pid, name, hersteller, packungsmenge, packungseinheit,
// einheit, packung, tierarten, aktuell (bool), gueltig_von.
function hit_tam_katalog_index($zeilen)
{
    $produkte = [];
    foreach ($zeilen as $z) {
        $znr = $z['znr'];
        if (!isset($produkte[$znr])) {
            // Klammern enthalten die Einzelwirkstoffe ("(200 mg/50 mg)") -
            // die eigentliche Staerke steht davor.
            $norm = hit_tam_text_norm(preg_replace('/\([^)]*\)/', ' ', (string)$z['name']));
            preg_match_all('/\d+(?:\.\d+)?/', $norm, $m);
            $produkte[$znr] = [
                'znr' => $znr,
                'name' => $z['name'],
                'hersteller' => $z['hersteller'],
                'woerter' => hit_tam_woerter($norm),
                'hersteller_woerter' => hit_tam_woerter(hit_tam_text_norm($z['hersteller'])),
                'zahlen' => array_map('floatval', $m[0]),
                'aktuell' => false,
                'packungen' => [],
            ];
        }
        $alt = $produkte[$znr]['packungen'][$z['pid']] ?? null;
        if ($alt === null || $z['gueltig_von'] > $alt['gueltig_von']) {
            $produkte[$znr]['packungen'][$z['pid']] = $z;
        }
        if ($z['aktuell']) $produkte[$znr]['aktuell'] = true;
    }
    $index = [];
    foreach ($produkte as $znr => $p) {
        foreach ($p['woerter'] as $w) $index[$w][] = $znr;
    }
    return ['produkte' => $produkte, 'index' => $index];
}

function hit_tam_form_der_packung($packung)
{
    $e = (int)$packung['packungseinheit'];
    if ($e === 31) return 'fest';
    if ($e === 20 || $e === 21) return 'fluessig';
    return null;
}

// Liefert ['sicher' => bool, 'hinweise' => [...], 'kandidaten' => [...]].
// "sicher" heisst: genau eine Zulassung passt in Marke, Staerke und Form,
// genau eine Packung in der Groesse, und der Mengenfaktor ist eindeutig.
function hit_tam_vorschlag($med, $katalog)
{
    $m = hit_tam_med_merkmale($med['praeparat'], $med['bezeichnung'], $med['tp_einheit'], $med['op_menge_tp']);
    $leer = ['sicher' => false, 'hinweise' => [], 'kandidaten' => []];
    if (empty($m['woerter'])) {
        return ['hinweise' => ['Kein Markenname erkennbar']] + $leer;
    }

    // Das erste Wort ist die Marke und muss als ganzes Wort vorkommen
    // ("Enrox" ist nicht "Enroxal"); nur wenn das nichts trifft, genuegt der
    // Wortanfang ("Doxy" in "Doxybactin").
    $marke = $m['woerter'][0];
    $znrs = $katalog['index'][$marke] ?? [];
    if (empty($znrs)) {
        foreach ($katalog['index'] as $wort => $liste) {
            if (strlen($marke) >= 4 && str_starts_with($wort, $marke)) $znrs = array_merge($znrs, $liste);
        }
    }
    $znrs = array_unique($znrs);
    if (empty($znrs)) {
        return ['hinweise' => ['Marke "' . $marke . '" steht nicht in der amtlichen Liste']] + $leer;
    }

    $bewertet = [];
    foreach ($znrs as $znr) {
        $p = $katalog['produkte'][$znr];
        $staerkeGenau = !empty($m['staerken']) && empty(array_diff($m['staerken'], $p['zahlen']));
        if (!empty($m['staerken']) && !$staerkeGenau && !empty($p['zahlen'])) continue;

        $packungen = array_values($p['packungen']);
        if ($m['form'] !== null) {
            $passend = array_values(array_filter($packungen, function ($pk) use ($m) {
                $f = hit_tam_form_der_packung($pk);
                return $f === null || $f === $m['form'];
            }));
            if (empty($passend)) continue;
            $packungen = $passend;
        }

        $treffer = 0;
        foreach (array_slice($m['woerter'], 1) as $w) {
            foreach (array_merge($p['woerter'], $p['hersteller_woerter']) as $kw) {
                if ($kw === $w || (strlen($w) >= 4 && str_starts_with($kw, $w))) { $treffer++; break; }
            }
        }
        $bewertet[] = [
            'produkt' => $p,
            'packungen' => $packungen,
            // Rangfolge: gueltige Zulassung, genaue Staerke, weitere Woerter.
            'rang' => ($p['aktuell'] ? 1000 : 0) + ($staerkeGenau ? 100 : 0) + $treffer,
            'alle_woerter' => $treffer === count($m['woerter']) - 1,
            'staerke_genau' => $staerkeGenau || empty($m['staerken']),
        ];
    }
    if (empty($bewertet)) {
        return ['hinweise' => ['Marke gefunden, aber keine Zulassung passt in Wirkstärke und Darreichungsform']] + $leer;
    }

    usort($bewertet, fn($a, $b) => $b['rang'] <=> $a['rang']);
    $beste = array_values(array_filter($bewertet, fn($b) => $b['rang'] === $bewertet[0]['rang']));
    $hinweise = [];
    $sicher = count($beste) === 1 && $beste[0]['staerke_genau'] && ($beste[0]['alle_woerter'] || count($bewertet) === 1);
    if (count($beste) > 1) $hinweise[] = count($beste) . ' Zulassungen passen gleich gut';
    elseif (!$beste[0]['staerke_genau']) $hinweise[] = 'Wirkstärke steht nicht im amtlichen Namen';

    $kandidaten = [];
    foreach (array_slice($beste, 0, 4) as $b) {
        $packungen = $b['packungen'];
        $nachGroesse = array_values(array_filter($packungen, fn($pk) => in_array((float)$pk['packungsmenge'], $m['packungen'], true)));
        $eindeutig = count($nachGroesse) === 1 ? $nachGroesse[0] : (count($packungen) === 1 ? $packungen[0] : null);
        if ($eindeutig === null) {
            if (count($beste) === 1) $hinweise[] = 'Packungsgröße nicht eindeutig';
            $sicher = false;
            // Passende Groessen zuerst, dann der Rest.
            usort($packungen, fn($x, $y) => [in_array($y, $nachGroesse, true), -$y['pid']] <=> [in_array($x, $nachGroesse, true), -$x['pid']]);
        } else {
            $packungen = [$eindeutig];
        }
        foreach (array_slice($packungen, 0, count($beste) === 1 ? 8 : 2) as $pk) {
            $menge = (float)$pk['packungsmenge'];
            $mengeText = rtrim(rtrim(number_format($menge, 3, ',', ''), '0'), ',');
            $op = max(1, (int)$med['op_menge_tp']);
            $einheit = isset(HIT_TAM_EINHEITEN[(int)$pk['packungseinheit']]) ? (int)$pk['packungseinheit']
                : (isset(HIT_TAM_EINHEITEN[(int)$pk['einheit']]) ? (int)$pk['einheit'] : 31);
            $zaehlbar = in_array($einheit, [20, 21, 31], true);
            $pruefen = null;
            if ($op > 1 && $zaehlbar) {
                // Die Teilpackung ist eine Tablette bzw. ein ml - das gilt
                // unabhaengig davon, wie gross die amtliche Packung ist.
                $faktor = 1.0;
            } elseif ($op > 1) {
                $faktor = $menge > 0 ? round($menge / $op, 5) : 1.0;
                $pruefen = 'Packung ist in ' . HIT_TAM_EINHEITEN[$einheit] . ' angegeben (' . $mengeText . ') – Menge je Teilpackung prüfen';
            } else {
                $faktor = $menge > 0 ? $menge : 1.0;
                if ($menge > 1 && $m['tp_ist_einzeln']) {
                    // Bezeichnung sagt "1 Tab"/"1 ml", hinterlegt ist aber 1
                    // Teilpackung je Packung - eine der Angaben stimmt nicht.
                    $pruefen = 'Teilpackung "' . $med['tp_einheit'] . '" ist mit 1 je Packung hinterlegt, die Packung enthält ' . $mengeText . ' – Stammdaten prüfen';
                }
            }
            if ($pruefen !== null && $eindeutig !== null && count($beste) === 1) {
                $hinweise[] = $pruefen;
                $sicher = false;
            }
            $kandidaten[] = [
                'znr' => $pk['znr'],
                'enr' => (int)$pk['enr'],
                'pid' => (int)$pk['pid'],
                'name' => $b['produkt']['name'],
                'hersteller' => $b['produkt']['hersteller'] ?? '',
                'packung' => $pk['packung'] ?? '',
                'tierarten' => $pk['tierarten'] ?? '',
                'aktuell' => (bool)$pk['aktuell'],
                'einheit' => $einheit,
                'menge_je_tp' => $faktor,
                'pruefen' => $pruefen,
            ];
        }
    }
    if (!$bewertet[0]['produkt']['aktuell']) $hinweise[] = 'Zulassung ist abgelaufen';

    return ['sicher' => $sicher && !empty($kandidaten), 'hinweise' => array_values(array_unique($hinweise)), 'kandidaten' => $kandidaten];
}
