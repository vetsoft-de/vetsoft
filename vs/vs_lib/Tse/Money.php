<?php
namespace Vetsoft\Tse;

/**
 * Geldbetrag in Cent (int), damit sich keine Float-Rundungsfehler aufsummieren.
 * fromEuro() rundet exakt wie das bisherige number_format($x, 2, '.', ''),
 * damit die signierten Belege bitgleich zum alten Code bleiben.
 */
final class Money
{
    private function __construct(public readonly int $cent)
    {
    }

    public static function fromCent(int $cent): self
    {
        return new self($cent);
    }

    public static function fromEuro(float|int|string|null $euro): self
    {
        $text = number_format((float)$euro, 2, '.', '');
        $negativ = str_starts_with($text, '-');
        $cent = (int)str_replace(['-', '.'], '', $text);
        return new self($negativ ? -$cent : $cent);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public function negate(): self
    {
        return new self(-$this->cent);
    }

    public function plus(self $other): self
    {
        return new self($this->cent + $other->cent);
    }

    public function isZero(): bool
    {
        return $this->cent === 0;
    }

    /** "12.34" bzw. "-0.50" - Format der Fiskaly-Beleg-Betraege. */
    public function toFiskaly(): string
    {
        $abs = abs($this->cent);
        return ($this->cent < 0 ? '-' : '') . intdiv($abs, 100) . '.' . str_pad((string)($abs % 100), 2, '0', STR_PAD_LEFT);
    }
}
