<?php
namespace Vetsoft\Kasse;

/**
 * Fachlicher Abbruch eines Kassen-/Zahlungsvorgangs mit HTTP-Status und
 * Fehlertext fuer die API (dort: api_fail($e->status, $e->getMessage())).
 * Eine offene DB-Transaktion rollt der Service vorher zurueck, wo das
 * bisher ausdruecklich geschah; sonst rollt Postgres beim Skriptende
 * zurueck (wie bisher bei api_fail()).
 */
final class KasseFehler extends \RuntimeException
{
    public function __construct(public readonly int $status, string $meldung)
    {
        parent::__construct($meldung);
    }
}
