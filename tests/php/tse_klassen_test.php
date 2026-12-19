<?php
/*
 * Unit-Tests der TSE-Klassen (vs/vs_lib/Tse) und der Kassen-Services
 * (vs/vs_lib/Kasse) - ohne Netz und ohne Datenbank (FakeHttp, FakeDb,
 * SkriptDb). Aufruf ueber
 * tests/test_tse_klassen.py; Ausgabe JSON {"ok": n, "fehler": [...]}.
 */
error_reporting(E_ALL);
set_error_handler(static function ($nr, $text, $datei, $zeile) {
    throw new ErrorException($text, 0, $nr, $datei, $zeile);
});

define('tse_id', 'tss-0000');
define('client_id', 'client-0000');
putenv('FISKALY_API_KEY=key');
putenv('FISKALY_API_SECRET=secret');

require __DIR__ . '/../../vs/vs_lib/tse_lib.php';
require __DIR__ . '/../../vs/vs_lib/dsfinvk_lib.php';

use Vetsoft\Dsfinvk\ClosingBuilder;
use Vetsoft\Dsfinvk\DsfinvkClient;
use Vetsoft\Dsfinvk\Nachreichung;
use Vetsoft\Tse\OffeneTransaktionen;
use Vetsoft\Kasse\KasseFehler;
use Vetsoft\Kasse\KassenbuchungService;
use Vetsoft\Kasse\SammelzahlungService;
use Vetsoft\Kasse\TseBuchung;
use Vetsoft\Kasse\ZahlungService;
use Vetsoft\Tse\HttpClient;
use Vetsoft\Tse\HttpResponse;
use Vetsoft\Tse\Money;
use Vetsoft\Tse\PaymentType;
use Vetsoft\Tse\Receipt;
use Vetsoft\Tse\TokenProvider;
use Vetsoft\Tse\TseClient;
use Vetsoft\Tse\TseConfig;
use Vetsoft\Tse\TseException;
use Vetsoft\Tse\TseRegeln;
use Vetsoft\Tse\Uuid;

final class FakeHttp implements HttpClient
{
    public array $aufrufe = [];
    /** @var array<callable|HttpResponse> */
    public array $antworten = [];
    /** closing_ids, die wie Abschluesse der frueheren Oberflaeche aussehen (metadata a:b) */
    public array $altAbschluesse = [];
    public string $abschlussClient = client_id;

    public function request(string $method, string $url, ?string $body, ?string $token = null): HttpResponse
    {
        if ($method === 'GET' && preg_match('#/cash_point_closings/([^/?]+)$#', $url, $m)) {
            // Abschluss-Abfrage (Sicherung vor dem Loeschen) - verbraucht keine vorbereitete Antwort
            return new HttpResponse(200, json_encode(['closing_id' => $m[1], 'client_id' => $this->abschlussClient, 'metadata' => in_array($m[1], $this->altAbschluesse, true) ? ['a' => 'b'] : null]));
        }
        $this->aufrufe[] = compact('method', 'url', 'body', 'token');
        if (str_ends_with($url, '/auth') && !$this->antworten) {
            return new HttpResponse(200, '{"access_token":"tok-123456789"}');
        }
        $a = array_shift($this->antworten);
        if ($a === null && $method === 'GET' && preg_match('#/tx/([^?]+)$#', $url, $m)) {
            // Standard beim Abfragen: bei Fiskaly noch offen (nur gestartet)
            return new HttpResponse(200, json_encode(['_id' => $m[1], 'latest_revision' => 1, 'state' => 'ACTIVE']));
        }
        if ($a === null) {
            // Standard: Fiskaly bestaetigt die Transaktion
            preg_match('#/tx/([^?]+)\?tx_revision=(\d)#', $url, $m);
            $data = json_decode((string)$body, true);
            return new HttpResponse(200, json_encode(['_id' => $m[1], 'latest_revision' => (int)$m[2], 'state' => $data['state'] ?? '']));
        }
        return is_callable($a) ? $a($method, $url, $body) : $a;
    }
}

final class FakeDb
{
    public array $inserts = [];
    public int $spalten = 4;
    private ?array $zeile = null;

    public function query($sql) { $this->zeile = [$this->spalten]; }
    public function query_params($sql, $params) { $this->inserts[] = [$sql, $params]; }
    public function fetch_row() { $z = $this->zeile; $this->zeile = null; return $z; }
    public function free_result() {}
}

// Fake-DB fuer die Services: Antworten je SQL-Muster (erstes passendes
// Regex gewinnt), INSERT ... RETURNING liefert fortlaufende IDs, alle
// Aufrufe werden mitgeschrieben.
final class SkriptDb
{
    public array $sql = [];
    public $result = true;
    private array $zeilen = [];
    private int $naechsteId = 100;

    /** @param array<string, array|callable> $antworten Regex => Zeilen oder fn(params) => Zeilen */
    public function __construct(public array $antworten = [])
    {
        $this->antworten += ["/information_schema.columns WHERE table_name = 'vs_transaction'/" => [[4]]];
    }

    public function query($sql) { $this->query_params($sql, []); }

    public function query_params($sql, $params)
    {
        $this->sql[] = [$sql, $params];
        $this->zeilen = [];
        foreach ($this->antworten as $muster => $antwort) {
            if (preg_match($muster, $sql)) {
                $this->zeilen = is_callable($antwort) ? $antwort($params) : $antwort;
                return;
            }
        }
        if (str_contains($sql, 'RETURNING')) {
            $this->zeilen = [[$this->naechsteId++]];
        }
    }

    public function fetch_row() { return array_shift($this->zeilen) ?? false; }
    public function free_result() {}

    /** Alle Aufrufe, deren SQL das Stueck enthaelt. */
    public function aufrufe(string $stueck): array
    {
        return array_values(array_filter($this->sql, fn($a) => str_contains($a[0], $stueck)));
    }
}

function statik_zuruecksetzen(): void
{
    foreach ([[TseBuchung::class, 'spalten', []], [\Vetsoft\Tse\TransactionJournal::class, 'bezugsSpalten', null]] as [$k, $p, $w]) {
        (new ReflectionProperty($k, $p))->setValue(null, $w);
    }
}

function belege(FakeHttp $http): array
{
    // finish-Aufrufe (Revision 2, nicht CANCELLED) -> [Body-Array]
    $r = [];
    foreach ($http->aufrufe as $a) {
        $b = json_decode((string)$a['body'], true);
        if (str_ends_with($a['url'], '?tx_revision=2') && ($b['state'] ?? '') === 'FINISHED') $r[] = $b;
    }
    return $r;
}

$ok = 0;
$fehler = [];
function pruefe(string $name, bool $bedingung, $info = null): void
{
    global $ok, $fehler;
    if ($bedingung) {
        $ok++;
    } else {
        $fehler[] = $name . ($info !== null ? ': ' . json_encode($info, JSON_UNESCAPED_UNICODE) : '');
    }
}

function neuer_client(FakeHttp $http): TseClient
{
    return new TseClient(TseConfig::fromEnvironment(), $http);
}

// Beleg-Bodies ueber die Klassen (vorher neu_receipt_body()/_null_vat()).
function neu_receipt_body($state, $a, $b, $p, $type, $meta = null)
{
    return TseClient::finishBody(client_id, Receipt::sale(Money::fromEuro($a), Money::fromEuro($b), Money::fromEuro($p), PaymentType::from($type)), $meta, $state);
}
function neu_null_vat_body($state, $amount, $type, $meta = null)
{
    return TseClient::finishBody(client_id, Receipt::cashMovement(Money::fromEuro($amount), PaymentType::from($type)), $meta, $state);
}
function kassenbuchung($db): KassenbuchungService
{
    return new KassenbuchungService($db, tse_buchung($db));
}

// Referenz: Beleg-Body wie vor Phase 2 (tse_lib.php, Stand Phase 0).
function alt_receipt_body($state, $a, $b, $p, $type, $meta = null)
{
    $body = ['state' => $state, 'client_id' => client_id, 'schema' => ['standard_v1' => ['receipt' => [
        'receipt_type' => 'RECEIPT',
        'amounts_per_vat_rate' => [
            ['vat_rate' => 'NORMAL', 'amount' => number_format((float)$a, 2, '.', '')],
            ['vat_rate' => 'REDUCED_1', 'amount' => number_format((float)$b, 2, '.', '')],
        ],
        'amounts_per_payment_type' => [
            ['payment_type' => $type, 'amount' => number_format((float)$p, 2, '.', ''), 'currency_code' => 'EUR'],
        ],
    ]]]];
    if ($meta !== null) $body['metadata'] = $meta;
    return $body;
}
function alt_null_vat_body($state, $amount, $type, $meta = null)
{
    $body = ['state' => $state, 'client_id' => client_id, 'schema' => ['standard_v1' => ['receipt' => [
        'receipt_type' => 'RECEIPT',
        'amounts_per_vat_rate' => [['vat_rate' => 'NULL', 'amount' => number_format((float)$amount, 2, '.', '')]],
        'amounts_per_payment_type' => [['payment_type' => $type, 'amount' => number_format((float)$amount, 2, '.', ''), 'currency_code' => 'EUR']],
    ]]]];
    if ($meta !== null) $body['metadata'] = $meta;
    return $body;
}

try {
    tse_client(neuer_client(new FakeHttp()));

    // --- Beleg-Bodies bitgleich zum alten Code -------------------------
    $betraege = [0, 0.0, -0.0, 1, 12.5, 12.345, 1.005, -2.675, 99999.99, -150.4, '10.10', '7', 0.1 + 0.2, 1e-9, null];
    foreach ($betraege as $x) {
        foreach ($betraege as $y) {
            $neu = json_encode(neu_receipt_body('FINISHED', $x, $y, (float)$x + (float)$y, 'CASH'));
            $alt = json_encode(alt_receipt_body('FINISHED', $x, $y, (float)$x + (float)$y, 'CASH'));
            pruefe("receipt_body($x,$y)", $neu === $alt, [$neu, $alt]);
        }
        $neu = json_encode(neu_null_vat_body('FINISHED', $x, 'NON_CASH'));
        $alt = json_encode(alt_null_vat_body('FINISHED', $x, 'NON_CASH'));
        pruefe("null_vat_body($x)", $neu === $alt, [$neu, $alt]);
    }
    $meta = ['Teilzahlung' => 'j', 'Basistransaktion' => 'abc'];
    pruefe('receipt_body mit Metadata',
        json_encode(neu_receipt_body('FINISHED', -5, 0, -5, 'CASH', $meta)) === json_encode(alt_receipt_body('FINISHED', -5, 0, -5, 'CASH', $meta)));

    // --- Money -----------------------------------------------------------
    pruefe('Money 12.345', Money::fromEuro(12.345)->toFiskaly() === '12.35');
    pruefe('Money -0.5', Money::fromEuro(-0.5)->toFiskaly() === '-0.50' && Money::fromEuro(-0.5)->cent === -50);
    pruefe('Money plus/negate', Money::fromEuro(1.1)->plus(Money::fromEuro(2.2))->negate()->toFiskaly() === '-3.30');
    pruefe('Money null', Money::fromEuro(null)->isZero());

    // --- Zahlart (bewusst unveraendert, Karte = CASH bis Phase 3) --------
    pruefe('Zahlart B', tse_buchung(new FakeDb())->zahlart('B') === 'CASH');
    pruefe('Zahlart K', tse_buchung(new FakeDb())->zahlart('K') === 'CASH');
    pruefe('Zahlart U', tse_buchung(new FakeDb())->zahlart('U') === 'NON_CASH');
    pruefe('Zahlart leer', tse_buchung(new FakeDb())->zahlart('') === 'NON_CASH');

    // --- UUID ------------------------------------------------------------
    $u = Uuid::v4();
    pruefe('UUID v4 Format', (bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $u), $u);
    pruefe('UUID eindeutig', Uuid::v4() !== Uuid::v4());

    // --- Token -----------------------------------------------------------
    $http = new FakeHttp();
    $tp = new TokenProvider(TseConfig::fromEnvironment(), $http);
    pruefe('Token geholt', $tp->get() === 'tok-123456789');
    $tp->get();
    pruefe('Token gecacht (1x /auth)', count($http->aufrufe) === 1, count($http->aufrufe));
    pruefe('Auth-Body', json_decode($http->aufrufe[0]['body'], true) === ['api_key' => 'key', 'api_secret' => 'secret']);

    $http = new FakeHttp();
    $http->antworten[] = new HttpResponse(401, '{"error":"Unauthorized","message":"bad key"}');
    tse_client(neuer_client($http));
    pruefe('Token bei 401 = null', tse_buchung(new FakeDb())->token() === null);
    $http->antworten[] = new HttpResponse(401, '{"error":"Unauthorized","message":"bad key"}');
    try {
        (new TokenProvider(TseConfig::fromEnvironment(), $http))->get();
        pruefe('TokenProvider wirft', false);
    } catch (TseException $e) {
        pruefe('TokenProvider wirft', true);
    }

    // --- Start/Finish ----------------------------------------------------
    $http = new FakeHttp();
    $c = neuer_client($http);
    $tx = $c->start('tok');
    pruefe('start ok', $tx !== null && $tx->latestRevision === 1);
    pruefe('start URL rev 1', str_contains($http->aufrufe[0]['url'], '/tss/tss-0000/tx/' . $tx->id . '?tx_revision=1'), $http->aufrufe[0]['url']);
    pruefe('start Body', json_decode($http->aufrufe[0]['body'], true) === ['state' => 'ACTIVE', 'client_id' => 'client-0000']);
    pruefe('start Token', $http->aufrufe[0]['token'] === 'tok');
    $fin = $c->finish('tok', $tx->id, Receipt::cashMovement(Money::fromEuro(5)), null);
    pruefe('finish ok', $fin !== null && $fin->id === $tx->id && $fin->latestRevision === 2 && $fin->state === 'FINISHED');
    pruefe('finish URL rev 2', str_ends_with($http->aufrufe[1]['url'], $tx->id . '?tx_revision=2'));

    $http = new FakeHttp();
    $http->antworten[] = new HttpResponse(502, '<html><body>Bad Gateway</body></html>');
    $tx = neuer_client($http)->start('tok', $f);
    pruefe('start 502 ohne JSON', $tx === null && str_contains($f, 'Unexpected HTTP code: 502') && str_contains($f, 'Bad Gateway'), $f);

    $http = new FakeHttp();
    $http->antworten[] = new HttpResponse(0, null, 'Keine Verbindung zu Fiskaly: timeout');
    neuer_client($http)->start('tok', $f);
    pruefe('start Netzfehler', $f === 'Keine Verbindung zu Fiskaly: timeout', $f);

    $http = new FakeHttp();
    $c = neuer_client($http);
    $cx = $c->cancel('tok', 'tx-1');
    pruefe('cancel', $cx !== null && json_decode($http->aufrufe[0]['body'], true)['state'] === 'CANCELLED'
        && json_decode($http->aufrufe[0]['body'], true)['schema']['standard_v1']['receipt']['receipt_type'] === 'ABORT');

    // --- KassenbuchungService::signieren mit Journal ------------------------------
    $http = new FakeHttp();
    tse_client(neuer_client($http));
    $db = new FakeDb();
    $r = kassenbuchung($db)->signieren('4711', 'Privateinlage', 25.5);
    pruefe('cash_booking ok', $r['error'] === null && $r['transaction_id'] !== null, $r);
    pruefe('cash_booking 3 Aufrufe (auth, start, finish)', count($http->aufrufe) === 3, array_column($http->aufrufe, 'url'));
    pruefe('cash_booking Journal 2 Zeilen', count($db->inserts) === 2);
    [$sql0, $p0] = $db->inserts[0];
    [$sql1, $p1] = $db->inserts[1];
    pruefe('Journal Init-Zeile', $p0[3] === 'Init' && $p0[4] === '4711' && $p0[5] === 'kasseb' && $p0[6] === '4711' && $p0[8] === 'ACTIVE', $p0);
    pruefe('Journal Finish-Zeile', $p1[3] === 'Privateinlage' && $p1[2] === 2 && $p1[5] === 'kasseb' && $p1[8] === 'FINISHED', $p1);
    pruefe('Journal neue Spalten im SQL', str_contains($sql1, 'ref_typ'));
    $body = json_decode($http->aufrufe[2]['body'], true);
    pruefe('cash_booking Beleg', $body === alt_null_vat_body('FINISHED', 25.5, 'CASH'), $body);

    // Journal ohne Migration: nur alte Spalten
    $rf = new ReflectionProperty(\Vetsoft\Tse\TransactionJournal::class, 'bezugsSpalten');
    $rf->setValue(null, null);
    $db = new FakeDb();
    $db->spalten = 0;
    kassenbuchung($db)->signieren('4712', 'Privateinlage', 1);
    pruefe('Journal ohne Migration', !str_contains($db->inserts[0][0], 'ref_typ') && count($db->inserts[0][1]) === 5, $db->inserts[0]);
    $rf->setValue(null, null);

    // Fehler beim Finish: Fehlertext wie bisher, nur Init im Journal
    $http = new FakeHttp();
    $http->antworten = [new HttpResponse(200, '{"access_token":"tok-123456789"}'), null,
        new HttpResponse(400, '{"error":"Bad Request","message":"schema invalid"}')];
    tse_client(neuer_client($http));
    $db = new FakeDb();
    $r = kassenbuchung($db)->signieren('4713', 'Privateinlage', 1);
    pruefe('Finish-Fehlertext', $r['transaction_id'] === null && $r['error'] === 'TSE-Transaktion (Privateinlage) fehlgeschlagen: Unexpected HTTP code: 400 error: Bad Request message: schema invalid', $r);
    pruefe('Finish-Fehler: Init + Abbruch im Journal', count($db->inserts) === 2 && $db->inserts[1][1][3] === 'Abbruch' && $db->inserts[1][1][8] === 'CANCELLED', $db->inserts);
    $letzter = end($http->aufrufe);
    pruefe('Finish-Fehler: Fiskaly-Abbruch gesendet', json_decode($letzter['body'], true)['state'] === 'CANCELLED' && str_ends_with($letzter['url'], '?tx_revision=2'));

    // --- Phase 3: Regeln --------------------------------------------------
    $leer = new \Vetsoft\Tse\TseRegeln(null, 'ist');
    pruefe('ohne Stichtag: nichts korrigiert', !$leer->korrigiert('2030-01-01') && !$leer->neuesForderungsmodell('2030-01-01'));
    pruefe('ohne Stichtag: Karte CASH', $leer->zahlart('K')->value === 'CASH');
    $r = new \Vetsoft\Tse\TseRegeln('2026-12-01', 'ist');
    pruefe('vor Stichtag', !$r->korrigiert('2026-11-30') && $r->zahlart('K', '2026-11-30')->value === 'CASH');
    pruefe('ab Stichtag', $r->korrigiert('2026-12-01') && $r->zahlart('K', '2026-12-01')->value === 'NON_CASH' && $r->zahlart('B', '2026-12-01')->value === 'CASH');
    pruefe('ab Stichtag: Ueberweisung unbar', $r->zahlart('U', '2026-12-01')->value === 'NON_CASH');
    pruefe('Forderungsmodell braucht Versteuerung', !(new \Vetsoft\Tse\TseRegeln('2026-12-01', null))->neuesForderungsmodell('2026-12-02'));
    pruefe('Forderungsmodell ab Stichtag', $r->neuesForderungsmodell('2026-12-02'));

    // fromConfig: ungueltige Werte -> null
    $code = 'define("tse_stichtag", "2026-02-30"); define("versteuerung", "SOLL "); require "' . __DIR__ . '/../../vs/vs_lib/Tse/autoload.php"; $r = \Vetsoft\Tse\TseRegeln::fromConfig(); echo json_encode([$r->stichtag, $r->versteuerung]);';
    $aus = shell_exec('php -r ' . escapeshellarg($code));
    pruefe('fromConfig validiert', trim((string)$aus) === '[null,"soll"]', $aus);
    pruefe('Versteuerung aus Auswahl', TseRegeln::versteuerungAusConfig('0') === 'ist' && TseRegeln::versteuerungAusConfig('1') === 'soll'
        && TseRegeln::versteuerungAusConfig(' Ist') === 'ist' && TseRegeln::versteuerungAusConfig('') === null && TseRegeln::versteuerungAusConfig('2') === null);
    $code = 'define("tse_stichtag", "2026-11-20"); define("versteuerung", "1"); require "' . __DIR__ . '/../../vs/vs_lib/Tse/autoload.php"; echo \\Vetsoft\\Tse\\TseRegeln::fromConfig()->versteuerung;';
    pruefe('fromConfig Auswahl 1 = soll', trim((string)shell_exec('php -r ' . escapeshellarg($code))) === 'soll');

    // --- Phase 3: neue Belegarten -----------------------------------------
    $m = fn($x) => Money::fromEuro($x);
    $schema = fn(Receipt $rc) => json_encode($rc->toSchema());
    pruefe('Entstehung ist: Betrag 0, keine Zahlung',
        $schema(Receipt::forderungsentstehung($m(10), $m(2), 'ist')) === '{"receipt_type":"RECEIPT","amounts_per_vat_rate":[{"vat_rate":"NULL","amount":"0.00"}],"amounts_per_payment_type":[]}');
    pruefe('Entstehung soll: USt + Forderung, Summe 0',
        $schema(Receipt::forderungsentstehung($m(10), $m(2), 'soll')) === '{"receipt_type":"RECEIPT","amounts_per_vat_rate":[{"vat_rate":"NORMAL","amount":"10.00"},{"vat_rate":"REDUCED_1","amount":"2.00"},{"vat_rate":"NULL","amount":"-12.00"}],"amounts_per_payment_type":[]}');
    pruefe('Aufloesung ist: USt-Aufteilung + Zahlung',
        $schema(Receipt::forderungsaufloesung($m(5), $m(1), $m(6), PaymentType::NON_CASH, 'ist')) === $schema(Receipt::sale($m(5), $m(1), $m(6), PaymentType::NON_CASH)));
    pruefe('Aufloesung soll: nicht steuerbar',
        $schema(Receipt::forderungsaufloesung($m(5), $m(1), $m(6), PaymentType::CASH, 'soll')) === '{"receipt_type":"RECEIPT","amounts_per_vat_rate":[{"vat_rate":"NULL","amount":"6.00"}],"amounts_per_payment_type":[{"payment_type":"CASH","amount":"6.00","currency_code":"EUR"}]}');
    pruefe('Zahlart-Korrektur',
        $schema(Receipt::zahlartKorrektur(PaymentType::CASH, PaymentType::NON_CASH, $m(23.8))) === '{"receipt_type":"RECEIPT","amounts_per_vat_rate":[{"vat_rate":"NULL","amount":"0.00"}],"amounts_per_payment_type":[{"payment_type":"CASH","amount":"-23.80","currency_code":"EUR"},{"payment_type":"NON_CASH","amount":"23.80","currency_code":"EUR"}]}');

    // Storno: Beleg zuruecklesen und spiegeln
    $orig = Receipt::sale($m(10), $m(2.5), $m(12.5), PaymentType::NON_CASH);
    $zurueck = Receipt::fromSchema($orig->toSchema());
    pruefe('fromSchema Rundreise', $schema($zurueck) === $schema($orig));
    pruefe('negated', $schema($zurueck->negated()) === $schema(Receipt::sale($m(-10), $m(-2.5), $m(-12.5), PaymentType::NON_CASH)));
    pruefe('negated Entstehung ohne Zahlung', $schema(Receipt::forderungsentstehung($m(1), $m(0), 'ist')->negated()) === $schema(Receipt::forderungsentstehung($m(1), $m(0), 'ist')));

    // Ohne TSE-Konfiguration: keine Aufrufe
    $http = new FakeHttp();
    tse_client(new TseClient(new TseConfig('', '', 'k', 's'), $http));
    $r = kassenbuchung(new FakeDb())->signieren('1', 'Privateinlage', 1);
    pruefe('ohne TSE: nichts tun', $r === ['transaction_id' => null, 'error' => null] && count($http->aufrufe) === 0);

    // =====================================================================
    // Phase 4: Services (Fake-HTTP + SkriptDb)
    // =====================================================================
    $summiert = [];
    $summe = function ($db, $id) use (&$summiert) { $summiert[] = (int)$id; };
    $zahlungDb = fn(array $extra = []) => new SkriptDb($extra + [
        '/FROM vs_v_rechnung WHERE rechnung_id/' => [[100, 'R-1', 0, 100]],
        '/SELECT behandlung_id FROM vs_behandlung WHERE rechnung_id/' => [[11]],
        '/SELECT brutto, brutto_a, brutto_b, brutto_abgabemed FROM vs_behandlung/' => [[100, 80, 20, 0]],
        '/FROM vs_bezahlt WHERE behandlung_id = \$1$/' => [[0, 0, 0, 0]],
        '/information_schema.columns WHERE table_name = \$1/' => [],
    ]);
    $service = function (SkriptDb $db, FakeHttp $http, ?TseRegeln $regeln = null) use ($summe) {
        statik_zuruecksetzen();
        return new ZahlungService($db, new TseBuchung($db, neuer_client($http), $regeln ?? new TseRegeln(null, null)), $summe);
    };

    // gv_typ im neuen Modell
    pruefe('gvTypNeu Aufloesung', ZahlungService::gvTypNeu(['x', 'ist'], 10, 10) === 'Forderungsaufloesung');
    pruefe('gvTypNeu Umsatz', ZahlungService::gvTypNeu(null, 10.004, '10.00') === 'Umsatz');
    pruefe('gvTypNeu Entstehung', ZahlungService::gvTypNeu(null, 5, 10) === 'Forderungsentstehung');

    // Vollzahlung, altes Modell -> ein Beleg "Umsatz" mit USt-Split
    $http = new FakeHttp();
    $db = $zahlungDb();
    $summiert = [];
    $r = $service($db, $http)->zahlen(5, ['betrag' => 100, 'typ' => 'B', 'datum' => '2026-11-20'], 3);
    pruefe('zahlen: Antwort', $r === ['success' => true, 'rech_bez_id' => 100, 'tse_fehler' => null], $r);
    $b = belege($http);
    pruefe('zahlen: ein Umsatz-Beleg', count($b) === 1 && $b[0] === alt_receipt_body('FINISHED', 80, 20, 100, 'CASH'), $b);
    $bez = $db->aufrufe('INSERT INTO vs_bezahlt')[0][1];
    pruefe('zahlen: vs_bezahlt-Zeile', $bez[1] === 'B' && $bez[2] == 100 && $bez[3] == 80 && $bez[4] == 20 && $bez[7] === 11 && $bez[12] === 'Umsatz', $bez);
    pruefe('zahlen: transaction_id vermerkt', count($db->aufrufe('UPDATE vs_bezahlt SET transaction_id =')) === 1);
    pruefe('zahlen: Journal mit Bezug', ($j = $db->aufrufe('INSERT INTO vs_transaction')) && end($j)[1][3] === 'Umsatz' && end($j)[1][5] === 'rechnung' && end($j)[1][6] === 'R-1' && end($j)[1][7] === 11, $j);
    pruefe('zahlen: COMMIT + behandlung_summe', end($db->sql)[0] === 'COMMIT' && $summiert === [11]);

    // Teilzahlung, altes Modell -> negative Entstehung mit Zahlung + verknuepfte Aufloesung
    $http = new FakeHttp();
    $db = $zahlungDb();
    $service($db, $http)->zahlen(5, ['betrag' => 30, 'typ' => 'U'], 3);
    $b = belege($http);
    pruefe('Teilzahlung alt: 2 Belege', count($b) === 2, $b);
    pruefe('Teilzahlung alt: Entstehung negativ', $b[0] === alt_receipt_body('FINISHED', -80, -20, -100, 'NON_CASH'), $b[0] ?? null);
    $entstehung = array_values(array_filter($db->aufrufe('INSERT INTO vs_transaction'), fn($a) => $a[1][3] === 'Forderungsentstehung'));
    pruefe('Teilzahlung alt: Aufloesung verknuepft', count($entstehung) === 1
        && ($b[1]['metadata'] ?? null) === ['Teilzahlung' => 'j', 'Basistransaktion' => $entstehung[0][1][0]]
        && $b[1]['schema']['standard_v1']['receipt']['amounts_per_payment_type'][0]['amount'] === '30.00', $b[1] ?? null);

    // Betrag > offen -> 422, nichts gebucht
    try {
        $service($zahlungDb(), new FakeHttp())->zahlen(5, ['betrag' => 100.01, 'typ' => 'B'], 3);
        pruefe('zahlen 422', false);
    } catch (KasseFehler $e) {
        pruefe('zahlen 422', $e->status === 422 && $e->getMessage() === 'Betrag muss größer 0 und darf nicht größer als der offene Betrag (100,00 €) sein', $e->getMessage());
    }

    // TSE-Fehler -> ROLLBACK + 502 mit Text wie bisher; mit tse_ignorieren gebucht
    $fehlerHttp = function () {
        $h = new FakeHttp();
        $h->antworten = [new HttpResponse(200, '{"access_token":"tok-123456789"}'), null, new HttpResponse(400, '{"error":"Bad Request","message":"kaputt"}')];
        return $h;
    };
    $db = $zahlungDb();
    try {
        $service($db, $fehlerHttp())->zahlen(5, ['betrag' => 100, 'typ' => 'B'], 3);
        pruefe('zahlen TSE-Fehler 502', false);
    } catch (KasseFehler $e) {
        pruefe('zahlen TSE-Fehler 502', $e->status === 502 && $e->getMessage() === 'Zahlung nicht gebucht, TSE-Fehler: TSE-Transaktion (Umsatz) fehlgeschlagen: Unexpected HTTP code: 400 error: Bad Request message: kaputt', $e->getMessage());
        pruefe('zahlen TSE-Fehler ROLLBACK', end($db->sql)[0] === 'ROLLBACK' && count($db->aufrufe('SET tse_error')) === 1);
    }
    $db = $zahlungDb();
    $r = $service($db, $fehlerHttp())->zahlen(5, ['betrag' => 100, 'typ' => 'B', 'tse_ignorieren' => true], 3);
    pruefe('zahlen tse_ignorieren', $r['tse_fehler'] !== null && count($r['tse_fehler']) === 1 && end($db->sql)[0] === 'COMMIT', $r);

    // Ohne TSE: gebucht, keine Fiskaly-Aufrufe
    $http = new FakeHttp();
    $db = $zahlungDb();
    statik_zuruecksetzen();
    $r = (new ZahlungService($db, new TseBuchung($db, new TseClient(new TseConfig('', '', 'k', 's'), $http), new TseRegeln(null, null)), $summe))
        ->zahlen(5, ['betrag' => 100, 'typ' => 'B'], 3);
    pruefe('zahlen ohne TSE', $r['tse_fehler'] === null && count($http->aufrufe) === 0 && end($db->sql)[0] === 'COMMIT');

    // Neues Modell (ab Stichtag, Ist): Teilzahlung -> Entstehung ohne Zahlung + Aufloesung
    $http = new FakeHttp();
    $db = $zahlungDb([
        '/information_schema.columns WHERE table_name = \$1/' => [[1]],
        '/transaction_id_forderung IS NOT NULL LIMIT 1/' => [],
        "/gv_typ = 'Forderungsentstehung' AND tse_rnr = \\$1 LIMIT 1/" => [],
        '/SELECT b.transaction_id_forderung/' => [],
    ]);
    $service($db, $http, new TseRegeln('2026-01-01', 'ist'))->zahlen(5, ['betrag' => 30, 'typ' => 'K'], 3);
    $b = belege($http);
    pruefe('neu: 2 Belege', count($b) === 2, $b);
    pruefe('neu: Entstehung ohne Zahlung', ($b[0]['schema']['standard_v1']['receipt']['amounts_per_payment_type'] ?? null) === []
        && ($b[0]['metadata'] ?? null) === ['Forderung' => '100.00', 'versteuerung' => 'ist', 'Behandlung' => '11'], $b[0] ?? null);
    pruefe('neu: Aufloesung Karte unbar', $b[1]['schema']['standard_v1']['receipt'] === Receipt::sale(Money::fromEuro(30), Money::fromEuro(0), Money::fromEuro(30), PaymentType::NON_CASH)->toSchema()
        && $b[1]['metadata']['versteuerung'] === 'ist', $b[1] ?? null);
    pruefe('neu: transaction_id_forderung + gv_typ', count($db->aufrufe('SET transaction_id_forderung')) === 1
        && $db->aufrufe('INSERT INTO vs_bezahlt')[0][1][12] === 'Forderungsentstehung');

    // Zahlart-Umschaltung: Ueberweisung nicht umschaltbar
    try {
        $service(new SkriptDb(['/SELECT DISTINCT typ FROM vs_bezahlt/' => [['U']]]), new FakeHttp())->zahlartUmschalten(9);
        pruefe('switch_typ U 422', false);
    } catch (KasseFehler $e) {
        pruefe('switch_typ U 422', $e->status === 422 && str_starts_with($e->getMessage(), "Zahlweise 'U' kann hier nicht umgeschaltet werden"), $e->getMessage());
    }
    // vor dem Stichtag: nur typ umstellen, kein Beleg
    $http = new FakeHttp();
    $db = new SkriptDb(['/SELECT DISTINCT typ FROM vs_bezahlt/' => [['B']]]);
    $r = $service($db, $http)->zahlartUmschalten(9);
    pruefe('switch_typ B->K', $r === ['success' => true, 'typ' => 'K', 'korrektur_transaction_id' => null] && count($http->aufrufe) === 0
        && $db->aufrufe('UPDATE vs_bezahlt SET typ')[0][1] === ['K', 9], $r);

    // Storno-Status
    $st = $service(new SkriptDb(['/COUNT\(\*\) FROM vs_rech_bez/' => [[0]]]), new FakeHttp())->stornoStatus(5, 'R-1', '0');
    pruefe('stornoStatus einfach', $st['storno_typ'] === 'einfach' && $st['kann_stornieren'], $st);
    $st = $service(new SkriptDb(), new FakeHttp())->stornoStatus(5, 'R-1S', '0');
    pruefe('stornoStatus Stornorechnung', !$st['kann_stornieren'] && $st['storno_hinweis'] === 'Diese Rechnung ist bereits storniert.');
    $st = $service(new SkriptDb(['/COUNT\(\*\) FROM vs_rech_bez/' => [[2]], '/to_regclass/' => [['f']], '/FROM vs_v_rechnung/' => [[0]]]), new FakeHttp())->stornoStatus(5, 'R-1', '0');
    pruefe('stornoStatus mehrere Zahlungen vor Stichtag', !$st['kann_stornieren'] && str_contains($st['storno_hinweis'], 'mehreren Teilzahlungen'), $st);

    // Storno vor dem Stichtag: Gegenbuchung "Umsatz" mit negativen Betraegen
    $http = new FakeHttp();
    $db = new SkriptDb([
        '/FROM vs_rechnung WHERE rechnung_id = \$1 FOR UPDATE/' => [[7, 'R-1', '0']],
        '/COUNT\(\*\) FROM vs_rech_bez/' => [[1]],
        '/to_regclass/' => [['f']],
        '/FROM vs_v_rechnung/' => [[0]],
        '/FROM vs_bezahlt b LEFT JOIN vs_zahlweise/' => [['B', 'Bar', 50]],
        '/SELECT betrag, typ FROM vs_rech_bez/' => [[50, 'B']],
        '/SELECT DISTINCT behandlung_id FROM vs_bezahlt/' => [[11]],
        '/FROM vs_bezahlt WHERE rechnung_id = \$1 AND behandlung_id = \$2/' => [[50, 40, 10, 0]],
    ]);
    $r = $service($db, $http)->stornieren(5, false, 3, [1, 2, 3]);
    pruefe('Storno: Antwort', $r['success'] && $r['storno_rechnungnummer'] === 'R-1S' && $r['tse_fehler'] === null, $r);
    $b = belege($http);
    pruefe('Storno: negativer Umsatz-Beleg', count($b) === 1 && $b[0] === alt_receipt_body('FINISHED', -40, -10, -50, 'CASH'), $b);

    // Ausbuchung: Grund Pflicht
    try {
        $service(new SkriptDb(), new FakeHttp())->ausbuchen(5, ' x ', false, 3);
        pruefe('ausbuchen ohne Grund', false);
    } catch (KasseFehler $e) {
        pruefe('ausbuchen ohne Grund', $e->status === 422 && $e->getMessage() === 'Bitte einen Grund für die Ausbuchung angeben.');
    }

    // --- KassenbuchungService ----------------------------------------------
    pruefe('Bewegung Vorzeichen', KassenbuchungService::gvTypUndVorzeichen('Geldtransit ab', 5) === ['gv_typ' => 'Geldtransit', 'betrag' => -5.0]
        && KassenbuchungService::gvTypUndVorzeichen('Privateinlage', -5) === ['gv_typ' => 'Privateinlage', 'betrag' => 5.0]
        && KassenbuchungService::gvTypUndVorzeichen('Quatsch', 5) === null);
    $kasse = function (SkriptDb $db, FakeHttp $http) {
        statik_zuruecksetzen();
        return new KassenbuchungService($db, new TseBuchung($db, neuer_client($http), new TseRegeln(null, null)));
    };
    $http = new FakeHttp();
    $db = new SkriptDb();
    $id = $kasse($db, $http)->bewegungBuchen('2026-11-20', 'Privatentnahme', -12.5, 'x');
    pruefe('Bewegung gebucht', $id === 100 && belege($http)[0] === alt_null_vat_body('FINISHED', -12.5, 'CASH') && end($db->sql)[0] === 'COMMIT');
    try {
        $kasse(new SkriptDb(['/FROM vs_kasseb WHERE kasseb_id = \$1 FOR UPDATE/' => [[0, 'Zahlartkorrektur', '0']]]), new FakeHttp())->bewegungStornieren(4);
        pruefe('Storno Zahlartkorrektur 422', false);
    } catch (KasseFehler $e) {
        pruefe('Storno Zahlartkorrektur 422', $e->status === 422 && str_starts_with($e->getMessage(), 'Eine Zahlart-Korrektur'));
    }
    $http = new FakeHttp();
    $db = new SkriptDb(['/FROM vs_kasseb WHERE kasseb_id = \$1 FOR UPDATE/' => [[20, 'Privateinlage', '0']]]);
    $kasse($db, $http)->bewegungStornieren(4);
    pruefe('Bewegung storniert invertiert', belege($http)[0] === alt_null_vat_body('FINISHED', -20, 'CASH') && count($db->aufrufe('transaction_id_storno')) === 1);

    // Abschluss: Differenz + Anfangsbestand
    $http = new FakeHttp();
    $db = new SkriptDb([
        '/SELECT kasseb_id_anfangsbestand FROM vs_kasse/' => [[null]],
        '/SELECT ist, time_id FROM vs_kasse/' => [[50, 1000]],
        '/FROM vs_kasseb WHERE storno/' => [[-10]],
        "/FROM vs_bezahlt WHERE typ = 'B'/" => [[30]],
    ]);
    $a = $kasse($db, $http)->abschliessen(8, '20.11.2026', 2000, 75.0, 'AUTOTEST');
    $b = belege($http);
    pruefe('Abschluss', $a === ['differenz' => 5.0, 'kasseb_id_anfangsbestand' => 101]
        && count($b) === 2 && $b[0] === alt_null_vat_body('FINISHED', 5, 'CASH') && $b[1] === alt_null_vat_body('FINISHED', 75, 'CASH'), [$a, $b]);
    try {
        $kasse(new SkriptDb(['/SELECT kasseb_id_anfangsbestand FROM vs_kasse/' => [[null]], '/SELECT ist, time_id FROM vs_kasse/' => [[50, 1000]],
            '/FROM vs_kasseb WHERE storno/' => [[0]], "/FROM vs_bezahlt WHERE typ = 'B'/" => [[0]]]), new FakeHttp())->abschliessen(8, '20.11.2026', 2000, 0.0, '');
        pruefe('Abschluss Ist 0', false);
    } catch (KasseFehler $e) {
        pruefe('Abschluss Ist 0', $e->status === 422 && $e->getMessage() === 'Ist-Wert muss größer 0.00 sein');
    }

    // --- SammelzahlungService ----------------------------------------------
    $sammel = function (SkriptDb $db, FakeHttp $http, TseRegeln $regeln) use ($summe) {
        statik_zuruecksetzen();
        return new SammelzahlungService($db, new TseBuchung($db, neuer_client($http), $regeln), $summe);
    };
    $sammelDb = fn() => new SkriptDb([
        '/SUM\(b.offen\)/' => [[40]],
        '/SELECT brutto, brutto_a, brutto_b, brutto_abgabemed, offen FROM vs_behandlung/' => [[40, 30, 10, 0, 40]],
        '/SELECT SUM\(betrag\)/' => [[null, null, null, null]],
    ]);
    try {
        $sammel($sammelDb(), new FakeHttp(), new TseRegeln(null, null))->zahlen('bes', 1, null, null, 39.0, '2026-11-20', 'B', '0', 'x', 3, 1, false);
        pruefe('Sammelzahlung 409', false);
    } catch (KasseFehler $e) {
        pruefe('Sammelzahlung 409', $e->status === 409 && str_contains($e->getMessage(), '(40,00 €)'), $e->getMessage());
    }
    $http = new FakeHttp();
    $db = $sammelDb();
    $r = $sammel($db, $http, new TseRegeln(null, null))->zahlen('beh', 1, null, 11, 0.0, '2026-11-20', 'B', '0', 'x', 3, 1, false);
    pruefe('Sammelzahlung vor Stichtag: kein Beleg', $r === ['tse_fehler' => [], 'anzahl' => 1] && count($http->aufrufe) === 0
        && $db->aufrufe('INSERT INTO vs_bezahlt')[0][1][11] === null, $r);
    $http = new FakeHttp();
    $db = $sammelDb();
    $r = $sammel($db, $http, new TseRegeln('2026-01-01', null))->zahlen('beh', 1, null, 11, 0.0, '2026-11-20', 'K', '1', 'x', 3, 1, false);
    $b = belege($http);
    pruefe('Sammelzahlung ab Stichtag: Umsatz unbar', count($b) === 1 && $b[0] === alt_receipt_body('FINISHED', 30, 10, 40, 'NON_CASH')
        && $db->aufrufe("SET rechnung_id = '-1000'") && $db->aufrufe('INSERT INTO vs_bezahlt')[0][1][11] === 'Umsatz', $b);

    // =====================================================================
    // DSFinV-K (Vetsoft\Dsfinvk)
    // =====================================================================
    $geschlafen = [];
    $dsf = function (FakeHttp $http, string $key = 'key') use (&$geschlafen) {
        return new DsfinvkClient($http, $http, 'client-0000', $key, 'secret', DsfinvkClient::API_URL,
            function ($s) use (&$geschlafen) { $geschlafen[] = $s; });
    };
    pruefe('DSFinV-K ohne Key', $dsf(new FakeHttp(), '')->token() === [null, 'FISKALY_API_KEY/FISKALY_API_SECRET nicht gesetzt']);
    $http = new FakeHttp();
    $http->antworten = [new HttpResponse(200, '{"access_token":"d-tok"}')];
    pruefe('DSFinV-K Token', $dsf($http)->token() === ['d-tok', null] && $http->aufrufe[0]['url'] === 'https://dsfinvk.fiskaly.com/api/v1/auth'
        && json_decode($http->aufrufe[0]['body'], true) === ['api_key' => 'key', 'api_secret' => 'secret'] && $http->aufrufe[0]['token'] === null);
    $http = new FakeHttp();
    $http->antworten = [new HttpResponse(0, null, 'Could not resolve host')];
    pruefe('DSFinV-K Token Netzfehler', $dsf($http)->token() === [null, 'DSFinV-K-Authentifizierung fehlgeschlagen: Could not resolve host']);

    $http = new FakeHttp();
    $http->antworten = [new HttpResponse(200, '{"closing_id":"c-1"}')];
    $r = $dsf($http)->cashPointClosingEinreichen('d-tok', ['x' => 1]);
    pruefe('Einreichen', $r === ['c-1', null] && $http->aufrufe[0]['method'] === 'PUT'
        && preg_match('#/cash_point_closings/[0-9a-f-]{36}$#', $http->aufrufe[0]['url']) && $http->aufrufe[0]['body'] === '{"x":1}', [$r, $http->aufrufe]);
    $http = new FakeHttp();
    $http->antworten = [new HttpResponse(400, '{"message":"kaputt"}')];
    pruefe('Einreichen Fehler', $dsf($http)->cashPointClosingEinreichen('t', [])[1] === 'DSFinV-K-Einreichung fehlgeschlagen (HTTP 400): {"message":"kaputt"}');
    $http = new FakeHttp();
    $http->antworten = [new HttpResponse(204, '')];
    pruefe('Loeschen', $dsf($http)->cashPointClosingLoeschen('t', 'c-1') === null && $http->aufrufe[0]['body'] === null
        && str_ends_with($http->aufrufe[0]['url'], '/cash_point_closings/c-1') && $http->aufrufe[0]['method'] === 'DELETE');

    $http = new FakeHttp();
    $http->antworten = array_fill(0, 4, new HttpResponse(404, '{"code":"E_CASH_POINT_CLOSING_NOT_FOUND"}'));
    $geschlafen = [];
    $r = $dsf($http)->exportAusloesenMitRetry('t', '2026-11-01', '2026-11-20');
    pruefe('Export nicht gefunden + Retry', $r === [null, null, 'Für diesen Zeitraum liegen keine DSFinV-K-Abschlüsse vor.'] && count($http->aufrufe) === 4 && $geschlafen === [2, 2, 2, 2], [$r, $geschlafen]);
    $http = new FakeHttp();
    $http->antworten = [new HttpResponse(500, 'x'), new HttpResponse(200, '{"_id":"e-1","state":"PENDING"}')];
    $geschlafen = [];
    $r = $dsf($http)->exportAusloesenMitRetry('t', '2026-11-01', '2026-11-20');
    pruefe('Export zweiter Versuch', $r === ['e-1', 'PENDING', null] && $geschlafen === [2]
        && json_decode($http->aufrufe[1]['body'], true) === ['client_id' => 'client-0000', 'format' => 'zip', 'business_date_start' => '2026-11-01', 'business_date_end' => '2026-11-20'], $r);
    $http = new FakeHttp();
    $http->antworten = [new HttpResponse(200, '{"state":"COMPLETED"}'), new HttpResponse(200, "PK\x03\x04"), new HttpResponse(404, 'nix')];
    $c = $dsf($http);
    pruefe('Export Status/Download', $c->exportStatus('t', 'e-1') === ['COMPLETED', null] && $c->exportHerunterladen('t', 'e-1') === ["PK\x03\x04", null]
        && $c->exportHerunterladen('t', 'e-2') === [null, 'Download fehlgeschlagen (HTTP 404)'] && str_ends_with($http->aufrufe[1]['url'], '/exports/e-1/download'));

    // ClosingBuilder: Fenster (B8)
    $cb = fn(array $a, ?string $stichtag) => new ClosingBuilder(new SkriptDb($a), new TseRegeln($stichtag, null));
    pruefe('Fenster vor Stichtag', $cb([], '2026-11-20')->fenster(100, 200, '2026-11-19') === [100, 200]);
    pruefe('Fenster ohne Stichtag', $cb([], null)->fenster(100, 200, '2030-01-01') === [100, 200]);
    pruefe('Fenster ab Stichtag', $cb(['/to_char/' => [['2026-11-20']]], '2026-11-20')->fenster(100, 200, '2026-11-21') === [100, 200]);
    pruefe('Fenster Uebergang', $cb(['/to_char/' => [['2026-11-19']]], '2026-11-20')->fenster(100, 200, '2026-11-20') === [100, 200]);

    // ClosingBuilder: Aggregation
    $beleg = fn(array $vat, array $pay) => json_encode(['schema' => ['standard_v1' => ['receipt' => (new Receipt($vat, $pay))->toSchema()]]]);
    $zeilen = [
        ['t1', 'Umsatz', $beleg([[\Vetsoft\Tse\VatRate::NORMAL, Money::fromEuro(119)], [\Vetsoft\Tse\VatRate::REDUCED_1, Money::fromEuro(0)]], [[PaymentType::CASH, Money::fromEuro(119)]])],
        ['t2', 'Forderungsentstehung', $beleg([[\Vetsoft\Tse\VatRate::NULL, Money::zero()]], [])],
        ['t3', 'Forderungsaufloesung', $beleg([[\Vetsoft\Tse\VatRate::REDUCED_1, Money::fromEuro(10.7)]], [[PaymentType::NON_CASH, Money::fromEuro(10.7)]])],
        ['t4', 'Umsatz', $beleg([[\Vetsoft\Tse\VatRate::NORMAL, Money::fromEuro(-19)]], [[PaymentType::CASH, Money::fromEuro(-19)]])],
    ];
    $p = ClosingBuilder::payload($zeilen, 42, '2026-11-20', 'client-0000');
    pruefe('Payload Kopf', $p['cash_point_closing_export_id'] === 42 && $p['client_id'] === 'client-0000'
        && $p['head'] === ['export_creation_date' => 1795176000, 'first_transaction_export_id' => 't1', 'last_transaction_export_id' => 't4'], $p['head']);
    pruefe('Payload Geschaeftsvorfaelle', $p['cash_statement']['business_cases'] === [
        ['type' => 'Umsatz', 'amounts_per_vat_id' => [['incl_vat' => 100.0, 'excl_vat' => 84.03, 'vat' => 15.97, 'vat_definition_export_id' => 1]]],
        ['type' => 'Forderungsaufloesung', 'amounts_per_vat_id' => [['incl_vat' => 10.7, 'excl_vat' => 10.7, 'vat' => 0.0, 'vat_definition_export_id' => 7]]],
    ], $p['cash_statement']['business_cases']);
    pruefe('Payload Zahlung', $p['cash_statement']['payment'] === ['full_amount' => 110.7, 'cash_amount' => 100.0,
        'cash_amounts_by_currency' => [['currency_code' => 'EUR', 'amount' => 100.0]],
        'payment_types' => [['type' => 'Bar', 'currency_code' => 'EUR', 'amount' => 100.0], ['type' => 'Unbar', 'currency_code' => 'EUR', 'amount' => 10.7]]], $p['cash_statement']['payment']);

    // Einzelaufzeichnungen wie bei der frueheren Oberflaeche
    $bezug = ['export_id' => 'Bez_ID_7', 'typ' => 'K', 'benutzer' => 'sandra', 'name' => 'Müller', 'besitzer_id' => '42', 'rechnung_id' => 5, 'behandlung_id' => 9, 'rechnungnummer' => 'RE-1', 'storno' => false];
    $posten = [5 => [9 => [
        ['behposition_id' => 11, 'menge' => '2', 'typ' => 'L', 'brutto' => '60.00', 'netto' => '50.42', 'betragmwst' => '9.58', 'mwst' => '19', 'bezeichnung' => 'Impf&ung', 'text' => 'Bello #1'],
        ['behposition_id' => 12, 'menge' => '1', 'typ' => 'M', 'brutto' => '59.00', 'netto' => '49.58', 'betragmwst' => '9.42', 'mwst' => '19', 'bezeichnung' => 'Tablette', 'text' => 'Bello'],
    ]]];
    $e = ClosingBuilder::payload([$zeilen[0]], 43, '2026-11-20', 'client-0000', ['t1' => $bezug], $posten)['transactions'][0];
    pruefe('Einzelbeleg: Kopf', $e['head']['tx_id'] === 't1' && $e['head']['transaction_export_id'] === 'Bez_ID_7' && $e['head']['user'] === ['user_export_id' => 'sandra']
        && $e['head']['buyer'] === ['name' => 'M&uuml;ller', 'buyer_export_id' => '42', 'type' => 'Kunde'] && $e['security'] === ['tss_tx_id' => 't1'], $e['head']);
    pruefe('Einzelbeleg: Karte trotz CASH-Signatur', $e['data']['payment_types'] === [['type' => 'ECKarte', 'currency_code' => 'EUR', 'amount' => 119.0]], $e['data']['payment_types']);
    pruefe('Einzelbeleg: Positionen', count($e['data']['lines']) === 2 && $e['data']['lines'][0]['item'] === ['number' => 'Impf-ung', 'quantity' => 2.0, 'price_per_unit' => 30.0]
        && $e['data']['lines'][0]['lineitem_export_id'] === '11' && $e['data']['lines'][0]['text'] === 'Bello -1', $e['data']['lines'][0]);
    // Gespeichertes Netto einer Position ist 1 Cent zu niedrig: Netto + USt muss trotzdem das Brutto ergeben
    $rund = ClosingBuilder::payload([['r1', 'Umsatz', $beleg([[\Vetsoft\Tse\VatRate::NORMAL, Money::fromEuro(33.59)]], [[PaymentType::CASH, Money::fromEuro(33.59)]])]], 46, '2026-11-20', 'client-0000',
        ['r1' => ['typ' => 'B', 'rechnung_id' => 6, 'behandlung_id' => 8, 'rechnungnummer' => 'RE-2', 'storno' => false]],
        [6 => [8 => [['behposition_id' => 13, 'menge' => '1', 'typ' => 'L', 'brutto' => '33.59', 'netto' => '28.22', 'betragmwst' => '5.36', 'mwst' => '19', 'bezeichnung' => 'X', 'text' => 'X']]]])['transactions'][0]['data'];
    pruefe('Einzelbeleg: Netto + USt = Brutto je Position und Beleg', $rund['lines'][0]['business_case']['amounts_per_vat_id'][0] === ['incl_vat' => 33.59, 'excl_vat' => 28.23, 'vat' => 5.36, 'vat_definition_export_id' => 1]
        && $rund['amounts_per_vat_id'] === [['incl_vat' => 33.59, 'excl_vat' => 28.23, 'vat' => 5.36, 'vat_definition_export_id' => 1]], $rund);
    // Erste Teilzahlung nach altem Modell: Umsatz + Forderungsentstehung ohne Zahlung, eigene Export-ID
    $fe = ClosingBuilder::payload([['f1', 'Forderungsentstehung', $beleg([[\Vetsoft\Tse\VatRate::NORMAL, Money::fromEuro(-70.89)]], [[PaymentType::CASH, Money::fromEuro(-70.89)]])]], 47, '2026-11-20', 'client-0000',
        ['f1' => ['export_id' => 'Ford_ID_7', 'typ' => 'B', 'rechnung_id' => 7, 'behandlung_id' => 9, 'rechnungnummer' => 'RE-3', 'storno' => false]],
        [7 => [9 => [['behposition_id' => 14, 'menge' => '1', 'typ' => 'L', 'brutto' => '70.89', 'netto' => '59.57', 'betragmwst' => '11.32', 'mwst' => '19', 'bezeichnung' => 'X', 'text' => 'X']]]]);
    pruefe('Einzelbeleg: Forderungsentstehung', $fe['transactions'][0]['head']['transaction_export_id'] === 'Ford_ID_7' && $fe['transactions'][0]['data']['full_amount_incl_vat'] === 0.0
        && array_column($fe['cash_statement']['business_cases'], 'type') === ['Umsatz', 'Forderungsentstehung']
        && $fe['cash_statement']['business_cases'][1]['amounts_per_vat_id'][0]['incl_vat'] === -70.89 && $fe['cash_statement']['business_cases'][1]['amounts_per_vat_id'][0]['vat_definition_export_id'] === 7
        && $fe['cash_statement']['payment']['full_amount'] === 0.0, $fe);
    // Belegarten ab dem Stichtag (Soll-Versteuerung)
    $vn = \Vetsoft\Tse\VatRate::NORMAL; $mt = fn($x) => Money::fromEuro($x);
    $rcpt = fn($r, $meta = null) => json_encode(['client_id' => 'client-0000', 'state' => 'FINISHED', 'schema' => ['standard_v1' => ['receipt' => $r->toSchema()]]] + ($meta ? ['metadata' => $meta] : []));
    $einz = fn($gv, $r, $meta, $k = []) => ClosingBuilder::payload([['x1', $gv, $rcpt($r, $meta)]], 50, '2026-11-23', 'client-0000', ['x1' => $k + ['export_id' => 'X_1', 'storno' => false]]);
    $fes = $einz('Forderungsentstehung', Receipt::forderungsentstehung($mt(119), $mt(0), 'soll'), ['versteuerung' => 'soll']);
    $faelle = fn($p) => array_column(array_map(fn($b) => [$b['type'], array_sum(array_column($b['amounts_per_vat_id'], 'incl_vat'))], $p['cash_statement']['business_cases']), 1, 0);
    pruefe('Ab Stichtag: Entstehung Soll', $faelle($fes) === ['Umsatz' => 119.0, 'Forderungsentstehung' => -119.0] && $fes['cash_statement']['payment']['full_amount'] === 0.0, $faelle($fes));
    $aus = $einz('Forderungsentstehung', Receipt::forderungsentstehung($mt(119), $mt(0), 'soll')->negated(), ['Ausbuchung' => 'j', 'Basistransaktion' => 'fe-9', 'versteuerung' => 'soll']);
    pruefe('Ab Stichtag: Ausbuchung korrigiert die USt mit Minus', $faelle($aus) === ['Umsatz' => -119.0, 'Forderungsentstehung' => 119.0]
        && $aus['transactions'][0]['head']['references'] === [['type' => 'InterneTransaktion', 'tx_id' => 'fe-9']] && $aus['transactions'][0]['head']['storno'] === false, [$faelle($aus), $aus['transactions'][0]['head']]);
    $tausch = $einz('Zahlartkorrektur', Receipt::zahlartKorrektur(PaymentType::NON_CASH, PaymentType::CASH, $mt(40)), ['Zahlung' => '7']);
    pruefe('Ab Stichtag: Zahlartkorrektur ohne Position', $tausch['transactions'][0]['data']['lines'] === [] && $tausch['cash_statement']['business_cases'] === []
        && $tausch['transactions'][0]['data']['payment_types'] === [['type' => 'ECKarte', 'currency_code' => 'EUR', 'amount' => -40.0], ['type' => 'Bar', 'currency_code' => 'EUR', 'amount' => 40.0]]
        && $tausch['cash_statement']['payment']['full_amount'] === 0.0 && $tausch['cash_statement']['payment']['cash_amount'] === 40.0, $tausch);
    $karte = $einz('Umsatz', Receipt::sale($mt(40), $mt(0), $mt(40), PaymentType::NON_CASH), null, ['typ' => 'B', 'zahlart_signiert' => true]);
    pruefe('Ab Stichtag: Original bleibt Karte, auch wenn vs_bezahlt schon Bar zeigt', $karte['transactions'][0]['data']['payment_types'][0]['type'] === 'ECKarte', $karte['transactions'][0]['data']['payment_types']);
    $k = ClosingBuilder::payload([['k1', 'Geldtransit', $beleg([[\Vetsoft\Tse\VatRate::NULL, Money::fromEuro(-50)]], [[PaymentType::CASH, Money::fromEuro(-50)]])]], 44, '2026-11-20', 'client-0000', ['k1' => ['export_id' => 'KAS_ID_3', 'storno' => false]]);
    pruefe('Einzelbeleg: Kassenbewegung', $k['transactions'][0]['head']['transaction_export_id'] === 'KAS_ID_3' && $k['transactions'][0]['data']['payment_types'][0]['type'] === 'Bar'
        && $k['transactions'][0]['data']['amounts_per_vat_id'] === [['incl_vat' => -50.0, 'excl_vat' => -50.0, 'vat' => 0.0, 'vat_definition_export_id' => 5]]
        && $k['cash_statement']['business_cases'][0]['type'] === 'Geldtransit' && $k['cash_statement']['payment']['full_amount'] === -50.0
        && $k['cash_statement']['payment']['cash_amount'] === -50.0, $k);
    $s = ClosingBuilder::payload([$zeilen[3]], 45, '2026-11-20', 'client-0000', ['t4' => ['storno' => true, 'typ' => 'B', 'export_id' => 'Bez_ID_8']])['transactions'][0];
    pruefe('Einzelbeleg: Storno, Sammelzeile bei unbekannten Positionen', $s['head']['storno'] === true && $s['data']['lines'][0]['storno'] === false && $s['data']['lines'][0]['item']['number'] === 'Sammelposition'
        && $s['data']['lines'][0]['item']['quantity'] === -1.0 && $s['data']['lines'][0]['item']['price_per_unit'] === 19.0 && $s['data']['full_amount_incl_vat'] === -19.0, $s['data']);
    $s2 = ClosingBuilder::payload([$zeilen[3]], 45, '2026-11-20', 'client-0000', ['t4' => ['storno' => true, 'typ' => 'B', 'export_id' => 'Bez_ID_8', 'original_tx' => 'orig-1']])['transactions'][0];
    pruefe('Einzelbeleg: Storno verweist auf das Original', $s2['head']['references'] === [['type' => 'InterneTransaktion', 'tx_id' => 'orig-1']], $s2['head']);
    $fa = ClosingBuilder::payload([['a1', 'Forderungsaufloesung', json_encode(json_decode($beleg([[\Vetsoft\Tse\VatRate::NORMAL, Money::fromEuro(50)]], [[PaymentType::CASH, Money::fromEuro(50)]]), true) + ['metadata' => ['Basistransaktion' => 'fe-1']])]], 48, '2026-11-20', 'client-0000', ['a1' => ['typ' => 'B', 'export_id' => 'Bez_ID_9', 'storno' => false]])['transactions'][0];
    pruefe('Einzelbeleg: Aufloesung verweist auf die Entstehung', $fa['head']['references'] === [['type' => 'InterneTransaktion', 'tx_id' => 'fe-1']], $fa['head']);

    $db = new SkriptDb(['/information_schema.columns WHERE table_name = \$1/' => [[1]], '/FROM vs_bezahlt WHERE transaction_id IS NOT NULL/' => [['t1']],
        '/transaction_id_forderung FROM/' => [['t2']], '/FROM vs_kasseb WHERE transaction_id IS NOT NULL/' => [['t1']], '/FROM vs_transaction WHERE transaction_id IN/' => array_slice($zeilen, 0, 2)]);
    (new ReflectionProperty(ClosingBuilder::class, 'spalten'))->setValue(null, []);
    $b = new ClosingBuilder($db, new TseRegeln(null, null));
    [$p, $f] = $b->bauen(42, 100, 200, '2026-11-20', 'client-0000');
    $in = $db->aufrufe('FROM vs_transaction WHERE transaction_id IN')[0];
    pruefe('bauen: IDs eindeutig, nur abgeschlossene Belege', $f === null && $in[1] === ['t1', 't2'] && str_contains($in[0], "gv_typ NOT IN ('Init','Abbruch')") && str_contains($in[0], "json->>'state' = 'FINISHED'"), $in);
    pruefe('bauen: Fenster-Parameter', $db->aufrufe('FROM vs_bezahlt WHERE transaction_id IS NOT NULL')[0][1] === [100, 200]);
    $db = new SkriptDb(['/information_schema.columns WHERE table_name = \$1/' => []]);
    pruefe('bauen: leer', (new ClosingBuilder($db, new TseRegeln(null, null)))->bauen(1, 0, null, '2026-11-20', 'c') === [null, 'Keine TSE-Transaktionen in diesem Zeitraum gefunden.']);

    // =====================================================================
    // Nachreichen der DSFinV-K-Abschluesse, offene Alt-Transaktionen
    // =====================================================================
    // Fenster ab dem vorherigen Kassenabschluss (nicht dem vorherigen eingereichten)
    $db = new SkriptDb(['/FROM vs_kasse WHERE kasseb_id_anfangsbestand IS NOT NULL AND storno <> \'1\' AND time_id < \$1/' => [[500]]]);
    $cbx = new ClosingBuilder($db, new TseRegeln(null, null));
    pruefe('Fenster ab vorherigem Abschluss', $cbx->fensterFuer(900, '2026-08-06') === [500, 900] && $db->sql[0][1] === [900], $db->sql);
    $db = new SkriptDb();
    pruefe('Fenster ohne Vorgaenger', (new ClosingBuilder($db, new TseRegeln(null, null)))->fensterFuer(900, '2026-08-06') === [0, 900]);

    // Drei Abschluesse: 1 ohne Belege, 2 nie eingereicht, 3 schon eingereicht
    $beleg1 = $beleg([[\Vetsoft\Tse\VatRate::NORMAL, Money::fromEuro(10)]], [[PaymentType::CASH, Money::fromEuro(10)]]);
    $nachDb = fn(array $zurueck = []) => new SkriptDb([
        '/information_schema.columns WHERE table_name = \$1/' => [],
        "/storno = '1' OR kasseb_id_anfangsbestand IS NULL/" => $zurueck,
        '/SELECT kasse_id, to_char\(datum/' => [[1, '2021-03-31', 100, null], [2, '2021-04-01', 200, null], [3, '2026-08-06', 300, 'alt-3']],
        '/AND time_id < \$1 ORDER BY time_id DESC/' => fn($p) => ['100' => [], '200' => [[100]], '300' => [[200]]][(string)$p[0]],
        '/FROM vs_bezahlt WHERE transaction_id IS NOT NULL/' => fn($p) => ['0' => [], '100' => [['tx-2']], '200' => [['tx-3']]][(string)$p[0]],
        '/FROM vs_transaction WHERE transaction_id IN/' => fn($p) => [[$p[0], 'Umsatz', $beleg1]],
    ]);
    $http = new FakeHttp();
    $db = $nachDb();
    $vor = (new Nachreichung($db, new ClosingBuilder($db, new TseRegeln(null, null)), $dsf($http)))->vorschau('2021-01-01');
    pruefe('Vorschau: Fenster', array_map(fn($z) => [$z['kasse_id'], $z['von'], $z['bis'], $z['belege'], $z['schon_eingereicht']], $vor['abschluesse'])
        === [[1, 0, 100, 0, false], [2, 100, 200, 1, false], [3, 200, 300, 1, true]], $vor['abschluesse']);
    pruefe('Vorschau: Summe', $vor['summe'] === ['abschluesse' => 3, 'schon_eingereicht' => 1, 'ohne_belege' => 1, 'belege' => 2, 'fremde_belege' => 0, 'umsatz' => 20.0, 'bar' => 20.0, 'zurueckzuziehen' => 0], $vor['summe']);

    // Belege eines anderen Kassen-Clients (fruehere TSS) gehoeren nicht in den Abschluss
    $mitClient = fn(string $c) => json_encode(['client_id' => $c] + json_decode($beleg1, true));
    [$eig, $fre] = ClosingBuilder::nachClient([['a', 'Umsatz', $mitClient('client-0000')], ['b', 'Umsatz', $mitClient('client-alt')], ['c', 'Umsatz', $beleg1]], 'client-0000');
    pruefe('nachClient', array_column($eig, 0) === ['a', 'c'] && array_column($fre, 0) === ['b']);
    $db = new SkriptDb(['/information_schema.columns WHERE table_name = \$1/' => [], '/FROM vs_bezahlt WHERE transaction_id IS NOT NULL/' => [['b']],
        '/FROM vs_transaction WHERE transaction_id IN/' => [['b', 'Umsatz', $mitClient('client-alt')]]]);
    pruefe('bauen: nur fremde Belege', (new ClosingBuilder($db, new TseRegeln(null, null)))->bauen(1, 0, 10, '2021-05-01', 'client-0000')
        === [null, 'Keine TSE-Belege dieses Kassen-Clients in diesem Zeitraum (1 Belege eines anderen Clients/einer frueheren TSS).']);
    $db = new SkriptDb(['/information_schema.columns WHERE table_name = \$1/' => [], '/FROM vs_bezahlt WHERE transaction_id IS NOT NULL/' => [['a'], ['b']],
        '/FROM vs_transaction WHERE transaction_id IN/' => [['a', 'Umsatz', $mitClient('client-0000')], ['b', 'Umsatz', $mitClient('client-alt')]]]);
    [$p] = (new ClosingBuilder($db, new TseRegeln(null, null)))->bauen(1, 0, 10, '2021-09-11', 'client-0000');
    pruefe('bauen: gemischt -> nur eigene', $p['head']['first_transaction_export_id'] === 'a' && $p['head']['last_transaction_export_id'] === 'a'
        && $p['cash_statement']['payment']['full_amount'] === 10.0, $p['head'] ?? null);
    pruefe('Vorschau: kein Fiskaly-Aufruf, keine Aenderung', count($http->aufrufe) === 0 && !$db->aufrufe('UPDATE') && !$db->aufrufe('DELETE'));

    $http = new FakeHttp();
    $http->antworten = [new HttpResponse(200, '{}'), new HttpResponse(200, '{"closing_id":"neu-2"}'), new HttpResponse(200, '{"closing_id":"neu-3"}')];
    $db = $nachDb();
    $log = [];
    $b = (new Nachreichung($db, new ClosingBuilder($db, new TseRegeln(null, null)), $dsf($http), function ($t) use (&$log) { $log[] = $t; }))
        ->ausfuehren('d-tok', '2021-01-01');
    pruefe('Nachreichen: Bericht', $b === ['geloescht' => 1, 'eingereicht' => 2, 'ohne_belege' => 1, 'fehler' => null], $b);
    pruefe('Nachreichen: erst loeschen, dann aeltester zuerst einreichen',
        array_map(fn($a) => $a['method'] . ' ' . preg_replace('#^.*/api/v1#', '', preg_replace('#/[0-9a-f-]{36}$#', '/<uuid>', $a['url'])), $http->aufrufe)
        === ['DELETE /cash_point_closings/alt-3', 'PUT /cash_point_closings/<uuid>', 'PUT /cash_point_closings/<uuid>'], $http->aufrufe);
    pruefe('Nachreichen: export_id = kasse_id, Original-Datum', json_decode($http->aufrufe[1]['body'], true)['cash_point_closing_export_id'] === 2
        && json_decode($http->aufrufe[2]['body'], true)['head']['export_creation_date'] === strtotime('2026-08-06 12:00:00 UTC'));
    pruefe('Nachreichen: closing_ids in vs_kasse', array_map(fn($a) => $a[1], $db->aufrufe('UPDATE vs_kasse')) === [[3], ['neu-2', 2], ['neu-3', 3]], $db->aufrufe('UPDATE vs_kasse'));

    // Stornierter Abschluss mit alter Meldung (time 250, zwischen 2 und 3): wird nur zurueckgezogen,
    // in zeitlicher Reihenfolge mit den anderen (neuester zuerst), nie neu eingereicht
    $http = new FakeHttp();
    $http->antworten = [new HttpResponse(200, '{}'), new HttpResponse(200, '{}'), new HttpResponse(200, '{"closing_id":"neu-2"}'), new HttpResponse(200, '{"closing_id":"neu-3"}')];
    $db = $nachDb([[4, '2026-08-05', 250, 'storno-4']]);
    $n = new Nachreichung($db, new ClosingBuilder($db, new TseRegeln(null, null)), $dsf($http));
    pruefe('Nachreichen: Vorschau zaehlt Zurueckzuziehende', $n->vorschau('2021-01-01')['summe']['zurueckzuziehen'] === 1);
    $http->aufrufe = [];
    $b = $n->ausfuehren('t', '2021-01-01');
    pruefe('Nachreichen: stornierte Meldung zurueckgezogen', $b === ['geloescht' => 2, 'eingereicht' => 2, 'ohne_belege' => 1, 'fehler' => null]
        && array_map(fn($a) => $a['method'] . ' ' . preg_replace('#^.*/cash_point_closings/#', '', $a['url']), array_slice($http->aufrufe, 0, 2)) === ['DELETE alt-3', 'DELETE storno-4']
        && array_map(fn($a) => $a[1], array_slice($db->aufrufe('UPDATE vs_kasse'), 0, 2)) === [[3], [4]], [$b, $http->aufrufe]);

    $http = new FakeHttp();
    $http->antworten = [new HttpResponse(200, '{}'), new HttpResponse(400, '{"message":"kaputt"}')];
    $db = $nachDb();
    $b = (new Nachreichung($db, new ClosingBuilder($db, new TseRegeln(null, null)), $dsf($http)))->ausfuehren('t', '2021-01-01');
    pruefe('Nachreichen: stoppt beim ersten Fehler', $b['eingereicht'] === 0 && $b['fehler'] === 'Einreichen Kassenabschluss 2 (2021-04-01): DSFinV-K-Einreichung fehlgeschlagen (HTTP 400): {"message":"kaputt"}'
        && count($http->aufrufe) === 2, $b);
    $http = new FakeHttp();
    $http->antworten = [new HttpResponse(500, 'x')];
    $db = $nachDb();
    $b = (new Nachreichung($db, new ClosingBuilder($db, new TseRegeln(null, null)), $dsf($http)))->ausfuehren('t', '2021-01-01');
    pruefe('Nachreichen: Loeschfehler stoppt vor dem Einreichen', $b['geloescht'] === 0 && str_starts_with((string)$b['fehler'], 'Löschen Kassenabschluss 3') && count($http->aufrufe) === 1 && !$db->aufrufe('UPDATE'), $b);
    $http = new FakeHttp();
    $db = new SkriptDb([
        '/SELECT kasse_id, to_char\(datum/' => [[1, '2021-03-31', 100, 'ohne-ersatz']],
    ]);
    $b = (new Nachreichung($db, new ClosingBuilder($db, new TseRegeln(null, null)), $dsf($http)))->ausfuehren('t', '2021-01-01');
    pruefe('Ohne Ersatz keine Löschung', str_contains($b['fehler'] ?? '', 'Kein Ersatz')
        && !$http->aufrufe && !$db->aufrufe('UPDATE'), $b);

    $http->abschlussClient = 'frueherer-client';
    $db = $nachDb();
    $b = (new Nachreichung($db, new ClosingBuilder($db, new TseRegeln(null, null)), $dsf($http)))->ausfuehren('t', '2021-01-01');
    pruefe('Fremder Kassen-Client stoppt vor jedem Löschen', str_contains($b['fehler'] ?? '', 'Kassen-Client')
        && !$http->aufrufe && !$db->aufrufe('UPDATE'), $b);

    $http = new FakeHttp();
    $http->altAbschluesse = ['alt-3'];
    $db = $nachDb();
    $b = (new Nachreichung($db, new ClosingBuilder($db, new TseRegeln(null, null)), $dsf($http)))->ausfuehren('t', '2021-01-01');
    pruefe('Nachreichen: Abschluss der frueheren Oberflaeche wird nie ersetzt', $b['geloescht'] === 0 && $b['eingereicht'] === 0
        && str_contains((string)$b['fehler'], 'früheren Oberfläche') && count($http->aufrufe) === 0 && !$db->aufrufe('UPDATE'), [$b, $http->aufrufe]);

    // Offene Alt-Transaktionen abbrechen
    $offenDb = fn() => new SkriptDb(['/HAVING bool_and/' => [
        ['tx-a', 'tss-alt', 'client-alt', 1, 'Geldtransit', '3072', 1630000000],
        ['tx-b', 'tss-0000', 'client-0000', 1, 'Init', 'R-9', 1700000000],
    ]]);
    $db = $offenDb();
    $gebaut = [];
    $http = new FakeHttp();
    $fabrik = function ($tss, $cl) use (&$gebaut, $http) { $gebaut[] = "$tss|$cl"; return new TseClient(new TseConfig($tss, $cl, 'k', 's'), $http); };
    statik_zuruecksetzen();
    $ot = new OffeneTransaktionen($db, $db, $fabrik, 86400, 1800000000);
    $l = $ot->liste();
    pruefe('Offene: Liste + Altersgrenze', count($l) === 2 && $l[0]['revision'] === 1 && $db->sql[0][1] === [1800000000 - 86400], $db->sql[0]);
    pruefe('Offene: Zusammenfassung', OffeneTransaktionen::zusammenfassung($l)['Geldtransit']['anzahl'] === 1);
    $b = $ot->abbrechen();
    $cancel = array_values(array_filter($http->aufrufe, fn($a) => $a['method'] === 'PUT' && str_contains($a['url'], '/tx/')));
    $abfragen = array_values(array_filter($http->aufrufe, fn($a) => $a['method'] === 'GET'));
    pruefe('Offene: abgebrochen', $b === ['abgebrochen' => 2, 'nachgezogen' => 0, 'fehler' => []] && $gebaut === ['tss-alt|client-alt', 'tss-0000|client-0000'], [$b, $gebaut]);
    pruefe('Offene: vorher Stand bei Fiskaly abgefragt', count($abfragen) === 2 && str_ends_with($abfragen[0]['url'], '/tss/tss-alt/tx/tx-a') && $abfragen[0]['body'] === null, $abfragen);
    pruefe('Offene: CANCELLED an die richtige TSS, Revision 2', str_contains($cancel[0]['url'], '/tss/tss-alt/tx/tx-a?tx_revision=2')
        && json_decode($cancel[0]['body'], true) === ['state' => 'CANCELLED', 'client_id' => 'client-alt', 'schema' => ['standard_v1' => ['receipt' =>
            ['receipt_type' => 'ABORT', 'amounts_per_vat_rate' => [], 'amounts_per_payment_type' => []]]]], $cancel[0] ?? null);
    $j = $db->aufrufe('INSERT INTO vs_transaction');
    pruefe('Offene: Journal-Abbruch', count($j) === 2 && $j[0][1][3] === 'Abbruch' && $j[0][1][4] === '3072' && $j[0][1][8] === 'CANCELLED', $j);
    $http = new FakeHttp();
    $http->antworten = [new HttpResponse(200, '{"access_token":"t"}'), new HttpResponse(404, '{"error":"Not Found","message":"weg"}')];
    $db = $offenDb();
    $b = (new OffeneTransaktionen($db, $db, fn($t, $c) => new TseClient(new TseConfig($t, $c, 'k', 's'), $http), 86400, 1800000000))->abbrechen();
    pruefe('Offene: Fehler blockiert den Rest nicht', $b['abgebrochen'] === 1 && str_contains($b['fehler']['tx-a'] ?? '', 'HTTP code: 404'), $b);

    // Bei Fiskaly laengst abgeschlossen (Journal kennt nur den Start): nachziehen statt abbrechen;
    // wirklich offen mit hoeherer Revision: Abbruch mit der naechsten Revision laut Fiskaly
    $fertig = json_encode(['_id' => 'tx-a', 'latest_revision' => 2, 'state' => 'FINISHED', 'schema' => ['standard_v1' => ['receipt' =>
        ['receipt_type' => 'RECEIPT', 'amounts_per_vat_rate' => [['vat_rate' => 'NULL', 'amount' => '-1350.00']],
         'amounts_per_payment_type' => [['payment_type' => 'CASH', 'amount' => '-1350.00', 'currency_code' => 'EUR']]]]]]);
    $standDurch = fn() => [new HttpResponse(200, '{"access_token":"t1"}'), new HttpResponse(200, $fertig),
        new HttpResponse(200, '{"access_token":"t2"}'), new HttpResponse(200, '{"_id":"tx-b","latest_revision":3,"state":"ACTIVE"}')];
    $http = new FakeHttp();
    $http->antworten = $standDurch();
    $db = $offenDb();
    $p = (new OffeneTransaktionen($db, $db, fn($t, $c) => new TseClient(new TseConfig($t, $c, 'k', 's'), $http), 86400, 1800000000))->pruefen();
    pruefe('Offene: pruefen zaehlt den Fiskaly-Stand, aendert nichts', $p === ['stand' => ['FINISHED' => ['Geldtransit' => 1], 'ACTIVE' => ['Init' => 1]], 'fehler' => []]
        && !$db->aufrufe('INSERT') && !array_filter($http->aufrufe, fn($a) => $a['method'] === 'PUT'), [$p, $http->aufrufe]);
    $http = new FakeHttp();
    $http->antworten = $standDurch();
    $db = $offenDb();
    $b = (new OffeneTransaktionen($db, $db, fn($t, $c) => new TseClient(new TseConfig($t, $c, 'k', 's'), $http), 86400, 1800000000))->abbrechen();
    $j = $db->aufrufe('INSERT INTO vs_transaction');
    $puts = array_values(array_filter($http->aufrufe, fn($a) => $a['method'] === 'PUT'));
    pruefe('Offene: FINISHED wird nachgezogen statt abgebrochen', $b === ['abgebrochen' => 1, 'nachgezogen' => 1, 'fehler' => []]
        && $j[0][1][0] === 'tx-a' && $j[0][1][1] === $fertig && $j[0][1][2] === 2 && $j[0][1][3] === 'Geldtransit' && $j[0][1][4] === '3072' && $j[0][1][8] === 'FINISHED', [$b, $j]);
    pruefe('Offene: Abbruch mit naechster Revision laut Fiskaly', count($puts) === 1 && str_contains($puts[0]['url'], '/tx/tx-b?tx_revision=4')
        && ($j[1][1][3] ?? null) === 'Abbruch', $puts);

    // Kassenbuch mit nachgezogenen Belegen verknuepfen: Vorschau zaehlt nur, Ausfuehren aktualisiert
    $db = new SkriptDb(['/SELECT count\(\*\) FROM (paare|upd)$/' => [[792]]]);
    $ot = new OffeneTransaktionen($db, $db, fn($t, $c) => null);
    pruefe('Kassenbuch verknuepfen: Vorschau ohne UPDATE', $ot->kassenbuchVerknuepfen() === 792 && !$db->aufrufe('UPDATE'), $db->sql);
    pruefe('Kassenbuch verknuepfen: nur eindeutige, gleiche Belegnummer/Art/Betrag', str_contains($db->sql[0][0], "t.tse_rnr = k.kasseb_id::text AND t.gv_typ = k.gv_typ")
        && str_contains($db->sql[0][0], '= k.betrag') && str_contains($db->sql[0][0], 'HAVING count(DISTINCT transaction_id) = 1'), $db->sql[0][0]);
    pruefe('Kassenbuch verknuepfen: Ausfuehren setzt nur leere Verweise', $ot->kassenbuchVerknuepfen(true) === 792
        && str_contains($db->sql[1][0], 'UPDATE vs_kasseb k SET transaction_id = p.tx::uuid') && str_contains($db->sql[1][0], 'k.transaction_id IS NULL RETURNING 1'), $db->sql[1][0] ?? null);
} catch (Throwable $e) {
    $fehler[] = 'Abbruch: ' . get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
}

echo json_encode(['ok' => $ok, 'fehler' => $fehler], JSON_UNESCAPED_UNICODE), "\n";
exit($fehler ? 1 : 0);
