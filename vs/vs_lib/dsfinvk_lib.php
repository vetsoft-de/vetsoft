<?php
/*
 *      dsfinvk_lib.php
 *      Einstieg in die DSFinV-K-Anbindung (Fiskaly DSFinV-K API).
 *
 *      Seit TSE Phase 4 liegt alles in vs_lib/Dsfinvk/ (Namespace
 *      Vetsoft\Dsfinvk):
 *        DsfinvkClient   Auth, Einreichen/Loeschen von cash_point_closings,
 *                        Export ausloesen/abfragen/herunterladen
 *        ClosingBuilder  Zeitfenster eines Abschlusses und Aggregation der
 *                        signierten Belege (vs_transaction.json) zum Payload
 *        DsfinvkCurl     HTTP-Zugriff (ein Versuch, fester Timeout)
 *      Hier stehen nur die je Request gemeinsamen Objekte (Tests koennen den
 *      Client setzen).
 */

require_once __DIR__ . '/Tse/autoload.php';

use Vetsoft\Dsfinvk\ClosingBuilder;
use Vetsoft\Dsfinvk\DsfinvkClient;
use Vetsoft\Tse\TseRegeln;

function dsfinvk_client(?DsfinvkClient $setzen = null): DsfinvkClient
{
    static $client = null;
    if ($setzen !== null) {
        $client = $setzen;
    }
    return $client ??= DsfinvkClient::standard();
}

function dsfinvk_closing_builder($db): ClosingBuilder
{
    return new ClosingBuilder($db, TseRegeln::fromConfig());
}
