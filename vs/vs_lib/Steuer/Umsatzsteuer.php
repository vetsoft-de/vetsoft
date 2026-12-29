<?php
namespace Vetsoft\Steuer;

/**
 * Fachliche Grundlage fuer die vorbereitende Umsatzsteueruebersicht.
 *
 * Ist-Versteuerung: steuerwirksam sind die vereinnahmten Zahlungen aus
 * vs_bezahlt (einschliesslich negativer Gegenbuchungen).
 * Soll-Versteuerung: steuerwirksam sind die positiven, bereits in der
 * bisherigen Bilanzierungsauswertung verwendeten Behandlungsumsaetze.
 */
final class Umsatzsteuer
{
    public const IST = 'ist';
    public const SOLL = 'soll';

    public static function versteuerungAusConfig(string $wert): ?string
    {
        return match (strtolower(trim($wert))) {
            '0', self::IST => self::IST,
            '1', self::SOLL => self::SOLL,
            default => null,
        };
    }

    /** @return array{modus:string, brutto_a:float, brutto_b:float} */
    public static function werteAusDb(object $db, string $modus, string $von, string $bis): array
    {
        if ($modus === self::SOLL) {
            // Gleiche Auswahl wie im Steuerberater-Export: nur Behandlungen mit
            // Positionen und nur positive Umsatzanteile.
            $db->query_params(
                "SELECT " .
                "COALESCE(SUM(CASE WHEN b.brutto_a > 0 THEN b.brutto_a ELSE 0 END), 0), " .
                "COALESCE(SUM(CASE WHEN b.brutto_b > 0 THEN b.brutto_b ELSE 0 END), 0) " .
                "FROM vs_behandlung b " .
                "JOIN vs_patient p ON p.patient_id = b.patient_id " .
                "JOIN vs_besitzer bes ON bes.besitzer_id = p.besitzer_id " .
                "WHERE b.datum >= $1 AND b.datum <= $2 " .
                "AND EXISTS (SELECT 1 FROM vs_behposition pos WHERE pos.behandlung_id = b.behandlung_id)",
                [$von, $bis]
            );
        } elseif ($modus === self::IST) {
            $db->query_params(
                "SELECT COALESCE(SUM(brutto_a), 0), COALESCE(SUM(brutto_b), 0) " .
                "FROM vs_bezahlt WHERE datum >= $1 AND datum <= $2",
                [$von, $bis]
            );
        } else {
            throw new \InvalidArgumentException('Unbekannte Versteuerungsart');
        }

        $row = $db->fetch_row();
        $db->free_result();

        return [
            'modus' => $modus,
            'brutto_a' => round((float)($row[0] ?? 0), 2),
            'brutto_b' => round((float)($row[1] ?? 0), 2),
        ];
    }

    /**
     * Erzeugt die sichtbare Uebersicht aus den bereits ausgewaehlten Bruttowerten.
     *
     * @return array{modus:string, modus_label:string, grundlage:string,
     *               grundlage_label:string, hinweis:string, zeilen:array, summe:array}
     */
    public static function aufbereiten(
        string $modus,
        float $bruttoA,
        float $bruttoB,
        float $satzA,
        float $satzB
    ): array {
        if (!in_array($modus, [self::IST, self::SOLL], true)) {
            throw new \InvalidArgumentException('Unbekannte Versteuerungsart');
        }

        $zeilen = [];
        foreach ([
            ['satz' => round($satzA, 2), 'label' => 'Steuersatz ' . self::zahl($satzA) . '% (A)', 'brutto' => $bruttoA],
            ['satz' => round($satzB, 2), 'label' => 'Steuersatz ' . self::zahl($satzB) . '% (B)', 'brutto' => $bruttoB],
        ] as $basis) {
            $brutto = round($basis['brutto'], 2);
            $netto = round($brutto / (1 + $basis['satz'] / 100), 2);
            $zeilen[] = [
                'satz' => $basis['satz'],
                'label' => $basis['label'],
                'brutto' => $brutto,
                'netto' => $netto,
                'steuer' => round($brutto - $netto, 2),
            ];
        }

        $summe = [
            'brutto' => round(array_sum(array_column($zeilen, 'brutto')), 2),
            'netto' => round(array_sum(array_column($zeilen, 'netto')), 2),
            'steuer' => round(array_sum(array_column($zeilen, 'steuer')), 2),
        ];

        if ($modus === self::SOLL) {
            return [
                'modus' => $modus,
                'modus_label' => 'Soll-Versteuerung',
                'grundlage' => 'vereinbarte_entgelte',
                'grundlage_label' => 'Vereinbarte steuerpflichtige Entgelte brutto',
                'hinweis' => 'Grundlage sind die positiven Behandlungsumsätze mit Positionen, unabhängig vom Zahlungseingang. Zahlungen und Kassenbewegungen werden nicht zusätzlich angesetzt.',
                'zeilen' => $zeilen,
                'summe' => $summe,
            ];
        }

        return [
            'modus' => $modus,
            'modus_label' => 'Ist-Versteuerung',
            'grundlage' => 'vereinnahmte_entgelte',
            'grundlage_label' => 'Vereinnahmte steuerpflichtige Beträge brutto',
            'hinweis' => 'Grundlage sind tatsächliche Zahlungseingänge einschließlich negativer Gegenbuchungen. Noch offene Behandlungsumsätze und reine Kassenbewegungen werden nicht angesetzt.',
            'zeilen' => $zeilen,
            'summe' => $summe,
        ];
    }

    private static function zahl(float $wert): string
    {
        return rtrim(rtrim(number_format($wert, 2, ',', ''), '0'), ',');
    }
}
