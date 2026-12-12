<?php
/*
 * DSFinV-K-Kassenabschluesse ab einem Datum (neu) bei Fiskaly einreichen
 * (Vetsoft\Dsfinvk\Nachreichung): nie eingereichte Tage nachreichen und
 * Abschluesse mit falschem Zeitfenster ersetzen.
 *
 *   Vorschau (aendert nichts, ohne Fiskaly):
 *     docker compose exec php-fpm-praxis php /var/www/html/vs/fisk_cli_v2/dsfinvk_nachreichen.php --db=neu --ab=2021-01-01 [--details]
 *   Ausfuehren:
 *     ... dsfinvk_nachreichen.php --db=neu --ab=2021-01-01 --ausfuehren
 *
 * Ausfuehren loescht zuerst alle ab dem Datum schon eingereichten Abschluesse
 * bei Fiskaly (neuester zuerst) und reicht dann alle Abschluesse ab dem Datum
 * neu ein (aeltester zuerst). Bricht der Lauf ab, einfach erneut starten.
 * Danach auf der Seite DSFinV-K-Export die Exporte fuer die betroffenen
 * Jahre neu erzeugen.
 */
require __DIR__ . '/cli_start.php';

use Vetsoft\Dsfinvk\Nachreichung;

$ab = cli_option('ab');
if (!$ab || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ab)) {
    fwrite(STDERR, "Bitte --ab=JJJJ-MM-TT angeben (erster Tag, der neu eingereicht wird).\n");
    exit(2);
}
$ausfuehren = cli_option('ausfuehren') !== null;
$nachreichung = new Nachreichung($db, dsfinvk_closing_builder($db), dsfinvk_client(), function (string $t) {
    echo "  $t\n";
});

$v = $nachreichung->vorschau($ab);
$s = $v['summe'];
echo "Datenbank: $cli_db, Kassen-Client " . dsfinvk_client()->clientId() . "\n";
echo "Kassenabschlüsse ab $ab: {$s['abschluesse']} (davon {$s['schon_eingereicht']} schon eingereicht und werden ersetzt, "
    . "{$s['ohne_belege']} ohne signierte Belege werden übersprungen)\n";
if ($s['zurueckzuziehen']) {
    echo "Zurückzuziehen: {$s['zurueckzuziehen']} eingereichte Meldung(en) stornierter/unvollständiger Kassenabschlüsse (werden nur gelöscht, ihre Belege stecken im nächsten Abschluss)\n";
}
echo "Signierte Belege: {$s['belege']}, Summe Zahlungen " . number_format($s['umsatz'], 2, ',', '.') . " €, davon bar "
    . number_format($s['bar'], 2, ',', '.') . " €\n";
if ($s['fremde_belege'] > 0) {
    echo "Nicht enthalten: {$s['fremde_belege']} Belege eines anderen Kassen-Clients (frühere TSS) - gehören nicht zu diesem Client.\n";
}
echo "\n";
$jahre = [];
foreach ($v['abschluesse'] as $z) {
    $j = substr($z['datum'], 0, 4);
    $jahre[$j] ??= ['abschluesse' => 0, 'ohne' => 0, 'belege' => 0, 'fremd' => 0, 'gesamt' => 0.0, 'bar' => 0.0];
    $jahre[$j]['fremd'] += $z['fremde_belege'];
    $jahre[$j]['abschluesse']++;
    $jahre[$j]['ohne'] += $z['hinweis'] !== null ? 1 : 0;
    $jahre[$j]['belege'] += $z['belege'];
    $jahre[$j]['gesamt'] += $z['gesamt'];
    $jahre[$j]['bar'] += $z['bar'];
}
printf("%-6s %11s %13s %8s %13s %14s %14s\n", 'Jahr', 'Abschlüsse', 'übersprungen', 'Belege', 'frühere TSS', 'Zahlungen €', 'davon bar €');
foreach ($jahre as $j => $w) {
    printf("%-6s %10d %13d %8d %13d %14s %14s\n", $j, $w['abschluesse'], $w['ohne'], $w['belege'], $w['fremd'],
        number_format($w['gesamt'], 2, ',', '.'), number_format($w['bar'], 2, ',', '.'));
}
if (cli_option('details') !== null) {
    echo "\nDatum       Kasse  eingereicht  Belege  Zahlungen €   bar €  Hinweis\n";
    foreach ($v['abschluesse'] as $z) {
        printf("%s %6d  %-11s %6d %12s %8s  %s\n", $z['datum'], $z['kasse_id'], $z['schon_eingereicht'] ? 'ja (ersetzt)' : 'nein',
            $z['belege'], number_format($z['gesamt'], 2, ',', '.'), number_format($z['bar'], 2, ',', '.'), $z['hinweis'] ?? '');
    }
}

if (!$ausfuehren) {
    echo "\nNur Vorschau, nichts geändert. Zum Ausführen --ausfuehren anhängen.\n";
    exit(0);
}

[$token, $fehler] = dsfinvk_client()->token();
if ($fehler) {
    fwrite(STDERR, "$fehler\n");
    exit(1);
}
echo "\nStarte Neuaufbau ab $ab ...\n";
$b = $nachreichung->ausfuehren($token, $ab);
echo "\nGelöscht: {$b['geloescht']}, eingereicht: {$b['eingereicht']}, übersprungen ohne Belege: {$b['ohne_belege']}\n";
if ($b['fehler']) {
    fwrite(STDERR, "ABGEBROCHEN: {$b['fehler']}\nDer Lauf kann einfach wiederholt werden.\n");
    exit(1);
}
echo "Fertig. Bitte auf der Seite DSFinV-K-Export die Exporte für die betroffenen Jahre neu erzeugen.\n";
