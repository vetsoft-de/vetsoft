<?php
/*
 * Übersicht der Zahlungseingänge für die Steuerberatung (TSE-Aufarbeitung,
 * docs/steuerberater-uebersicht.md): Netto-Erlöse je Zahlvorgang, gekennzeichnet
 * ob TSE-signiert, gruppiert nach Monat und Tag; für ältere Jahre nur Summen.
 * Liest nur, schreibt nichts in die Datenbank.
 *
 *   docker compose exec php-fpm-praxis php /var/www/html/vs/fisk_cli_v2/steuerberater_uebersicht.php --db=neu
 *
 * Optionen:
 *   --db=neu|demo        Praxis- oder Lerndatenbank (Pflicht, wie alle Wartungsskripte)
 *   --pgdb=NAME          andere Datenbank auf demselben Server (z. B. eine Kopie)
 *   --einzeln=2026,2025  Jahre mit Einzelaufstellung (Standard: 2026,2025)
 *   --summen=2021-2024   Jahre nur als Summe (Standard: 2021-2024)
 *   --ausgabe=VERZ       Zielverzeichnis (Standard: vs/vsdata/steuerberater/, per Web gesperrt)
 *
 * Begriffe (stehen auch im Blatt „Erläuterung“):
 *   Zahlvorgang   = eine Zeile in vs_bezahlt (Zahlung auf eine Behandlung).
 *   Signiert      = transaction_id mit abgeschlossenem (FINISHED) TSE-Beleg im Journal.
 *   Sammelrechnung= dieselbe Zahlung (vs_rech_bez) verteilt sich auf mehrere Behandlungen.
 *   Teilzahlung   = die Rechnung wurde in mehreren Zahlungen beglichen bzw. Forderungsbeleg.
 *   Überweisungen = nicht TSE-pflichtig, zählen zu den Erlösen, nicht zu „ohne Signatur“.
 */
require __DIR__ . '/cli_start.php';
ini_set('memory_limit', '2048M'); // Einzelblätter mit einigen tausend Zeilen

// ---------------------------------------------------------------- Optionen
function jahre_option(string $name, string $standard): array
{
    $wert = cli_option($name) ?? $standard;
    if ($wert === '') return [];
    $jahre = [];
    foreach (explode(',', $wert) as $teil) {
        if (!preg_match('/^(\d{4})(?:-(\d{4}))?$/', trim($teil), $m)) {
            fwrite(STDERR, "--$name: JJJJ, JJJJ-JJJJ oder Liste mit Komma\n");
            exit(2);
        }
        foreach (range((int)$m[1], (int)($m[2] ?? $m[1])) as $j) $jahre[$j] = true;
    }
    $jahre = array_keys($jahre);
    rsort($jahre);
    return $jahre;
}

$einzelJahre = jahre_option('einzeln', '2026,2025');
$summenJahre = array_values(array_diff(jahre_option('summen', '2021-2024'), $einzelJahre));
$alleJahre = array_unique(array_merge($einzelJahre, $summenJahre));
rsort($alleJahre);
if (!$alleJahre) {
    fwrite(STDERR, "Keine Jahre gewählt.\n");
    exit(2);
}

if (($pgdb = cli_option('pgdb')) !== null) {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $pgdb)) {
        fwrite(STDERR, "--pgdb: nur Buchstaben, Ziffern, _\n");
        exit(2);
    }
    $db->close();
    $db = new vs_db(vs_dbtyp, preg_replace('/dbname=\S+/', "dbname=$pgdb", vs_active_constring()));
    $db->connect();
}

$ausgabe = cli_option('ausgabe') ?? (__DIR__ . '/../vsdata/steuerberater');
if (!is_dir($ausgabe) && !mkdir($ausgabe, 0775, true)) {
    fwrite(STDERR, "Verzeichnis $ausgabe nicht anlegbar.\n");
    exit(1);
}

function sql_alle(vs_db $db, string $sql, array $p = []): array
{
    $db->query_params($sql, $p);
    if ($db->result === false) {
        fwrite(STDERR, "SQL-Fehler: " . $db->last_error() . "\n");
        exit(1);
    }
    $zeilen = pg_fetch_all($db->result, PGSQL_ASSOC) ?: [];
    $db->free_result();
    return $zeilen;
}

// ---------------------------------------------------------------- Rahmendaten
$dbName = sql_alle($db, "SELECT current_database() AS d")[0]['d'];
$cfg = [];
foreach (sql_alle($db, "SELECT lower(var_name) AS n, var_value AS v FROM vs_config
        WHERE lower(var_name) IN ('tse_stichtag','versteuerung','aag','absender','absender_praxis')") as $r) {
    $cfg[$r['n']] = trim((string)$r['v']);
}
// Absenderzeile wie auf der Rechnung (rech_art_waehlen.php): aag = 1 → rech_ausdruck_aag.php
// druckt absender_praxis, sonst rech_ausdruck.php mit absender.
$praxis = ($cfg['aag'] ?? '0') === '1' ? ($cfg['absender_praxis'] ?? '') : ($cfg['absender'] ?? '');
$stichtag = ($cfg['tse_stichtag'] ?? '') !== '' ? $cfg['tse_stichtag'] : 'nicht gesetzt';
$versteuerung = match ($cfg['versteuerung'] ?? '') {
    '1', 'soll' => 'Soll', '0', 'ist' => 'Ist', default => 'nicht eingestellt',
};

// ---------------------------------------------------------------- Daten
// Eine Abfrage für alle Jahre; Kennzeichen über Aggregate statt Unterabfragen je Zeile.
$minJahr = min($alleJahre);
$maxJahr = max($alleJahre);
$zeilen = sql_alle($db, "
WITH fin AS (
    SELECT DISTINCT ON (transaction_id) transaction_id, gv_typ,
           json->>'number' AS nr,
           (SELECT string_agg(DISTINCT e->>'payment_type', '+')
              FROM json_array_elements(json->'schema'->'standard_v1'->'receipt'->'amounts_per_payment_type') e) AS zahlart
      FROM vs_transaction
     WHERE json->>'state' = 'FINISHED'
     ORDER BY transaction_id, id DESC
),
rb AS (SELECT rech_bez_id, count(*) AS n, count(f.transaction_id) AS nsig
         FROM vs_bezahlt b LEFT JOIN fin f USING (transaction_id)
        WHERE rech_bez_id > 0 GROUP BY 1),
rz AS (SELECT rechnung_id, count(*) AS n FROM vs_rech_bez GROUP BY 1),
bh AS (SELECT behandlung_id, count(*) AS n FROM vs_bezahlt WHERE behandlung_id > 0 GROUP BY 1)
SELECT b.bezahlt_id,
       extract(year FROM b.datum)::int AS jahr,
       extract(month FROM b.datum)::int AS monat,
       to_char(b.datum, 'YYYY-MM-DD') AS tag,
       CASE WHEN b.time_id > 100000000
            THEN to_char(to_timestamp(b.time_id) AT TIME ZONE 'Europe/Berlin', 'HH24:MI:SS') END AS uhrzeit,
       coalesce(b.typ, '') AS typ,
       b.betrag::text AS betrag, coalesce(b.brutto_a, 0)::text AS brutto_a, coalesce(b.brutto_b, 0)::text AS brutto_b,
       CASE WHEN b.rechnung_id > 0 THEN r.rechnungnummer END AS rechnungnummer,
       b.rech_bez_id, b.behandlung_id,
       b.transaction_id IS NOT NULL AS hat_tx,
       f.transaction_id IS NOT NULL AS signiert,
       f.nr AS tse_nr, f.zahlart AS tse_zahlart, f.gv_typ AS belegart,
       b.tse_error,
       coalesce(rb.n, 1) > 1 AS sammel,
       coalesce(rb.nsig, 0) > 0 AND f.transaction_id IS NULL AS sammel_teil_signiert,
       (coalesce(rz.n, 0) > 1 OR coalesce(bh.n, 0) > 1 OR coalesce(f.gv_typ, b.gv_typ) LIKE 'Forderung%') AS teilzahlung
  FROM vs_bezahlt b
  LEFT JOIN fin f USING (transaction_id)
  LEFT JOIN vs_rechnung r ON r.rechnung_id = b.rechnung_id
  LEFT JOIN rb ON rb.rech_bez_id = b.rech_bez_id
  LEFT JOIN rz ON rz.rechnung_id = b.rechnung_id
  LEFT JOIN bh ON bh.behandlung_id = b.behandlung_id
 WHERE b.datum >= make_date($1, 1, 1) AND b.datum < make_date($2 + 1, 1, 1)
 ORDER BY b.datum, b.time_id NULLS FIRST, b.bezahlt_id", [$minJahr, $maxJahr]);

// ---------------------------------------------------------------- Aufbereitung
function cent(string $euro): int
{
    return (int)round(((float)$euro) * 100);
}

/** USt-Sätze nach Datum (Senkung 07–12/2020). */
function saetze(string $tag): array
{
    return ($tag >= '2020-07-01' && $tag <= '2020-12-31') ? [16, 5] : [19, 7];
}

function zahlart_gruppe(string $typ): string
{
    return match ($typ) {
        'B' => 'Bar', 'K' => 'Karte', 'U', 'Ü' => 'Überweisung', default => 'Sonstige',
    };
}

$posten = [];
foreach ($zeilen as $z) {
    if (!in_array((int)$z['jahr'], $alleJahre, true)) continue;
    [$sa, $sb] = saetze($z['tag']);
    $ba = cent($z['brutto_a']);
    $bb = cent($z['brutto_b']);
    $na = (int)round($ba * 100 / (100 + $sa));
    $nb = (int)round($bb * 100 / (100 + $sb));
    $gruppe = zahlart_gruppe($z['typ']);
    $pflichtig = $gruppe !== 'Überweisung';
    $sig = $z['signiert'] === 't';
    if ($sig) $status = 'ja';
    elseif (!$pflichtig) $status = 'nicht pflichtig';
    else $status = 'nein';

    $hinweis = [];
    if (!$sig && $z['hat_tx'] === 't') $hinweis[] = 'TSE-Transaktion begonnen, nicht abgeschlossen';
    if ($z['tse_error']) $hinweis[] = 'TSE-Fehler: ' . $z['tse_error'];
    if (cent($z['betrag']) < 0) $hinweis[] = 'Storno/Erstattung';
    if ($z['rechnungnummer'] === null) $hinweis[] = 'Zahlung ohne Rechnung (Karteikarte)';
    if ($sig && $gruppe === 'Karte' && $z['tse_zahlart'] === 'CASH') $hinweis[] = 'Karte als Bar signiert (vor TSE-Stichtag)';

    $sammel = $z['sammel'] === 't';
    $teil = $z['teilzahlung'] === 't';
    $posten[] = [
        'jahr' => (int)$z['jahr'], 'monat' => (int)$z['monat'], 'tag' => $z['tag'],
        'uhrzeit' => $z['uhrzeit'] ?? '', 'rnr' => $z['rechnungnummer'] ?? '', 'zahlung' => (int)$z['rech_bez_id'] > 0 ? (int)$z['rech_bez_id'] : '',
        'beh' => (int)$z['behandlung_id'], 'gruppe' => $gruppe, 'pflichtig' => $pflichtig,
        'brutto' => cent($z['betrag']), 'ba' => $ba, 'bb' => $bb, 'na' => $na, 'nb' => $nb,
        'status' => $status, 'sig' => $sig, 'tse_nr' => $z['tse_nr'] ?? '', 'tse_zahlart' => $z['tse_zahlart'] ?? '',
        'belegart' => $z['belegart'] ?? '',
        'sammel' => $sammel ? ($z['sammel_teil_signiert'] === 't' ? 'ja, andere Teile signiert' : 'ja') : '',
        'teil' => $teil ? 'ja' : '',
        'f_sammel' => $sammel, 'f_teil' => $teil,
        'hinweis' => implode('; ', $hinweis),
    ];
}
unset($zeilen);

/** Summen in einheitlicher Spaltenfolge (siehe SUMMEN_KOPF). */
function summe_neu(): array
{
    return array_fill_keys(['n', 'brutto', 'netto', 'ust', 'bar', 'karte', 'ueb', 'sonst',
        'sig_n', 'sig_netto', 'ohne_n', 'ohne_netto', 'ohne_sammel', 'ohne_teil', 'ohne_weder'], 0);
}

function summe_add(array &$s, array $p): void
{
    $netto = $p['na'] + $p['nb'];
    $s['n']++;
    $s['brutto'] += $p['brutto'];
    $s['netto'] += $netto;
    $s['ust'] += $p['brutto'] - $netto;
    $s[['Bar' => 'bar', 'Karte' => 'karte', 'Überweisung' => 'ueb', 'Sonstige' => 'sonst'][$p['gruppe']]] += $netto;
    if (!$p['pflichtig']) return;
    if ($p['sig']) {
        $s['sig_n']++;
        $s['sig_netto'] += $netto;
        return;
    }
    $s['ohne_n']++;
    $s['ohne_netto'] += $netto;
    if ($p['f_sammel']) $s['ohne_sammel'] += $netto;
    if ($p['f_teil']) $s['ohne_teil'] += $netto;
    if (!$p['f_sammel'] && !$p['f_teil']) $s['ohne_weder'] += $netto;
}

const SUMMEN_KOPF = ['Anzahl Zahlvorgänge', 'Brutto €', 'Netto €', 'USt €', 'Netto Bar €', 'Netto Karte €',
    'Netto Überweisung €', 'Netto Sonstige €', 'TSE-pflichtig signiert: Anzahl', 'signiert: Netto €',
    'ohne Signatur: Anzahl', 'ohne Signatur: Netto €', 'davon Sammelrechnung: Netto €',
    'davon Teilzahlung: Netto €', 'davon weder noch: Netto €'];

function summe_zellen(array $s): array
{
    $e = fn($c) => ['n', $c / 100];
    return [['i', $s['n']], $e($s['brutto']), $e($s['netto']), $e($s['ust']), $e($s['bar']), $e($s['karte']),
        $e($s['ueb']), $e($s['sonst']), ['i', $s['sig_n']], $e($s['sig_netto']), ['i', $s['ohne_n']],
        $e($s['ohne_netto']), $e($s['ohne_sammel']), $e($s['ohne_teil']), $e($s['ohne_weder'])];
}

$jahrSumme = [];
$monatSumme = [];
foreach ($alleJahre as $j) {
    $jahrSumme[$j] = summe_neu();
    for ($m = 1; $m <= 12; $m++) $monatSumme[$j][$m] = summe_neu();
}
foreach ($posten as $p) {
    summe_add($jahrSumme[$p['jahr']], $p);
    summe_add($monatSumme[$p['jahr']][$p['monat']], $p);
}

// ---------------------------------------------------------------- Blätter
$MONATE = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
$blaetter = [];

// Erläuterung
$text = fn(string $s) => [['s', $s]];
$erl = [
    'rows' => [
        ['cells' => [['s', 'Übersicht der Zahlungseingänge und TSE-Signaturen']], 'style' => 'titel'],
        ['cells' => [['s', 'Praxis'], ['s', $praxis]]],
        ['cells' => [['s', 'Datenbank'], ['s', $dbName]]],
        ['cells' => [['s', 'Erstellt'], ['s', date('d.m.Y H:i')]]],
        ['cells' => [['s', 'Jahre mit Einzelaufstellung'], ['s', implode(', ', $einzelJahre) ?: '–']]],
        ['cells' => [['s', 'Jahre nur als Summe'], ['s', implode(', ', $summenJahre) ?: '–']]],
        ['cells' => [['s', 'TSE-Stichtag (korrigierte Belegabbildung)'], ['s', $stichtag]]],
        ['cells' => [['s', 'Versteuerung (Einstellung in Vetsoft)'], ['s', $versteuerung]]],
        ['cells' => []],
        ['cells' => [['s', 'Begriffe']], 'style' => 'kopf'],
    ],
    'widths' => [42, 110],
];
foreach ([
    ['Zahlvorgang', 'Ein gebuchter Zahlungseingang auf eine Behandlung. Eine Zahlung des Kunden über eine Rechnung mit mehreren Behandlungen erscheint als mehrere Zahlvorgänge (gleiche Zahlungs-Nr.).'],
    ['Zeitraum', 'Zahlungsdatum (Zufluss). Nicht enthalten: offene Forderungen, Ausbuchungen, Kassenbewegungen (Einlage, Entnahme, Geldtransit, Auszahlung), Kassenabschlüsse.'],
    ['Brutto / Netto / USt', 'Brutto = gezahlter Betrag. Netto = 19-%-Anteil / 1,19 + 7-%-Anteil / 1,07 (07–12/2020: 16 % / 5 %), je Zahlvorgang auf Cent gerundet. USt = Brutto − Netto.'],
    ['TSE-signiert „ja“', 'Zum Zahlvorgang gibt es einen abgeschlossenen TSE-Beleg (Fiskaly, Zustand FINISHED). Spalte „TSE-Beleg-Nr.“ = Transaktionsnummer der TSE.'],
    ['TSE-signiert „nein“', 'Bar- oder Kartenzahlung ohne abgeschlossenen TSE-Beleg.'],
    ['„nicht pflichtig“', 'Überweisung: kein Kassenvorgang, keine TSE-Pflicht. Zählt zu den Erlösen, nicht zu „ohne Signatur“.'],
    ['Sammelrechnung', 'Die Zahlung verteilt sich auf mehrere Behandlungen einer Rechnung. „ja, andere Teile signiert“: Für einen anderen Teil derselben Zahlung gibt es einen TSE-Beleg, dieser deckt aber nur seinen eigenen Teilbetrag.'],
    ['Teilzahlung', 'Die Rechnung wurde in mehreren Zahlungen beglichen, die Behandlung mehrfach bezahlt, oder der Beleg ist eine Forderungsentstehung/-auflösung.'],
    ['davon …', 'Die Spalten „davon Sammelrechnung“ und „davon Teilzahlung“ können sich überschneiden; „weder noch“ sind unsignierte Zahlvorgänge ohne beide Merkmale.'],
    ['Karte als Bar signiert', 'Vor dem TSE-Stichtag wurden Kartenzahlungen in der TSE als Bar (CASH) signiert. Der Betrag ist signiert, nur die Zahlart im Beleg ist falsch.'],
    ['Gliederung', 'In den Blättern „Einzeln JJJJ“ lassen sich Tage und Monate über die Gliederung (+/− am linken Rand, Ebenen 1–3) auf- und zuklappen.'],
] as [$k, $v]) {
    $erl['rows'][] = ['cells' => [['s', $k], ['s', $v]], 'style' => 'wrap'];
}
$blaetter['Erläuterung'] = $erl;

// Jahressummen
$js = ['rows' => [['cells' => array_map(fn($k) => ['s', $k], array_merge(['Jahr'], SUMMEN_KOPF)), 'style' => 'kopf']],
    'widths' => array_merge([10], array_fill(0, count(SUMMEN_KOPF), 15)), 'freeze' => 'B2'];
foreach ($alleJahre as $j) {
    $js['rows'][] = ['cells' => array_merge([['i', $j]], summe_zellen($jahrSumme[$j]))];
}
$blaetter['Jahressummen'] = $js;

// Je Einzeljahr: Monatsübersicht + Einzelaufstellung
const EINZEL_KOPF = ['Datum', 'Uhrzeit', 'Rechnungs-Nr.', 'Zahlungs-Nr.', 'Behandlung', 'Zahlart', 'Brutto €',
    'davon 19 % brutto', 'davon 7 % brutto', 'Netto 19 % €', 'Netto 7 % €', 'Netto €', 'USt €',
    'TSE-signiert', 'TSE-Beleg-Nr.', 'TSE-Zahlart', 'Belegart', 'Sammelrechnung', 'Teilzahlung', 'Hinweis'];

function datum_de(string $iso): string
{
    [$y, $m, $d] = explode('-', $iso);
    return "$d.$m.$y";
}

/** Summenzeile im Einzelblatt: Text + Brutto/Netto/USt + Zusammenfassung der Signatur. */
function einzel_summe(string $label, array $s, int $ebene, string $stil): array
{
    $e = fn($c) => ['n', $c / 100];
    $info = sprintf('%d Zahlvorgänge; signiert %d (netto %s €); ohne Signatur %d (netto %s €, davon Sammelr. %s €, Teilz. %s €)',
        $s['n'], $s['sig_n'], number_format($s['sig_netto'] / 100, 2, ',', '.'), $s['ohne_n'],
        number_format($s['ohne_netto'] / 100, 2, ',', '.'), number_format($s['ohne_sammel'] / 100, 2, ',', '.'),
        number_format($s['ohne_teil'] / 100, 2, ',', '.'));
    return ['cells' => [['s', $label], ['s', ''], ['s', ''], ['s', ''], ['s', ''], ['s', ''], $e($s['brutto']),
        ['s', ''], ['s', ''], ['s', ''], ['s', ''], $e($s['netto']), $e($s['ust']), ['s', $info]],
        'style' => $stil, 'level' => $ebene];
}

foreach ($einzelJahre as $j) {
    $mo = ['rows' => [['cells' => array_map(fn($k) => ['s', $k], array_merge(['Monat'], SUMMEN_KOPF)), 'style' => 'kopf']],
        'widths' => array_merge([14], array_fill(0, count(SUMMEN_KOPF), 15)), 'freeze' => 'B2'];
    for ($m = 1; $m <= 12; $m++) {
        if ($monatSumme[$j][$m]['n'] === 0) continue;
        $mo['rows'][] = ['cells' => array_merge([['s', $MONATE[$m]]], summe_zellen($monatSumme[$j][$m]))];
    }
    $mo['rows'][] = ['cells' => array_merge([['s', "Summe $j"]], summe_zellen($jahrSumme[$j])), 'style' => 'summe'];
    $blaetter["Monate $j"] = $mo;

    $ez = ['rows' => [['cells' => array_map(fn($k) => ['s', $k], EINZEL_KOPF), 'style' => 'kopf']],
        'widths' => [11, 9, 14, 12, 11, 12, 11, 11, 11, 11, 11, 11, 10, 14, 12, 11, 20, 24, 11, 50],
        'freeze' => 'A2', 'outline' => true];
    $jp = array_values(array_filter($posten, fn($p) => $p['jahr'] === $j));
    $tagS = null;
    $aktTag = null;
    $aktMonat = null;
    $monatS = null;
    $flushTag = function () use (&$ez, &$tagS, &$aktTag) {
        if ($aktTag !== null) $ez['rows'][] = einzel_summe('Summe ' . datum_de($aktTag), $tagS, 1, 'tagsumme');
    };
    $flushMonat = function () use (&$ez, &$monatS, &$aktMonat, $MONATE, $j) {
        if ($aktMonat !== null) $ez['rows'][] = einzel_summe("Summe {$MONATE[$aktMonat]} $j", $monatS, 0, 'summe');
    };
    foreach ($jp as $p) {
        if ($p['tag'] !== $aktTag) {
            $flushTag();
            if ($p['monat'] !== $aktMonat) {
                $flushMonat();
                $aktMonat = $p['monat'];
                $monatS = summe_neu();
            }
            $aktTag = $p['tag'];
            $tagS = summe_neu();
        }
        summe_add($tagS, $p);
        summe_add($monatS, $p);
        $e = fn($c) => ['n', $c / 100];
        $ez['rows'][] = ['cells' => [
            ['s', datum_de($p['tag'])], ['s', $p['uhrzeit']], ['s', $p['rnr']],
            $p['zahlung'] === '' ? ['s', ''] : ['i', $p['zahlung']], ['i', $p['beh']], ['s', $p['gruppe']],
            $e($p['brutto']), $e($p['ba']), $e($p['bb']), $e($p['na']), $e($p['nb']), $e($p['na'] + $p['nb']),
            $e($p['brutto'] - $p['na'] - $p['nb']), ['s', $p['status']],
            $p['tse_nr'] === '' ? ['s', ''] : ['i', (int)$p['tse_nr']], ['s', $p['tse_zahlart']], ['s', $p['belegart']],
            ['s', $p['sammel']], ['s', $p['teil']], ['s', $p['hinweis']],
        ], 'level' => 2, 'style' => $p['status'] === 'nein' ? 'rot' : null];
    }
    $flushTag();
    $flushMonat();
    $ez['rows'][] = einzel_summe("Summe $j", $jahrSumme[$j], 0, 'summe');
    $blaetter["Einzeln $j"] = $ez;
}

// ---------------------------------------------------------------- XLSX schreiben
function xml(string $s): string
{
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function spalte(int $i): string
{
    $s = '';
    for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s;
    return $s;
}

// Stil-Index → cellXfs (0 normal); Zahlenzellen bekommen +1 (Format #,##0.00)
const STILE = ['normal' => 0, 'kopf' => 2, 'summe' => 4, 'tagsumme' => 6, 'rot' => 8, 'titel' => 10, 'wrap' => 11];

function blatt_xml(array $b): string
{
    $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
    if (!empty($b['outline'])) $x .= '<sheetPr><outlinePr summaryBelow="1"/></sheetPr>';
    $x .= '<sheetViews><sheetView workbookViewId="0">';
    if (!empty($b['freeze'])) {
        preg_match('/^([A-Z]+)(\d+)$/', $b['freeze'], $m);
        $xs = ord($m[1]) - 65;
        $ys = (int)$m[2] - 1;
        $x .= '<pane' . ($xs ? " xSplit=\"$xs\"" : '') . " ySplit=\"$ys\" topLeftCell=\"{$b['freeze']}\" activePane=\"bottomRight\" state=\"frozen\"/>";
    }
    $x .= '</sheetView></sheetViews>';
    if (!empty($b['outline'])) $x .= '<sheetFormatPr defaultRowHeight="15" outlineLevelRow="2"/>';
    $x .= '<cols>';
    foreach ($b['widths'] as $i => $w) $x .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . "\" width=\"$w\" customWidth=\"1\"/>";
    $x .= '</cols><sheetData>';
    foreach ($b['rows'] as $r => $row) {
        $nr = $r + 1;
        $basis = STILE[$row['style'] ?? 'normal'];
        $lvl = !empty($row['level']) ? " outlineLevel=\"{$row['level']}\"" : '';
        $x .= "<row r=\"$nr\"$lvl>";
        foreach ($row['cells'] as $c => [$t, $v]) {
            $ref = spalte($c) . $nr;
            if ($t === 's') {
                if ($v === '' && $basis === 0) continue;
                $x .= "<c r=\"$ref\" s=\"$basis\" t=\"inlineStr\"><is><t xml:space=\"preserve\">" . xml((string)$v) . '</t></is></c>';
            } else {
                $s = $t === 'n' && in_array($basis, [0, 2, 4, 6, 8], true) ? $basis + 1 : $basis;
                $x .= "<c r=\"$ref\" s=\"$s\"><v>" . ($t === 'n' ? sprintf('%.2F', $v) : (int)$v) . '</v></c>';
            }
        }
        $x .= '</row>';
    }
    return $x . '</sheetData></worksheet>';
}

$styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    . '<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.00"/></numFmts>'
    . '<fonts count="4"><font><sz val="10"/><name val="Arial"/></font><font><b/><sz val="10"/><name val="Arial"/></font>'
    . '<font><sz val="10"/><color rgb="FFB00020"/><name val="Arial"/></font><font><b/><sz val="13"/><name val="Arial"/></font></fonts>'
    . '<fills count="5"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
    . '<fill><patternFill patternType="solid"><fgColor rgb="FFD9E1F2"/></patternFill></fill>'
    . '<fill><patternFill patternType="solid"><fgColor rgb="FFE2EFDA"/></patternFill></fill>'
    . '<fill><patternFill patternType="solid"><fgColor rgb="FFF2F2F2"/></patternFill></fill></fills>'
    . '<borders count="1"><border/></borders>'
    . '<cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="12">'
    . '<xf/>'                                                                                  // 0 normal
    . '<xf numFmtId="164" applyNumberFormat="1"/>'                                             // 1 normal Zahl
    . '<xf fontId="1" fillId="2" applyFont="1" applyFill="1"><alignment wrapText="1" vertical="top"/></xf>' // 2 kopf
    . '<xf numFmtId="164" fontId="1" fillId="2" applyNumberFormat="1" applyFont="1" applyFill="1"/>'       // 3
    . '<xf fontId="1" fillId="3" applyFont="1" applyFill="1"/>'                                // 4 summe
    . '<xf numFmtId="164" fontId="1" fillId="3" applyNumberFormat="1" applyFont="1" applyFill="1"/>'       // 5
    . '<xf fontId="1" fillId="4" applyFont="1" applyFill="1"/>'                                // 6 tagsumme
    . '<xf numFmtId="164" fontId="1" fillId="4" applyNumberFormat="1" applyFont="1" applyFill="1"/>'       // 7
    . '<xf fontId="2" applyFont="1"/>'                                                         // 8 rot
    . '<xf numFmtId="164" fontId="2" applyNumberFormat="1" applyFont="1"/>'                    // 9
    . '<xf fontId="3" applyFont="1"/>'                                                         // 10 titel
    . '<xf applyAlignment="1"><alignment wrapText="1" vertical="top"/></xf>'                   // 11 wrap
    . '</cellXfs></styleSheet>';

$datei = rtrim($ausgabe, '/') . '/tse-uebersicht_' . $dbName . '_' . date('Y-m-d') . '.xlsx';
$zip = new ZipArchive();
if ($zip->open($datei, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Datei $datei nicht schreibbar.\n");
    exit(1);
}
$ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
    . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
    . '<Default Extension="xml" ContentType="application/xml"/>'
    . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
    . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
$wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
$wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rIdS" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
$i = 0;
foreach ($blaetter as $name => $b) {
    $i++;
    $zip->addFromString("xl/worksheets/sheet$i.xml", blatt_xml($b));
    $ct .= "<Override PartName=\"/xl/worksheets/sheet$i.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
    $wb .= '<sheet name="' . xml($name) . "\" sheetId=\"$i\" r:id=\"rId$i\"/>";
    $wbRels .= "<Relationship Id=\"rId$i\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet$i.xml\"/>";
}
$zip->addFromString('[Content_Types].xml', $ct . '</Types>');
$zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
$zip->addFromString('xl/workbook.xml', $wb . '</sheets></workbook>');
$zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels . '</Relationships>');
$zip->addFromString('xl/styles.xml', $styles);
$zip->close();
chmod($datei, 0664); // vom Host aus abholbar; /vsdata/ ist per Web gesperrt

// ---------------------------------------------------------------- Konsole
$f = fn($c) => str_pad(number_format($c / 100, 2, ',', '.'), 14, ' ', STR_PAD_LEFT);
echo "Datenbank: $dbName" . ($praxis ? " ($praxis)" : '') . "\nTSE-Stichtag: $stichtag, Versteuerung: $versteuerung\n\n";
echo "Jahr  Zahlvorg.      Netto ges.   signiert netto   ohne Sig. netto  (Anz.)  davon Sammelr.   davon Teilz.\n";
foreach ($alleJahre as $j) {
    $s = $jahrSumme[$j];
    printf("%d %10d %s %s   %s %7d %s %s\n", $j, $s['n'], $f($s['netto']), $f($s['sig_netto']), $f($s['ohne_netto']),
        $s['ohne_n'], $f($s['ohne_sammel']), $f($s['ohne_teil']));
}
echo "\nGeschrieben: " . realpath($datei) . "\n";
