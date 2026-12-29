<?php
namespace Vetsoft\Buchhaltung;

/**
 * Auswaehlbare Formate des Zahlungseingangs-Exports.
 *
 * Das Format wird je Download gewaehlt und als Request-Parameter an die API
 * uebergeben. Es ist bewusst keine Praxis-Einstellung in vs_config, weil es
 * verschiedene Empfaenger und Buchhaltungssysteme fuer dieselbe Datenbasis
 * geben kann.
 */
final class Exportformate
{
    public const DATEV_EXTF = 'datev-extf';
    public const LEXWARE_ASCII = 'lexware-ascii';

    /** @return array<string, string> Technische Kennung => Anzeigename */
    public static function alle(): array
    {
        return [
            self::DATEV_EXTF => 'DATEV EXTF – Zahlungseingänge (Buchungsstapel)',
            self::LEXWARE_ASCII => 'Lexware ASCII/ANSI – Zahlungseingänge (Desktop)',
        ];
    }

    public static function istGueltig(string $format): bool
    {
        return array_key_exists($format, self::alle());
    }
}
