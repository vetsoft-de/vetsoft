<?php
namespace Vetsoft\Tse;

/** Zahlart im Fiskaly-Belegschema - Fiskaly kennt nur Bar und Unbar. */
enum PaymentType: string
{
    case CASH = 'CASH';
    case NON_CASH = 'NON_CASH';

    /**
     * Abbildung der Vetsoft-Zahlweise (vs_bezahlt.typ).
     * Bis zum TSE-Stichtag ($karteUnbar = false) wie bisher: Bar UND Karte
     * als CASH. Ab dem Stichtag laut DSFinV-K Anhang D: nur Bar ist CASH,
     * Karte ist unbar (Befund B3).
     */
    public static function fromZahlweise(string $typ, bool $karteUnbar = false): self
    {
        if ($typ === 'B') {
            return self::CASH;
        }
        if ($typ === 'K') {
            return $karteUnbar ? self::NON_CASH : self::CASH;
        }
        return self::NON_CASH;
    }
}
