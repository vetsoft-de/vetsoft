<?php
namespace Vetsoft\Dsfinvk;

/**
 * Baut aus einem signierten TSE-Beleg die Einzelaufzeichnung des
 * DSFinV-K-Abschlusses (transactions[]: head, data mit Positionen, security)
 * im Format der frueheren rech_transaction_data.php.
 *
 * Betraege und USt-Saetze kommen aus dem signierten Beleg, Zahlart, Kaeufer,
 * Benutzer und Positionen aus den Vetsoft-Buchungen. Bewusst anders als der
 * Altcode:
 * - Teilzahlungen (Forderungsaufloesung) tragen ihren echten Zahlbetrag
 *   (Altcode: Zahlart mit Betrag 0, die Zahlung fehlte in den Summen);
 * - Ueberweisung wird als "Unbar" gemeldet (Altcode: "ECKarte");
 * - Kassenbewegungen sind Zahlart "Bar" mit Netto = Brutto (Altcode: "Keine",
 *   Netto 0). Der Baranteil des Abschlusses ist damit der Kassenbestand;
 * - der Text verliert nicht mehr sein erstes Zeichen.
 */
final class BelegBuilder
{
    public const KASSENBEWEGUNGEN = ['Anfangsbestand', 'DifferenzSollIst', 'Privatentnahme', 'Privateinlage', 'Geldtransit', 'Auszahlung'];

    private const VAT_NORMAL = 1;
    private const VAT_ERMAESSIGT = 2;
    private const VAT_NICHT_STEUERBAR = 5;
    private const VAT_FORDERUNG = 7;

    /**
     * @param array  $zeile    [transaction_id, gv_typ, json]
     * @param ?array $bezug    Vetsoft-Buchung zum Beleg (siehe ClosingBuilder::belegKontext())
     * @param array  $posten   Positionen der Rechnung (siehe ClosingBuilder::positionen())
     */
    public static function beleg(array $zeile, ?array $bezug, array $posten, string $clientId): ?array
    {
        [$txId, $gvTyp, $json] = $zeile;
        $tx = json_decode((string)$json, true);
        $receipt = $tx['schema']['standard_v1']['receipt'] ?? null;
        if (!is_array($receipt)) {
            return null;
        }
        $metadata = is_array($tx['metadata'] ?? null) ? $tx['metadata'] : [];
        $storno = isset($metadata['Storno']) || !empty($bezug['storno']);
        $betraege = self::betraegeJeSatz($receipt);
        $gesamt = round(array_sum(array_column($betraege, 'incl_vat')), 2);
        $zahlung = self::zahlbetrag($receipt);

        if (in_array($gvTyp, self::KASSENBEWEGUNGEN, true)) {
            // DSFinV-K 2.4: Bargeldbewegung = Zahlart Bar, ohne USt-Bezug (ID 5),
            // Netto = Brutto. Fiskaly exportiert nach der Nettomethode.
            $mwst = [self::betrag($zahlung, $zahlung, 0.0, self::VAT_NICHT_STEUERBAR)];
            $zeilen = [self::zeile($gvTyp, $mwst, $gvTyp, 1, $gvTyp, $zahlung, '0', $storno)];
            $zahlarten = [self::zahlart('Bar', $zahlung)];
            $voll = $zahlung;
        } elseif ($gvTyp === 'Zahlartkorrektur') {
            // Tausch von Zahlungsmitteln: laut DSFinV-K Anhang F kein GV_TYP, also
            // keine Position, nur die Zahlarten (z. B. Bar +100 / Karte -100).
            $zeilen = [];
            $mwst = [];
            $zahlarten = [];
            foreach ($receipt['amounts_per_payment_type'] ?? [] as $e) {
                $zahlarten[] = self::zahlart(($e['payment_type'] ?? '') === 'CASH' ? 'Bar' : 'ECKarte', round((float)$e['amount'], 2));
            }
            $voll = 0.0;
        } elseif ($gvTyp === 'Forderungsentstehung') {
            [$zeilen, $mwst] = self::forderungsentstehung($txId, $betraege, $posten, $storno, isset($metadata['Ausbuchung']));
            $zahlarten = [self::zahlart('Keine', 0.0)];
            $voll = 0.0;
        } elseif ($gvTyp === 'Forderungsaufloesung') {
            $mitUst = ($metadata['versteuerung'] ?? '') === 'ist';
            $mwst = $mitUst ? $betraege : [self::betrag($zahlung, $zahlung, 0.0, self::VAT_FORDERUNG)];
            $basis = (string)($metadata['Basistransaktion'] ?? '00000000-0000-0000-0000-000000000000');
            $zeilen = [self::zeile('Forderungsaufloesung', $mwst, 'Forderungsaufloesung zur Basistransaktion ' . $basis, 1, '1', $zahlung, '1', $storno)];
            $zahlarten = [self::zahlart(self::zahlartName($receipt, $bezug), $zahlung)];
            $voll = $zahlung;
        } else {
            $zeilen = self::umsatzZeilen($gvTyp, $betraege, $gesamt, $posten, $storno, (string)($bezug['rechnungnummer'] ?? ''));
            $mwst = self::mwstAusZeilen($zeilen, $betraege);
            $zahlarten = [self::zahlart(self::zahlartName($receipt, $bezug), $zahlung)];
            $voll = $zahlung;
        }

        // Bezug nach DSFinV-K 2.4: Stornobeleg auf das Original (Tz. 4.2.2),
        // Forderungsaufloesung auf die Entstehung (Anhang C).
        $bezugTx = $storno ? ($metadata['Storno'] ?? ($bezug['original_tx'] ?? null))
            : (($gvTyp === 'Forderungsaufloesung' || isset($metadata['Ausbuchung'])) ? ($metadata['Basistransaktion'] ?? null) : null);
        $referenzen = $bezugTx ? ['references' => [['type' => 'InterneTransaktion', 'tx_id' => (string)$bezugTx]]] : [];

        return [
            'head' => $referenzen + [
                'type' => 'Beleg',
                'tx_id' => $txId,
                'timestamp_start' => (int)($tx['time_start'] ?? 0),
                'timestamp_end' => (int)($tx['time_end'] ?? ($tx['time_start'] ?? 0)),
                'number' => (int)($tx['number'] ?? 0),
                'transaction_export_id' => (string)($bezug['export_id'] ?? $txId),
                'storno' => $storno,
                'user' => ['user_export_id' => (string)($bezug['benutzer'] ?? 'dummy')],
                'buyer' => [
                    'name' => htmlentities((string)($bezug['name'] ?? 'besitzer_dummy')),
                    'buyer_export_id' => (string)($bezug['besitzer_id'] ?? '4711_dummy_besitzer_id'),
                    'type' => 'Kunde',
                ],
                'closing_client_id' => $clientId,
            ],
            'data' => [
                'full_amount_incl_vat' => $voll,
                'payment_types' => $zahlarten,
                'amounts_per_vat_id' => $mwst,
                'lines' => $zeilen,
            ],
            'security' => ['tss_tx_id' => $txId],
        ];
    }

    /** Summen des Abschlusses (cash_statement) aus seinen Einzelbelegen. */
    public static function kassenbericht(array $belege): array
    {
        $faelle = [];
        $zahlungen = [];
        foreach ($belege as $beleg) {
            foreach ($beleg['data']['lines'] as $zeile) {
                $typ = $zeile['business_case']['type'];
                foreach ($zeile['business_case']['amounts_per_vat_id'] as $b) {
                    $id = (int)$b['vat_definition_export_id'];
                    $faelle[$typ][$id] ??= ['incl_vat' => 0.0, 'excl_vat' => 0.0, 'vat' => 0.0];
                    foreach (['incl_vat', 'excl_vat', 'vat'] as $k) {
                        $faelle[$typ][$id][$k] = round($faelle[$typ][$id][$k] + (float)$b[$k], 2);
                    }
                }
            }
            foreach ($beleg['data']['payment_types'] as $z) {
                $zahlungen[$z['type']] = round(($zahlungen[$z['type']] ?? 0.0) + (float)$z['amount'], 2);
            }
        }

        $businessCases = [];
        foreach ($faelle as $typ => $jeSatz) {
            $betraege = [];
            foreach ($jeSatz as $id => $s) {
                if (abs($s['incl_vat']) < 0.005 && abs($s['excl_vat']) < 0.005) continue;
                $betraege[] = ['incl_vat' => $s['incl_vat'], 'excl_vat' => $s['excl_vat'], 'vat' => $s['vat'], 'vat_definition_export_id' => $id];
            }
            if ($betraege) $businessCases[] = ['type' => $typ, 'amounts_per_vat_id' => $betraege];
        }

        $paymentTypes = [];
        $voll = 0.0;
        foreach ($zahlungen as $typ => $betrag) {
            if (abs($betrag) < 0.005) continue;
            $paymentTypes[] = ['type' => $typ, 'currency_code' => 'EUR', 'amount' => $betrag];
            $voll = round($voll + $betrag, 2); // Z_SE_ZAHLUNGEN: Summe aller Zahlarten
        }
        $bar = $zahlungen['Bar'] ?? 0.0;
        return [
            'business_cases' => $businessCases,
            'payment' => [
                'full_amount' => $voll,
                'cash_amount' => $bar,
                'cash_amounts_by_currency' => [['currency_code' => 'EUR', 'amount' => $bar]],
                'payment_types' => $paymentTypes,
            ],
        ];
    }

    /**
     * Zahlart des Belegs. Vor dem Stichtag steht Karte im TSE-Beleg als CASH,
     * dort gilt die Vetsoft-Buchung. Ab dem Stichtag ist die Signatur richtig
     * und massgeblich: Nach einer Zahlartkorrektur zeigt vs_bezahlt.typ schon
     * die neue Zahlart, der Korrekturbeleg bucht den Unterschied selbst.
     */
    public static function zahlartName(array $receipt, ?array $bezug): string
    {
        $typ = strtoupper((string)($bezug['typ'] ?? ''));
        if (!empty($bezug['zahlart_signiert'])) {
            if (($receipt['amounts_per_payment_type'][0]['payment_type'] ?? 'CASH') === 'CASH') return 'Bar';
            return $typ === 'U' ? 'Unbar' : 'ECKarte';
        }
        if ($typ === 'B') return 'Bar';
        if ($typ === 'K') return 'ECKarte';
        if ($typ !== '') return 'Unbar';
        return (($receipt['amounts_per_payment_type'][0]['payment_type'] ?? 'CASH') === 'CASH') ? 'Bar' : 'Unbar';
    }

    private static function forderungsentstehung(string $txId, array $betraege, array $posten, bool $storno, bool $ausbuchung = false): array
    {
        $steuerbar = array_values(array_filter($betraege, fn($b) => in_array($b['vat_definition_export_id'], [self::VAT_NORMAL, self::VAT_ERMAESSIGT], true)));
        $summe = round(array_sum(array_column($steuerbar, 'incl_vat')), 2);
        $nichtSteuerbar = round(array_sum(array_map(fn($b) => $b['vat_definition_export_id'] === self::VAT_NICHT_STEUERBAR ? $b['incl_vat'] : 0.0, $betraege)), 2);
        if (abs($nichtSteuerbar) >= 0.005) {
            // Beleg ab Stichtag (Soll): USt-Anteile plus nicht steuerbare Gegenbuchung, Vorzeichen
            // wie signiert. Negativ bei Storno und Ausbuchung (USt-Korrektur, Teilbetrag: keine Positionen).
            $gegen = self::betrag($nichtSteuerbar, $nichtSteuerbar, 0.0, self::VAT_FORDERUNG);
            $zeilen = self::umsatzZeilen('Umsatz', $steuerbar, $summe, $ausbuchung ? [] : $posten, $storno, '');
            $zeilen[] = self::zeile('Forderungsentstehung', [$gegen], 'Forderungsentstehung Transaktion: ' . $txId, 1, 'dummy', $nichtSteuerbar, '0', $storno);
            return [$zeilen, self::mwstAusZeilen($zeilen, array_merge($steuerbar, [$gegen]))];
        }
        // Alter Beleg: negative Forderung auf den USt-Saetzen; neuer Beleg: positive USt + nicht steuerbare Gegenbuchung.
        $forderung = abs($summe);
        $vorzeichen = $storno ? -1 : 1;
        if ($forderung < 0.005) {
            $null = [self::betrag(0.0, 0.0, 0.0, self::VAT_FORDERUNG)];
            return [[self::zeile('Forderungsentstehung', $null, 'Forderungsentstehung Transaktion: ' . $txId, 1, 'dummy', 0.0, '0', $storno)], $null];
        }
        $umsatz = array_map(function ($b) use ($vorzeichen) {
            $brutto = abs($b['incl_vat']) * $vorzeichen;
            return self::betragAusBrutto($brutto, $b['vat_definition_export_id']);
        }, $steuerbar);
        $gegen = self::betrag(round(-$forderung * $vorzeichen, 2), round(-$forderung * $vorzeichen, 2), 0.0, self::VAT_FORDERUNG);
        $zeilen = self::umsatzZeilen('Umsatz', $umsatz, round($forderung * $vorzeichen, 2), $posten, $storno, '');
        $zeilen[] = self::zeile('Forderungsentstehung', [$gegen], 'Forderungsentstehung Transaktion: ' . $txId, 1, 'dummy', $gegen['incl_vat'], '0', $storno);
        return [$zeilen, self::mwstAusZeilen($zeilen, array_merge($umsatz, [$gegen]))];
    }

    /**
     * Positionszeilen, wenn sie den signierten Betrag ergeben (Rechnung oder
     * Behandlung); sonst eine Sammelzeile je Steuersatz, damit Einzelbeleg
     * und Signatur immer uebereinstimmen.
     */
    private static function umsatzZeilen(string $typ, array $betraege, float $gesamt, array $posten, bool $storno, string $rechnung): array
    {
        $vorzeichen = $gesamt < 0 ? -1 : 1;
        foreach ($posten as $satz) {
            if (!$satz) continue;
            $summe = round(array_sum(array_map(fn($p) => (float)$p['brutto'], $satz)), 2);
            if (abs($summe - abs($gesamt)) >= 0.005) continue;
            return array_map(function ($p) use ($typ, $vorzeichen, $storno) {
                $id = self::satzId($p);
                $brutto = round((float)$p['brutto'] * $vorzeichen, 2);
                $menge = (float)$p['menge'];
                $einzel = abs($menge) > 0.0001 ? round((float)$p['brutto'] / $menge, 2) : (float)$p['brutto'];
                // Netto/USt aus dem Brutto: die gespeicherten Werte einer Position ergeben
                // teils 1 Cent weniger als ihr Brutto, im Export (Nettomethode) fehlte er.
                return self::zeile($typ, [self::betragAusBrutto($brutto, $id)],
                    htmlentities(mb_substr(self::saeubern((string)$p['text']), 0, 200)), $menge,
                    htmlentities(mb_substr(self::saeubern((string)($p['bezeichnung'] ?: 'dummy-Name')), 0, 35)), $einzel, (string)$p['behposition_id'], $storno);
            }, $satz);
        }
        return array_map(fn($b) => self::zeile($typ, [$b], trim('Rechnung ' . $rechnung), 1, 'Sammelposition', $b['incl_vat'], '0', $storno), $betraege ?: [self::betrag(0.0, 0.0, 0.0, self::VAT_FORDERUNG)]);
    }

    /**
     * USt-Aufteilung des Belegs als Summe seiner Positionen, damit Beleg und
     * Positionen auch im Netto centgenau zusammenpassen. Weicht das Brutto
     * je Satz vom signierten Beleg ab, bleibt die signierte Aufteilung.
     */
    private static function mwstAusZeilen(array $zeilen, array $signiert): array
    {
        $summe = [];
        foreach ($zeilen as $z) {
            foreach ($z['business_case']['amounts_per_vat_id'] as $b) {
                $id = (int)$b['vat_definition_export_id'];
                $summe[$id] ??= ['incl_vat' => 0.0, 'excl_vat' => 0.0, 'vat' => 0.0];
                foreach (['incl_vat', 'excl_vat', 'vat'] as $k) $summe[$id][$k] = round($summe[$id][$k] + (float)$b[$k], 2);
            }
        }
        $soll = [];
        foreach ($signiert as $b) $soll[(int)$b['vat_definition_export_id']] = round(($soll[(int)$b['vat_definition_export_id']] ?? 0.0) + (float)$b['incl_vat'], 2);
        $ist = array_filter(array_map(fn($s) => $s['incl_vat'], $summe), fn($v) => abs($v) >= 0.005);
        ksort($soll); ksort($ist);
        if (array_keys($soll) !== array_keys($ist)) return $signiert;
        foreach ($soll as $id => $v) if (abs($v - $ist[$id]) >= 0.005) return $signiert;
        $aus = [];
        foreach ($ist as $id => $_) $aus[] = self::betrag($summe[$id]['incl_vat'], $summe[$id]['excl_vat'], $summe[$id]['vat'], $id);
        return $aus;
    }

    private static function satzId(array $p): int
    {
        return (($p['typ'] ?? '') === 'F' || abs((float)($p['mwst'] ?? 19) - 7.0) < 0.01) ? self::VAT_ERMAESSIGT : self::VAT_NORMAL;
    }

    /** USt-Aufteilung des signierten Belegs, Nullzeilen entfallen. */
    private static function betraegeJeSatz(array $receipt): array
    {
        $aus = [];
        foreach ($receipt['amounts_per_vat_rate'] ?? [] as $e) {
            $brutto = round((float)$e['amount'], 2);
            if (abs($brutto) < 0.005) continue;
            $id = ClosingBuilder::vatDefinitionId((string)$e['vat_rate']);
            $aus[] = self::betragAusBrutto($brutto, $id);
        }
        return $aus;
    }

    private static function betragAusBrutto(float $brutto, int $id): array
    {
        $satz = $id === self::VAT_NORMAL ? 0.19 : ($id === self::VAT_ERMAESSIGT ? 0.07 : 0.0);
        $netto = $satz > 0 ? round($brutto / (1 + $satz), 2) : $brutto;
        return self::betrag($brutto, $netto, round($brutto - $netto, 2), $id);
    }

    private static function zahlbetrag(array $receipt): float
    {
        $summe = 0.0;
        foreach ($receipt['amounts_per_payment_type'] ?? [] as $e) $summe += (float)$e['amount'];
        return round($summe, 2);
    }

    private static function betrag(float $brutto, float $netto, float $mwst, int $id): array
    {
        return ['incl_vat' => $brutto, 'excl_vat' => $netto, 'vat' => $mwst, 'vat_definition_export_id' => $id];
    }

    private static function zahlart(string $typ, float $betrag): array
    {
        return ['type' => $typ, 'currency_code' => 'EUR', 'amount' => $betrag];
    }

    private static function zeile(string $typ, array $betraege, string $text, $menge, string $nummer, float $einzel, string $id, bool $storno): array
    {
        // Nachtraegliches Storno: Kennzeichen steht am Beleg (BON_STORNO), die Position
        // bekommt negative Menge. P_STORNO ist nach der TSE-Signatur nicht zulaessig.
        if ($storno) {
            $menge = -abs((float)$menge);
            $einzel = abs($einzel);
        }
        return [
            'business_case' => ['type' => $typ, 'amounts_per_vat_id' => $betraege],
            'in_house' => true,
            'storno' => false,
            'text' => $text,
            'item' => ['number' => $nummer, 'quantity' => (float)$menge, 'price_per_unit' => $einzel],
            'lineitem_export_id' => $id,
        ];
    }

    /** Zeichen, an denen die DSFinV-K-Annahme frueher gescheitert ist. */
    private static function saeubern(string $text): string
    {
        return str_replace(['@', '#', '$', '%', '^', '&', '*'], '-', $text);
    }
}
