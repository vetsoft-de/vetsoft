<?php
namespace Vetsoft\Tse;

/**
 * Welche Belegabbildung gilt? Gesteuert ueber vs_config (Migration
 * 2026-11-20_tse_versteuerung_stichtag.sql):
 *   tse_stichtag  JJJJ-MM-TT; leer = bisheriges Verhalten (alles wie vor
 *                 Phase 3). Ab dem Stichtag gelten die Korrekturen
 *                 (Karte unbar, Anfangsbestand im Folgeabschluss,
 *                 Karteikarten-Zahlungen signiert, Zahlart-Korrekturbeleg).
 *   versteuerung  Auswahl im Admin (Migration
 *                 2026-11-20_tse_versteuerung_schalter.sql): '0' = Ist
 *                 (Standard), '1' = Soll; der fruehere Freitext 'ist' /
 *                 'soll' wird ebenso verstanden. Das neue Forderungsmodell
 *                 gilt nur ab Stichtag UND mit gueltigem Wert.
 * Altbelege werden nie umgeschrieben; die Regeln wirken nur auf neue Belege.
 */
final class TseRegeln
{
    public const IST = 'ist';
    public const SOLL = 'soll';

    public function __construct(
        public readonly ?string $stichtag,      // 'Y-m-d' oder null
        public readonly ?string $versteuerung,  // 'ist' | 'soll' | null
    ) {
    }

    public static function fromConfig(): self
    {
        $tag = defined('tse_stichtag') ? trim((string)constant('tse_stichtag')) : '';
        $vst = defined('versteuerung') ? strtolower(trim((string)constant('versteuerung'))) : '';
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $tag);
        return new self(
            ($d && $d->format('Y-m-d') === $tag) ? $tag : null,
            self::versteuerungAusConfig($vst),
        );
    }

    /** Konfigurationswert -> 'ist' | 'soll' | null ('0'/'1' aus der Auswahl, sonst Freitext). */
    public static function versteuerungAusConfig(string $wert): ?string
    {
        return match (strtolower(trim($wert))) {
            '0', self::IST => self::IST,
            '1', self::SOLL => self::SOLL,
            default => null,
        };
    }

    /** Gelten die Korrekturen fuer einen Vorgang an diesem Tag ('Y-m-d', Standard heute)? */
    public function korrigiert(?string $tag = null): bool
    {
        return $this->stichtag !== null && ($tag ?? date('Y-m-d')) >= $this->stichtag;
    }

    /** Neues Forderungsmodell (Entstehung ohne Zahlung, USt nach Versteuerungsart)? */
    public function neuesForderungsmodell(?string $tag = null): bool
    {
        return $this->versteuerung !== null && $this->korrigiert($tag);
    }

    public function zahlart(string $zahlweise, ?string $tag = null): PaymentType
    {
        return PaymentType::fromZahlweise($zahlweise, $this->korrigiert($tag));
    }
}
