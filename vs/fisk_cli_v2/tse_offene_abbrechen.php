<?php
/*
 * TSE-Transaktionen, die im lokalen Journal nur als gestartet stehen, mit
 * Fiskaly abgleichen (Vetsoft\Tse\OffeneTransaktionen): Bei Fiskaly schon
 * abgeschlossene werden ins Journal nachgezogen (Beleg und Signatur von
 * Fiskaly), wirklich offene als abgebrochen markiert - NICHT nachtraeglich
 * abgeschlossen. Danach werden Kassenbuchungen ohne Verweis auf ihren
 * TSE-Beleg eindeutig verknuepft (Belegnummer, Art, Betrag), damit die
 * DSFinV-K-Nachreichung sie findet. Transaktionen, die juenger als 24
 * Stunden sind, bleiben unberuehrt.
 *
 *   Vorschau:   docker compose exec php-fpm-praxis php /var/www/html/vs/fisk_cli_v2/tse_offene_abbrechen.php --db=neu
 *   Mit Stand bei Fiskaly (nur lesen): ... --db=neu --pruefen
 *   Ausfuehren: ... tse_offene_abbrechen.php --db=neu --ausfuehren
 */
require __DIR__ . '/cli_start.php';

use Vetsoft\Tse\CurlHttpClient;
use Vetsoft\Tse\OffeneTransaktionen;
use Vetsoft\Tse\TseClient;
use Vetsoft\Tse\TseConfig;

$http = new CurlHttpClient();
$offen = new OffeneTransaktionen($db, tse_journal_db($db), fn(string $tss, string $client) => new TseClient(
    new TseConfig($tss, $client, (string)getenv('FISKALY_API_KEY'), (string)getenv('FISKALY_API_SECRET')), $http
));

$liste = $offen->liste();
echo "Datenbank: $cli_db\nIm Journal nur gestartete TSE-Transaktionen, älter als 24 Stunden: " . count($liste) . "\n";
foreach (OffeneTransaktionen::zusammenfassung($liste) as $gv => $z) {
    printf("  %-16s %5d  (%s bis %s)\n", $gv, $z['anzahl'], date('d.m.Y', $z['von']), date('d.m.Y', $z['bis']));
}
$tss = array_count_values(array_map(fn($t) => $t['tss_id'], $liste));
foreach ($tss as $id => $n) echo "  TSS $id: $n\n";

$fortschritt = cli_option('ausfuehrlich') !== null ? fn($t) => print("  $t\n") : null;
if (cli_option('ausfuehren') === null) {
    if (cli_option('pruefen') !== null) {
        echo "\nStand bei Fiskaly (nur lesen) ...\n";
        $p = $offen->pruefen($fortschritt);
        $text = ['FINISHED' => 'abgeschlossen - wird ins Journal nachgezogen', 'CANCELLED' => 'abgebrochen - wird ins Journal nachgezogen',
            'ACTIVE' => 'wirklich offen - wird abgebrochen'];
        foreach ($p['stand'] as $state => $jeTyp) {
            echo "  $state (" . ($text[$state] ?? '?') . "): " . array_sum($jeTyp) . "\n";
            foreach ($jeTyp as $gv => $n) printf("    %-16s %5d\n", $gv, $n);
        }
        echo "  Nicht abfragbar: " . count($p['fehler']) . "\n";
        foreach (array_slice($p['fehler'], 0, 20, true) as $id => $f) echo "    $id: $f\n";
    }
    echo "\nKassenbuchungen ohne TSE-Verweis, eindeutig einem signierten Beleg zuzuordnen: " . $offen->kassenbuchVerknuepfen() . "\n";
    echo "(Nach dem Nachziehen kommen ggf. weitere hinzu.)\n";
    echo "\nNur Vorschau, nichts geändert. Stand bei Fiskaly ansehen: --pruefen; ausführen: --ausfuehren.\n";
    exit(0);
}
echo "\nGleiche mit Fiskaly ab ...\n";
$b = $offen->abbrechen($fortschritt);
echo "Ins Journal nachgezogen (bei Fiskaly schon erledigt): {$b['nachgezogen']}, abgebrochen: {$b['abgebrochen']}, Fehler: " . count($b['fehler']) . "\n";
echo "Kassenbuchungen mit ihrem TSE-Beleg verknüpft: " . $offen->kassenbuchVerknuepfen(true) . "\n";
foreach (array_slice($b['fehler'], 0, 20, true) as $id => $f) echo "  $id: $f\n";
if ($b['fehler']) {
    $tssWeg = count(array_filter($b['fehler'], fn($f) => preg_match('/TSS is in state `(DELETED|DISABLED)`/', $f)));
    if ($tssWeg) {
        echo "$tssWeg davon gehören zu einer gelöschten/außer Betrieb genommenen TSS - dort ist kein Abbruch mehr möglich, "
            . "bitte nur in der Verfahrensdokumentation vermerken.\n";
    }
    if ($tssWeg < count($b['fehler'])) {
        echo "Die übrigen können mit einem weiteren Lauf erneut versucht werden.\n";
    }
    exit(1);
}
