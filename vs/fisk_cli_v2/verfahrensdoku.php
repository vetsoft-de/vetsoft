<?php
/*
 * Verfahrensdokumentation Kassensystem für Steuerberatung und Finanzamt
 * (docs/verfahrensdokumentation.md). Füllt die Vorlage verfahrensdoku-vorlage.md
 * mit dem Stand aus Datenbank und Fiskaly und mit den Angaben der Praxis aus
 * einer INI-Datei, schreibt Markdown und HTML (zum Drucken als PDF).
 * Liest nur: ändert weder die Datenbank noch etwas bei Fiskaly.
 * Gibt keine Kunden- oder Patientendaten aus, nur Einstellungen, Kennungen
 * und Summen.
 *
 *   docker compose exec php-fpm-praxis php /var/www/html/vs/fisk_cli_v2/verfahrensdoku.php --db=neu --stand=$(git rev-parse --short HEAD)
 *
 * Optionen:
 *   --db=neu|demo     Praxis- oder Lerndatenbank (Pflicht)
 *   --stand=TEXT      Vetsoft-Codestand für das Deckblatt (z. B. Commit)
 *   --angaben=DATEI   Angaben der Praxis (Standard: vs/vsdata/steuerberater/verfahrensdoku-angaben.ini;
 *                     fehlt sie, wird eine leere Vorlage dort angelegt)
 *   --ausgabe=VERZ    Zielverzeichnis (Standard: vs/vsdata/steuerberater/, per Web gesperrt)
 *   --ohne-fiskaly    Fiskaly nicht abfragen (Seriennummern dann nur aus dem Journal)
 */
require __DIR__ . '/cli_start.php';
require_once __DIR__ . '/../vs_lib/config_wert.php';

use Vetsoft\Tse\CurlHttpClient;
use Vetsoft\Tse\TseClient;
use Vetsoft\Dsfinvk\DsfinvkClient;

const FEHLT = '[bitte ergänzen]';
// Vom Skript gefüllte Platzhalter, die leer bleiben dürfen (kein „[bitte ergänzen]“).
// fiskaly_hinweis ist leer, wenn die Fiskaly-Abfrage ohne Befund war.
const OPTIONAL = ['fiskaly_hinweis'];
// Abschnitt 4 (Zahlungen und Signatur je Jahr) beginnt mit diesem Jahr.
const ZAHLUNGEN_AB = 2021;

$ausgabe = cli_option('ausgabe') ?? (__DIR__ . '/../vsdata/steuerberater');
if (!is_dir($ausgabe) && !mkdir($ausgabe, 0775, true)) {
    fwrite(STDERR, "Verzeichnis $ausgabe nicht anlegbar.\n");
    exit(1);
}
$angabenDatei = cli_option('angaben') ?? ($ausgabe . '/verfahrensdoku-angaben.ini');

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

/** Zelle einer Markdown-Tabelle: kein |, Zeilenumbruch als <br>. */
function zelle(string $s): string
{
    return str_replace(["\r\n", "\n", '|'], ['<br>', '<br>', '\\|'], trim($s));
}

function zeilen(array $reihen): string
{
    if (!$reihen) return '| (keine) |';
    return implode("\n", array_map(fn($r) => '| ' . implode(' | ', array_map(fn($c) => zelle((string)$c), $r)) . ' |', $reihen));
}

function euro(string|float $wert): string
{
    return number_format((float)$wert, 2, ',', '.') . ' €';
}

function datum_de(?string $iso): string
{
    if ($iso === null || $iso === '') return '–';
    $t = strtotime($iso);
    return $t ? date('d.m.Y', $t) : $iso;
}

// ---------------------------------------------------------------- Angaben der Praxis
const ANGABEN_VORLAGE = <<<'INI'
; Angaben der Praxis für die Verfahrensdokumentation (verfahrensdoku.php).
; Bleibt auf dem Praxisserver, gehört nicht ins Repository.
; Texte in doppelte Anführungszeichen setzen; sie dürfen über mehrere Zeilen gehen.
; Ein Anführungszeichen im Text als \" schreiben. Leere Werte erscheinen als „[bitte ergänzen]“.

praxis_name = ""
steuernummer = ""
inhaber = ""
steuerberatung = ""

inbetriebnahme_vetsoft = ""
inbetriebnahme_tse = ""
arbeitsplaetze = ""
kartenterminal = ""
server = ""
zustaendig_technik = ""
zustaendig_kasse = ""

; Mitteilung der Kasse ans Finanzamt (§ 146a Abs. 4 AO, über „Mein ELSTER“): wann, von wem, Stand
kassenmeldung = ""

; Chronik: je Ereignis eine Zeile „JJJJ-MM-TT: Text“
; chronik[] = "2026-12-11: Umzug von Vetsoft auf einen neuen Praxisserver, TSE und Kassen-Client unverändert"
chronik[] = ""

tse_ausfall_vorgehen = ""
abschluss_rhythmus = ""
tar_export = ""
; leer = automatisch (Abschnitt erscheint, wenn es Zahlungen ohne Signatur oder Altlasten gibt); ja/nein erzwingt
altlasten = ""
altlasten_stand = ""
berechtigungen_regelung = ""
kontrollen = ""

backup = ""
zweitkopie = ""
aufbewahrung = ""

anmerkungen = ""
; z. B. "Ort, Datum, Unterschrift Praxisinhaber/in"
unterschrift = ""
INI;

if (!is_file($angabenDatei)) {
    if (cli_option('angaben') !== null) {
        fwrite(STDERR, "Angaben-Datei $angabenDatei nicht gefunden.\n");
        exit(1);
    }
    file_put_contents($angabenDatei, ANGABEN_VORLAGE . "\n");
    echo "Leere Angaben-Datei angelegt: $angabenDatei\n";
}
$angaben = parse_ini_file($angabenDatei, false, INI_SCANNER_NORMAL);
if ($angaben === false) {
    fwrite(STDERR, "Angaben-Datei $angabenDatei ist fehlerhaft (siehe Warnung oben).\n");
    exit(1);
}

// ---------------------------------------------------------------- Stand aus der Datenbank
$w = []; // Platzhalter → Text
$w['erstellt_am'] = date('d.m.Y');
$w['datenbank'] = sql_alle($db, "SELECT current_database() AS d")[0]['d'];
$w['codestand'] = cli_option('stand') ?: FEHLT;

$cfg = [];
foreach (sql_alle($db, "SELECT lower(var_name) AS n, var_value AS v FROM vs_config
        WHERE lower(var_name) IN ('tse_id','client_id','tse_stichtag','versteuerung','sr_nr_pre','aag','absender','absender_praxis')") as $r) {
    $cfg[$r['n']] = trim(vs_config_wert_dekodieren((string)$r['v']));
}
// Absenderzeile wie auf der Rechnung (siehe steuerberater_uebersicht.php)
$w['praxis_absender'] = ($cfg['aag'] ?? '0') === '1' ? ($cfg['absender_praxis'] ?? '') : ($cfg['absender'] ?? '');
$w['tse_id'] = ($cfg['tse_id'] ?? '') ?: 'keine (Kasse ohne TSE)';
$w['client_id'] = ($cfg['client_id'] ?? '') ?: '–';
$w['tse_stichtag'] = ($cfg['tse_stichtag'] ?? '') !== '' ? datum_de($cfg['tse_stichtag']) : 'nicht gesetzt (alte Belegabbildung)';
$w['versteuerung'] = match ($cfg['versteuerung'] ?? '') {
    '1', 'soll' => 'Soll-Versteuerung (§ 16 UStG)', '0', 'ist' => 'Ist-Versteuerung (§ 20 UStG)', default => 'nicht eingestellt',
};
$w['rechnungskreis'] = ($cfg['sr_nr_pre'] ?? '') !== '' ? '`' . $cfg['sr_nr_pre'] . '`' : '–';

// TSE-Journal: je Transaktion der letzte Stand
$journalCte = "WITH letzt AS (
    SELECT DISTINCT ON (transaction_id) transaction_id, gv_typ, json
      FROM vs_transaction ORDER BY transaction_id, id DESC
), t AS (
    SELECT transaction_id, gv_typ, json->>'state' AS state, json->>'tss_id' AS tss_id,
           json->>'client_serial_number' AS client_sn, json->>'tss_serial_number' AS tss_sn,
           json->>'_env' AS env,
           CASE WHEN json->>'time_start' ~ '^[0-9]+$' THEN to_timestamp((json->>'time_start')::bigint) END AS zeit
      FROM letzt)";
$historie = sql_alle($db, "$journalCte
    SELECT tss_id, max(client_sn) AS client_sn, max(tss_sn) AS tss_sn, string_agg(DISTINCT env, ', ') AS env,
           to_char(min(zeit) AT TIME ZONE 'Europe/Berlin', 'YYYY-MM-DD') AS von,
           to_char(max(zeit) AT TIME ZONE 'Europe/Berlin', 'YYYY-MM-DD') AS bis, count(*) AS n
      FROM t WHERE tss_id IS NOT NULL GROUP BY tss_id ORDER BY min(zeit)");
$w['tabelle_tss_historie'] = zeilen(array_map(fn($r) => [
    $r['tss_id'], $r['client_sn'] ?? '–', $r['env'] ?? '–', datum_de($r['von']), datum_de($r['bis']), $r['n'],
], $historie));
$journalAktuell = null;
foreach ($historie as $r) if ($r['tss_id'] === ($cfg['tse_id'] ?? '')) $journalAktuell = $r;

$w['tabelle_belegarten'] = zeilen(array_map(fn($r) => [$r['gv_typ'] ?: '(ohne)', $r['n']], sql_alle($db, "$journalCte
    SELECT coalesce(gv_typ, '') AS gv_typ, count(*) AS n FROM t WHERE state = 'FINISHED' GROUP BY 1 ORDER BY 2 DESC")));

$journalJahre = sql_alle($db, "$journalCte
    SELECT coalesce(extract(year FROM zeit AT TIME ZONE 'Europe/Berlin')::text, 'unbekannt') AS jahr,
           count(*) FILTER (WHERE state = 'FINISHED') AS fertig,
           count(*) FILTER (WHERE state = 'CANCELLED') AS abgebrochen,
           count(*) FILTER (WHERE state NOT IN ('FINISHED','CANCELLED') OR state IS NULL) AS offen
      FROM t GROUP BY 1 ORDER BY 1");
$w['tabelle_journal_jahre'] = zeilen(array_map(fn($r) => [$r['jahr'], $r['fertig'], $r['abgebrochen'], $r['offen']], $journalJahre));
$offeneTx = array_sum(array_column($journalJahre, 'offen'));

// Zahlungen je Jahr: gleiche Regeln wie steuerberater_uebersicht.php
$zahlungen = sql_alle($db, "
WITH fin AS (SELECT DISTINCT transaction_id FROM vs_transaction WHERE json->>'state' = 'FINISHED'),
z AS (SELECT extract(year FROM b.datum)::int AS jahr, coalesce(b.typ, '') IN ('U', 'Ü') AS ueberweisung,
             f.transaction_id IS NOT NULL AS signiert, b.betrag
        FROM vs_bezahlt b LEFT JOIN fin f USING (transaction_id))
SELECT jahr, count(*) AS n,
       count(*) FILTER (WHERE ueberweisung) AS ueb,
       count(*) FILTER (WHERE NOT ueberweisung) AS pflichtig,
       count(*) FILTER (WHERE NOT ueberweisung AND signiert) AS sig,
       count(*) FILTER (WHERE NOT ueberweisung AND NOT signiert) AS ohne,
       coalesce(sum(betrag) FILTER (WHERE NOT ueberweisung AND NOT signiert), 0) AS brutto_ohne
  FROM z WHERE jahr >= " . ZAHLUNGEN_AB . " GROUP BY jahr ORDER BY jahr");
$w['zahlungen_ab'] = (string)ZAHLUNGEN_AB;
$w['tabelle_zahlungen'] = zeilen(array_map(fn($r) => [
    $r['jahr'], $r['n'], $r['ueb'], $r['pflichtig'], $r['sig'], $r['ohne'], euro($r['brutto_ohne']),
], $zahlungen));
$ohneSignatur = array_sum(array_column($zahlungen, 'ohne'));

$abschluesse = sql_alle($db, "
SELECT extract(year FROM datum)::int AS jahr, count(*) AS n,
       count(*) FILTER (WHERE storno = '1') AS storno,
       count(*) FILTER (WHERE storno <> '1' AND coalesce(dsfinvk_closing_id, '') <> '') AS eingereicht,
       count(*) FILTER (WHERE storno <> '1') AS gueltig,
       to_char(min(datum), 'YYYY-MM-DD') AS von, to_char(max(datum), 'YYYY-MM-DD') AS bis
  FROM vs_kasse GROUP BY 1 ORDER BY 1");
$w['tabelle_kassenabschluesse'] = zeilen(array_map(fn($r) => [
    $r['jahr'], $r['n'], $r['storno'], $r['eingereicht'] . ' von ' . $r['gueltig'], datum_de($r['von']), datum_de($r['bis']),
], $abschluesse));
$nichtEingereicht = array_sum(array_column($abschluesse, 'gueltig')) - array_sum(array_column($abschluesse, 'eingereicht'));

$exp = sql_alle($db, "SELECT count(*) AS n, to_char(max(date_start), 'YYYY-MM-DD') AS von_letzt,
        (SELECT to_char(date_end, 'YYYY-MM-DD') FROM vs_dsfinvk_export ORDER BY time_creation DESC LIMIT 1) AS bis_letzt,
        (SELECT to_char(date_start, 'YYYY-MM-DD') FROM vs_dsfinvk_export ORDER BY time_creation DESC LIMIT 1) AS start_letzt,
        to_char(to_timestamp(max(time_creation)), 'YYYY-MM-DD') AS am
      FROM vs_dsfinvk_export")[0];
$w['dsfinvk_exporte'] = (int)$exp['n'] === 0 ? 'keine'
    : $exp['n'] . ', zuletzt am ' . datum_de($exp['am']) . ' für ' . datum_de($exp['start_letzt']) . ' bis ' . datum_de($exp['bis_letzt']);

$ben = sql_alle($db, "SELECT count(*) AS n, count(*) FILTER (WHERE can_view_umsatz = '1') AS umsatz
      FROM vs_user WHERE austritt IS NULL OR austritt > current_date")[0];
$w['benutzer_aktiv'] = $ben['n'];
$w['benutzer_umsatz'] = $ben['umsatz'];

$mig = sql_alle($db, "SELECT count(*) AS n, max(applied_at) AS zuletzt FROM vs_migration_log")[0];
$w['migrationen'] = (int)$mig['n'] === 0 ? 'bisher keine protokolliert'
    : $mig['n'] . ' Änderungen protokolliert, zuletzt am ' . date('d.m.Y', (int)$mig['zuletzt']);

// ---------------------------------------------------------------- Stand bei Fiskaly
foreach (['tss_seriennummer', 'tss_bsi_id', 'tss_status', 'tss_umgebung', 'tss_angelegt', 'tss_zertifikat_bis',
          'client_seriennummer', 'client_status', 'dsfinvk_kasse'] as $k) $w[$k] = '–';
if ($journalAktuell) {
    $w['tss_seriennummer'] = $journalAktuell['tss_sn'] ?? '–';
    $w['client_seriennummer'] = $journalAktuell['client_sn'] ?? '–';
    $w['tss_umgebung'] = $journalAktuell['env'] ?? '–';
}
$w['fiskaly_hinweis'] = '';
$tse = TseClient::standard();
if (!$tse->config()->aktiv()) {
    $w['fiskaly_hinweis'] = 'In Vetsoft ist keine TSE eingetragen; die Kasse läuft ohne Signatur.';
} elseif (cli_option('ohne-fiskaly') !== null) {
    $w['fiskaly_hinweis'] = '*Fiskaly wurde bei der Erstellung nicht abgefragt; die Angaben stammen aus dem TSE-Journal.*';
} else {
    try {
        $token = $tse->token();
        $http = new CurlHttpClient();
        $c = $tse->config();
        $tss = $http->request('GET', $c->apiUrl . '/tss/' . $c->tssId, null, $token);
        if ($tss->ok()) {
            $d = $tss->json();
            $w['tss_seriennummer'] = $d['serial_number'] ?? $w['tss_seriennummer'];
            $w['tss_status'] = $d['state'] ?? '–';
            $w['tss_umgebung'] = $d['_env'] ?? $w['tss_umgebung'];
            $w['tss_angelegt'] = datum_de(isset($d['time_creation']) ? date('Y-m-d', (int)$d['time_creation']) : null)
                . ' / ' . datum_de(isset($d['time_init']) ? date('Y-m-d', (int)$d['time_init']) : null);
            $w['tss_bsi_id'] = $d['bsi_certification_id'] ?? '–';
            // Fiskaly liefert das Zertifikat als Base64-DER ohne PEM-Kopf
            $pem = isset($d['certificate']) && !str_contains($d['certificate'], 'BEGIN')
                ? "-----BEGIN CERTIFICATE-----\n" . chunk_split($d['certificate'], 64, "\n") . "-----END CERTIFICATE-----\n"
                : ($d['certificate'] ?? '');
            $zert = $pem !== '' ? openssl_x509_parse($pem) : false;
            if ($zert && isset($zert['validTo_time_t'])) $w['tss_zertifikat_bis'] = date('d.m.Y', $zert['validTo_time_t']);
        } else {
            $w['fiskaly_hinweis'] .= 'TSS-Abfrage bei Fiskaly fehlgeschlagen: ' . $tss->fehlertext() . ' ';
        }
        $cl = $http->request('GET', $c->apiUrl . '/tss/' . $c->tssId . '/client/' . $c->clientId, null, $token);
        if ($cl->ok()) {
            $d = $cl->json();
            $w['client_seriennummer'] = $d['serial_number'] ?? $w['client_seriennummer'];
            $w['client_status'] = $d['state'] ?? '–';
        } else {
            $w['fiskaly_hinweis'] .= 'Client-Abfrage bei Fiskaly fehlgeschlagen: ' . $cl->fehlertext() . ' ';
        }
    } catch (Throwable $e) {
        $w['fiskaly_hinweis'] .= 'Fiskaly nicht erreichbar: ' . $e->getMessage() . ' ';
    }
    $ds = DsfinvkClient::standard();
    [$dtoken, $fehler] = $ds->token();
    if ($dtoken !== null) {
        [$code, $d] = $ds->call('GET', '/cash_registers/' . $ds->clientId(), $dtoken);
        $w['dsfinvk_kasse'] = match (true) {
            $code === 200 => 'ja' . (isset($d['brand']) ? ' (' . $d['brand'] . ', ' . ($d['model'] ?? '') . ')' : ''),
            $code === 404 => 'nein',
            default => "unbekannt (HTTP $code)",
        };
    } else {
        $w['fiskaly_hinweis'] .= $fehler . ' ';
    }
    if ($w['fiskaly_hinweis'] !== '') $w['fiskaly_hinweis'] = '*' . trim($w['fiskaly_hinweis']) . '*';
}

// ---------------------------------------------------------------- Angaben der Praxis einsetzen
$chronik = [];
foreach ((array)($angaben['chronik'] ?? []) as $e) {
    $e = trim((string)$e);
    if ($e === '') continue;
    $chronik[] = preg_match('/^(\d{4}-\d{2}-\d{2})\s*:\s*(.*)$/s', $e, $m) ? [datum_de($m[1]), $m[2]] : ['', $e];
}
$w['tabelle_chronik'] = $chronik ? zeilen($chronik) : '| ' . FEHLT . ' | |';
unset($angaben['chronik']);

$altlastenAuto = $ohneSignatur > 0 || $offeneTx > 0 || $nichtEingereicht > 0 || count($historie) > 1;
$altlasten = match (strtolower(trim((string)($angaben['altlasten'] ?? '')))) {
    'ja', '1' => true, 'nein', '0' => false, default => $altlastenAuto,
};
unset($angaben['altlasten']);

foreach ($angaben as $k => $v) {
    if (is_array($v)) continue;
    // Zeilenumbrüche der Praxis bleiben erhalten (außer vor Listen und Leerzeilen)
    $v = preg_replace('/\r?\n(?!\s*(?:-\s|\d+\.\s|\r?\n|$))/', "<br>\n", trim((string)$v));
    if ($v !== '') $w[$k] = $v; // Praxisangabe hat Vorrang (z. B. eigener praxis_absender)
}

// ---------------------------------------------------------------- Vorlage füllen
$vorlage = file_get_contents(__DIR__ . '/verfahrensdoku-vorlage.md');
$vorlage = preg_replace_callback('/<!-- wenn:(\w+) -->\n?(.*?)<!-- ende:\1 -->\n?/s',
    fn($m) => ($m[1] === 'altlasten' ? $altlasten : false) ? $m[2] : '', $vorlage);
$fehlend = [];
$md = preg_replace_callback('/\{\{(\w+)\}\}/', function ($m) use ($w, &$fehlend) {
    $v = $w[$m[1]] ?? '';
    if ($v === '') {
        if (in_array($m[1], OPTIONAL, true)) return '';
        $fehlend[$m[1]] = true;
        return FEHLT;
    }
    return $v;
}, $vorlage);

// ---------------------------------------------------------------- Markdown → HTML (nur was die Vorlage braucht)
function inline_html(string $s): string
{
    $s = htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $s = str_replace(['&lt;br&gt;', FEHLT], ['<br>', '<mark>' . FEHLT . '</mark>'], $s);
    $s = preg_replace('/`([^`]+)`/', '<code>$1</code>', $s);
    $s = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $s);
    $s = preg_replace('/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])/s', '<em>$1</em>', $s);
    return str_replace('\\|', '|', $s);
}

function md_zu_html(string $md): string
{
    $html = [];
    $absatz = [];
    $liste = null; // 'ul' | 'ol'
    $tabelle = [];
    $flush = function () use (&$html, &$absatz, &$liste, &$tabelle) {
        if ($absatz) {
            $html[] = '<p>' . inline_html(implode("\n", $absatz)) . '</p>';
            $absatz = [];
        }
        if ($liste) {
            $html[] = "</$liste>";
            $liste = null;
        }
        if ($tabelle) {
            $kopf = array_shift($tabelle);
            array_shift($tabelle); // Trennzeile
            $t = '<table>';
            if (array_filter($kopf, fn($c) => $c !== '')) {
                $t .= '<thead><tr>' . implode('', array_map(fn($c) => '<th>' . inline_html($c) . '</th>', $kopf)) . '</tr></thead>';
            }
            $t .= '<tbody>';
            foreach ($tabelle as $z) $t .= '<tr>' . implode('', array_map(fn($c) => '<td>' . inline_html($c) . '</td>', $z)) . '</tr>';
            $html[] = $t . '</tbody></table>';
            $tabelle = [];
        }
    };
    $zellen = fn(string $z) => array_map('trim', preg_split('/(?<!\\\\)\|/', trim(trim($z), '|')));
    foreach (explode("\n", $md) as $zeile) {
        $t = rtrim($zeile);
        if ($t === '') { $flush(); continue; }
        if (str_starts_with(ltrim($t), '|')) {
            if (!$tabelle) $flush();
            $tabelle[] = $zellen($t);
            continue;
        }
        if ($tabelle) $flush();
        if (preg_match('/^(#{1,4})\s+(.*)$/', $t, $m)) {
            $flush();
            $n = strlen($m[1]);
            $html[] = "<h$n>" . inline_html($m[2]) . "</h$n>";
        } elseif ($t === '---') {
            $flush();
            $html[] = '<hr>';
        } elseif (preg_match('/^(-|\d+\.)\s+(.*)$/', $t, $m)) {
            $typ = $m[1] === '-' ? 'ul' : 'ol';
            if ($absatz || ($liste && $liste !== $typ)) $flush();
            if (!$liste) { $html[] = "<$typ>"; $liste = $typ; }
            $html[] = '<li>' . inline_html($m[2]);
        } elseif ($liste && preg_match('/^\s+\S/', $t)) {
            $html[count($html) - 1] .= ' ' . inline_html(trim($t));
        } else {
            if ($liste) $flush();
            $absatz[] = $t;
        }
    }
    $flush();
    return implode("\n", $html);
}

$titel = 'Verfahrensdokumentation Kassensystem';
$html = '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title>' . $titel . '</title><style>
body{font-family:"Segoe UI",Arial,sans-serif;font-size:10.5pt;line-height:1.45;color:#222;max-width:820px;margin:2em auto;padding:0 1em}
h1{font-size:20pt;margin-bottom:.2em}h2{font-size:14pt;border-bottom:1px solid #999;padding-bottom:.15em;margin-top:1.8em;page-break-after:avoid}
h3{font-size:11.5pt;margin-top:1.3em;page-break-after:avoid}
table{border-collapse:collapse;width:100%;margin:.6em 0 1em;page-break-inside:avoid}
th,td{border:1px solid #bbb;padding:.25em .5em;text-align:left;vertical-align:top;overflow-wrap:anywhere}th{background:#eee}
td:first-child{white-space:nowrap}code{font-size:9.5pt;background:#f3f3f3;padding:0 .2em;word-break:break-all}
strong{font-weight:600}mark{background:#ffe680;padding:0 .2em}hr{margin:2.5em 0 1em}
@media print{body{margin:0;max-width:none}@page{size:A4;margin:18mm 16mm}}
</style></head><body>' . "\n" . md_zu_html($md) . "\n</body></html>\n";

$basis = $ausgabe . '/verfahrensdoku_' . $w['datenbank'] . '_' . date('Y-m-d');
file_put_contents("$basis.md", $md);
file_put_contents("$basis.html", $html);

echo "Geschrieben:\n  $basis.md\n  $basis.html\n";
echo "Abschnitt Altlasten: " . ($altlasten ? 'enthalten' : 'weggelassen') . ($altlastenAuto ? ' (automatisch: ja)' : ' (automatisch: nein)') . "\n";
if ($w['fiskaly_hinweis'] !== '') echo "Fiskaly: " . strip_tags(trim($w['fiskaly_hinweis'], '*')) . "\n";
if ($fehlend) {
    echo "Noch zu ergänzen in $angabenDatei:\n  " . implode(', ', array_keys($fehlend)) . "\n";
}
