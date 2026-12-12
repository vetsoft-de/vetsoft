<?php
namespace Vetsoft\Tse;

/**
 * Beleginhalt (Fiskaly standard_v1 "receipt"): Betraege je USt-Satz und je
 * Zahlart. Unveraenderlich; Bau ueber die benannten Fabrikmethoden.
 */
final class Receipt
{
    /**
     * @param array<array{0: VatRate, 1: Money}> $vatAmounts
     * @param array<array{0: PaymentType, 1: Money}> $payments
     */
    public function __construct(
        public readonly array $vatAmounts,
        public readonly array $payments,
        public readonly string $receiptType = 'RECEIPT',
    ) {
    }

    /**
     * Rechnungszahlung/Umsatz mit 19-%- und 7-%-Anteil und genau einer
     * Zahlart - so wie bisher tse_receipt_body() (beide USt-Zeilen immer
     * vorhanden, auch wenn 0).
     */
    public static function sale(Money $normal, Money $reduced, Money $payment, PaymentType $paymentType): self
    {
        return new self(
            [[VatRate::NORMAL, $normal], [VatRate::REDUCED_1, $reduced]],
            [[$paymentType, $payment]],
        );
    }

    /** Kassenbewegung/Kassenabschluss: nicht steuerbar, Zahlung = Betrag. */
    public static function cashMovement(Money $amount, PaymentType $paymentType = PaymentType::CASH): self
    {
        return new self([[VatRate::NULL, $amount]], [[$paymentType, $amount]]);
    }

    /**
     * Forderungsentstehung (DSFinV-K Anhang F, Beispiel "Rechnung erstellt"):
     * keine Zahlung. Soll-Versteuerung: Umsatz mit USt-Aufteilung, dagegen
     * die Forderung nicht steuerbar (Summe 0). Ist-Versteuerung: die USt
     * entsteht erst bei Zahlung, der Beleg dokumentiert nur die Forderung
     * (Betrag 0, Hoehe in den Metadaten).
     */
    public static function forderungsentstehung(Money $normal, Money $reduced, string $versteuerung): self
    {
        if ($versteuerung === TseRegeln::SOLL) {
            return new self(
                [[VatRate::NORMAL, $normal], [VatRate::REDUCED_1, $reduced], [VatRate::NULL, $normal->plus($reduced)->negate()]],
                [],
            );
        }
        return new self([[VatRate::NULL, Money::zero()]], []);
    }

    /**
     * Forderungsaufloesung = Zahlung auf eine Forderung. Ist-Versteuerung:
     * mit USt-Aufteilung des gezahlten Betrags. Soll-Versteuerung: nicht
     * steuerbar (USt stand schon in der Entstehung).
     */
    public static function forderungsaufloesung(Money $normal, Money $reduced, Money $payment, PaymentType $paymentType, string $versteuerung): self
    {
        if ($versteuerung === TseRegeln::SOLL) {
            return new self([[VatRate::NULL, $payment]], [[$paymentType, $payment]]);
        }
        return self::sale($normal, $reduced, $payment, $paymentType);
    }

    /**
     * Nachtraeglicher Wechsel der Zahlart (z. B. Bar statt Karte erfasst):
     * reiner Tausch von Zahlungsmitteln ohne Umsatz (DSFinV-K Anhang F,
     * Beispiel Guthabenkarte: "Beleg^0..^100:Bar_-100:Unbar").
     */
    public static function zahlartKorrektur(PaymentType $von, PaymentType $nach, Money $betrag): self
    {
        return new self([[VatRate::NULL, Money::zero()]], [[$von, $betrag->negate()], [$nach, $betrag]]);
    }

    /** Aus einem signierten Beleg (schema.standard_v1.receipt) zuruecklesen. */
    public static function fromSchema(array $receipt): self
    {
        $vat = [];
        foreach ($receipt['amounts_per_vat_rate'] ?? [] as $e) {
            $vat[] = [VatRate::from((string)$e['vat_rate']), Money::fromEuro($e['amount'])];
        }
        $pay = [];
        foreach ($receipt['amounts_per_payment_type'] ?? [] as $e) {
            $pay[] = [PaymentType::from((string)$e['payment_type']), Money::fromEuro($e['amount'])];
        }
        return new self($vat, $pay, (string)($receipt['receipt_type'] ?? 'RECEIPT'));
    }

    /** Gegenbuchung (Storno): alle Betraege mit umgekehrtem Vorzeichen, Saetze und Zahlarten gleich. */
    public function negated(): self
    {
        return new self(
            array_map(fn($e) => [$e[0], $e[1]->negate()], $this->vatAmounts),
            array_map(fn($e) => [$e[0], $e[1]->negate()], $this->payments),
            $this->receiptType,
        );
    }

    /** Array fuer schema.standard_v1.receipt (Feldreihenfolge wie bisher). */
    public function toSchema(): array
    {
        $vat = [];
        foreach ($this->vatAmounts as [$rate, $amount]) {
            $vat[] = ['vat_rate' => $rate->value, 'amount' => $amount->toFiskaly()];
        }
        $pay = [];
        foreach ($this->payments as [$type, $amount]) {
            $pay[] = ['payment_type' => $type->value, 'amount' => $amount->toFiskaly(), 'currency_code' => 'EUR'];
        }
        return [
            'receipt_type' => $this->receiptType,
            'amounts_per_vat_rate' => $vat,
            'amounts_per_payment_type' => $pay,
        ];
    }
}
