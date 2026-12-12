<?php
/*
 *      tse_lib.php
 *      Einstieg in die TSE-/Kassen-Klassen fuer die REST-APIs.
 *
 *      Seit TSE Phase 4 (siehe TSE_ANALYSE_PLAN.md) liegt die Fachlogik in
 *      den Services unter vs_lib/Kasse/ (Namespace Vetsoft\Kasse):
 *        ZahlungService        Rechnungszahlung, Storno, Ausbuchung, Zahlart
 *        KassenbuchungService  Kassenbewegung, Kassenabschluss, Kassen-Storno
 *        SammelzahlungService  Karteikarten-Sammelzahlung
 *      Signatur und Journal: Vetsoft\Kasse\TseBuchung auf Basis von
 *      Vetsoft\Tse (vs_lib/Tse/). Hier stehen nur noch die je Request
 *      gemeinsamen Objekte (Tests koennen sie setzen).
 */

require_once __DIR__ . '/Tse/autoload.php';

use Vetsoft\Kasse\TseBuchung;
use Vetsoft\Tse\TseClient;
use Vetsoft\Tse\TseRegeln;

// Gemeinsamer Client fuer den Request. Tests koennen einen Client mit
// Fake-HTTP setzen: tse_client($client).
function tse_client(?TseClient $setzen = null): TseClient
{
    static $client = null;
    if ($setzen !== null) {
        $client = $setzen;
    }
    return $client ??= TseClient::standard();
}

function tse_regeln(?TseRegeln $setzen = null): TseRegeln
{
    static $regeln = null;
    if ($setzen !== null) {
        $regeln = $setzen;
    }
    return $regeln ??= TseRegeln::fromConfig();
}

// Eigene Datenbankverbindung fuer das TSE-Journal (Befund B1): ein bei
// Fiskaly signierter Beleg muss im Journal stehen bleiben, auch wenn die
// fachliche Buchung danach zurueckgerollt wird - sonst laufen lokales
// Journal und TSE auseinander. Die Verbindung arbeitet ohne BEGIN, jeder
// Insert ist sofort festgeschrieben. Fuer Nicht-vs_db-Objekte (Tests) wird
// die uebergebene Verbindung benutzt.
function tse_journal_db($db)
{
    static $verbindungen = [];
    if (!($db instanceof vs_db)) {
        return $db;
    }
    $schluessel = $db->constring;
    if (!isset($verbindungen[$schluessel])) {
        $j = new vs_db(vs_dbtyp, $db->constring);
        $j->connect();
        $verbindungen[$schluessel] = $j;
    }
    return $verbindungen[$schluessel];
}

// Signatur + Journal fuer die Services, mit den gemeinsamen Objekten oben.
function tse_buchung($db): TseBuchung
{
    return new TseBuchung($db, tse_client(), tse_regeln(), tse_journal_db($db));
}
