<?php
/*
 * Unit-Tests der Umsatzsteuerlogik - ohne Netz und ohne Datenbank.
 * Aufruf ueber tests/test_ustva_klassen.py; Ausgabe JSON {"ok": n, "fehler": [...]}.
 */
error_reporting(E_ALL);
set_error_handler(static function ($nr, $text, $datei, $zeile) {
    throw new ErrorException($text, 0, $nr, $datei, $zeile);
});

require __DIR__ . '/../../vs/vs_lib/Steuer/Umsatzsteuer.php';

use Vetsoft\Steuer\Umsatzsteuer;

$ok = 0;
$fehler = [];
function pruefe(bool $bedingung, string $text): void
{
    global $ok, $fehler;
    if ($bedingung) {
        $ok++;
    } else {
        $fehler[] = $text;
    }
}

pruefe(Umsatzsteuer::versteuerungAusConfig('0') === Umsatzsteuer::IST, '0 muss Ist sein');
pruefe(Umsatzsteuer::versteuerungAusConfig('ist') === Umsatzsteuer::IST, 'ist muss Ist sein');
pruefe(Umsatzsteuer::versteuerungAusConfig('1') === Umsatzsteuer::SOLL, '1 muss Soll sein');
pruefe(Umsatzsteuer::versteuerungAusConfig(' SOLL ') === Umsatzsteuer::SOLL, 'soll muss Soll sein');
pruefe(Umsatzsteuer::versteuerungAusConfig('') === null, 'leere Konfiguration muss abgelehnt werden');
pruefe(Umsatzsteuer::versteuerungAusConfig('beides') === null, 'unbekannte Konfiguration muss abgelehnt werden');

$soll = Umsatzsteuer::aufbereiten(Umsatzsteuer::SOLL, 1190.00, 107.00, 19.0, 7.0);
pruefe($soll['modus'] === Umsatzsteuer::SOLL, 'Soll-Modus muss erhalten bleiben');
pruefe($soll['grundlage'] === 'vereinbarte_entgelte', 'Soll-Grundlage ist falsch');
pruefe($soll['zeilen'][0]['brutto'] === 1190.00, 'Brutto 19 Prozent ist falsch');
pruefe($soll['zeilen'][0]['netto'] === 1000.00, 'Netto 19 Prozent ist falsch');
pruefe($soll['zeilen'][0]['steuer'] === 190.00, 'Steuer 19 Prozent ist falsch');
pruefe($soll['zeilen'][1]['netto'] === 100.00, 'Netto 7 Prozent ist falsch');
pruefe($soll['zeilen'][1]['steuer'] === 7.00, 'Steuer 7 Prozent ist falsch');
pruefe($soll['summe'] === ['brutto' => 1297.0, 'netto' => 1100.0, 'steuer' => 197.0], 'Summen sind falsch');

$ist = Umsatzsteuer::aufbereiten(Umsatzsteuer::IST, -119.00, 0.00, 19.0, 7.0);
pruefe($ist['modus_label'] === 'Ist-Versteuerung', 'Ist-Bezeichnung ist falsch');
pruefe($ist['grundlage'] === 'vereinnahmte_entgelte', 'Ist-Grundlage ist falsch');
pruefe($ist['zeilen'][0]['steuer'] === -19.00, 'Negative Stornosteuer ist falsch');

try {
    Umsatzsteuer::aufbereiten('unbekannt', 0, 0, 19, 7);
    pruefe(false, 'unbekannte Versteuerungsart muss eine Ausnahme ausloesen');
} catch (InvalidArgumentException $e) {
    pruefe(true, '');
}

final class FakeDb
{
    public string $sql = '';
    public array $params = [];

    public function query_params(string $sql, array $params): void
    {
        $this->sql = $sql;
        $this->params = $params;
    }

    public function fetch_row(): array
    {
        return ['1190.00', '107.00'];
    }

    public function free_result(): void
    {
    }
}

$dbIst = new FakeDb();
$werteIst = Umsatzsteuer::werteAusDb($dbIst, Umsatzsteuer::IST, '2026-09-01', '2026-09-30');
pruefe(str_contains($dbIst->sql, 'FROM vs_bezahlt'), 'Ist muss aus den Zahlungen lesen');
pruefe(!str_contains($dbIst->sql, 'vs_behandlung'), 'Ist darf nicht aus den Behandlungen lesen');
pruefe($dbIst->params === ['2026-09-01', '2026-09-30'], 'Ist-Zeitraumparameter sind falsch');
pruefe($werteIst['brutto_a'] === 1190.00 && $werteIst['brutto_b'] === 107.00, 'Ist-Bruttowerte sind falsch');

$dbSoll = new FakeDb();
Umsatzsteuer::werteAusDb($dbSoll, Umsatzsteuer::SOLL, '2026-10-01', '2026-10-31');
pruefe(str_contains($dbSoll->sql, 'FROM vs_behandlung'), 'Soll muss aus den Behandlungen lesen');
pruefe(str_contains($dbSoll->sql, 'FROM vs_behposition'), 'Soll muss Behandlungen mit Positionen verwenden');
pruefe(!str_contains($dbSoll->sql, 'vs_bezahlt'), 'Soll darf nicht aus Zahlungen lesen');
pruefe(str_contains($dbSoll->sql, 'brutto_a > 0') && str_contains($dbSoll->sql, 'brutto_b > 0'), 'Soll muss die Auswahl des Steuerberater-Exports verwenden');

echo json_encode(['ok' => $ok, 'fehler' => $fehler], JSON_UNESCAPED_UNICODE) . "\n";
