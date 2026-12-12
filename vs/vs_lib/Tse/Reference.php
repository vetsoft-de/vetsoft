<?php
namespace Vetsoft\Tse;

/**
 * Wozu ein TSE-Beleg gehoert. Ersetzt auf Dauer das mehrdeutige
 * vs_transaction.tse_rnr (Rechnungsnummer ODER kasseb_id, Befund B10).
 */
final class Reference
{
    public const RECHNUNG = 'rechnung';
    public const KASSENBEWEGUNG = 'kasseb';
    public const BEHANDLUNG = 'behandlung';

    public function __construct(
        public readonly string $typ,
        public readonly string $id,
        public readonly ?int $behandlungId = null,
    ) {
    }

    public static function rechnung(string $rechnungsnummer, ?int $behandlungId = null): self
    {
        return new self(self::RECHNUNG, $rechnungsnummer, $behandlungId);
    }

    /** Direktzahlung auf eine Behandlung ohne Rechnung (Karteikarte). */
    public static function behandlung(int $behandlungId): self
    {
        return new self(self::BEHANDLUNG, (string)$behandlungId, $behandlungId);
    }

    public static function kassenbewegung(string|int $kassebId): self
    {
        return new self(self::KASSENBEWEGUNG, (string)$kassebId);
    }
}
