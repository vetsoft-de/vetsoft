<?php
namespace Vetsoft\Buchhaltung;

/**
 * Erzeugt die beiden Zahlungseingangs-Dateien fuer DATEV und Lexware.
 *
 * DATEV EXTF folgt der DATEV-Formatversion 700 mit Buchungsstapel-Version 13
 * und CP1252. Lexware folgt der dokumentierten ASCII/ANSI-Schnittstelle fuer
 * Buchungsdaten der Desktop-Buchhaltung. Beide Exporte enthalten ausschliesslich
 * tatsaechliche Zahlungseingaege. Offene Behandlungserloese und Kassenbewegungen
 * gehoeren zum separaten ADDISON-Buchhaltungsjournal und werden hier nicht
 * ergaenzt. Die fachliche Kontenzuordnung bleibt wie im bisherigen Zahlungsexport.
 */
final class Exporteure
{
    /** @return list<string> */
    public static function datevSpalten(): array
    {
        $spalten = [
            'Umsatz (ohne Soll/Haben-Kz)', 'Soll/Haben-Kennzeichen', 'WKZ Umsatz', 'Kurs',
            'Basis-Umsatz', 'WKZ Basis-Umsatz', 'Konto', 'Gegenkonto (ohne BU-Schlüssel)',
            'BU-Schlüssel', 'Belegdatum', 'Belegfeld 1', 'Belegfeld 2', 'Skonto', 'Buchungstext',
            'Postensperre', 'Diverse Adressnummer', 'Geschäftspartnerbank', 'Sachverhalt',
            'Zinssperre', 'Beleglink',
        ];
        foreach (range(1, 8) as $nummer) {
            $spalten[] = 'Beleginfo - Art ' . $nummer;
            $spalten[] = 'Beleginfo - Inhalt ' . $nummer;
        }
        array_push(
            $spalten,
            'KOST1 - Kostenstelle', 'KOST2 - Kostenstelle', 'Kost-Menge',
            'EU-Land u. UStID (Bestimmung)', 'EU-Steuersatz (Bestimmung)',
            'Abw. Versteuerungsart', 'Sachverhalt L+L', 'Funktionsergänzung L+L',
            'BU 49 Hauptfunktionstyp', 'BU 49 Hauptfunktionsnummer', 'BU 49 Funktionsergänzung'
        );
        foreach (range(1, 20) as $nummer) {
            $spalten[] = 'Zusatzinformation - Art ' . $nummer;
            $spalten[] = 'Zusatzinformation- Inhalt ' . $nummer;
        }
        array_push(
            $spalten,
            'Stück', 'Gewicht', 'Zahlweise', 'Forderungsart', 'Veranlagungsjahr',
            'Zugeordnete Fälligkeit', 'Skontotyp', 'Auftragsnummer', 'Buchungstyp',
            'USt-Schlüssel (Anzahlungen)', 'EU-Land (Anzahlungen)',
            'Sachverhalt L+L (Anzahlungen)', 'EU-Steuersatz (Anzahlungen)',
            'Erlöskonto (Anzahlungen)', 'Herkunft-Kz', 'Leerfeld', 'KOST-Datum',
            'SEPA-Mandatsreferenz', 'Skontosperre', 'Gesellschaftername',
            'Beteiligtennummer', 'Identifikationsnummer', 'Zeichnernummer',
            'Postensperre bis', 'Bezeichnung SoBil-Sachverhalt',
            'Kennzeichen SoBil-Buchung', 'Festschreibung', 'Leistungsdatum',
            'Datum Zuord. Steuerperiode', 'Fälligkeit', 'Generalumkehr (GU)',
            'Steuersatz', 'Land', 'Abrechnungsreferenz', 'BVV-Position',
            'EU-Land u. UStID (Ursprung)', 'EU-Steuersatz (Ursprung)', 'Abw. Skontokonto'
        );
        return $spalten;
    }

    public static function datevExtf(object $db, string $von, string $bis): string
    {
        [$vonTag, $bisTag] = self::zeitraum($von, $bis);
        $wjBeginnVon = self::datevWirtschaftsjahr($vonTag);
        $wjBeginnBis = self::datevWirtschaftsjahr($bisTag);
        if ($wjBeginnVon->format('Y-m-d') !== $wjBeginnBis->format('Y-m-d')) {
            throw new \InvalidArgumentException('Ein DATEV-Buchungsstapel darf nur ein Wirtschaftsjahr umfassen');
        }

        $waehrung = self::konfigurationswert('fibu_waehrung', '/^[A-Z]{3}$/', 'Währung');
        $beraterNr = self::konfigurationswert('datev_berater_nr', '/^\d{4,7}$/', 'DATEV-Berater-Nr.');
        $mandantNr = self::konfigurationswert('datev_mandant_nr', '/^\d{1,5}$/', 'DATEV-Mandant-Nr.');
        $sachkontenlaenge = self::konfigurationswert('datev_sachkontenlaenge', '/^[4-8]$/', 'DATEV-Sachkontenlänge');
        $sachkontenrahmen = self::datevSachkontenrahmen();

        $header = array_fill(0, 31, '');
        $header[0] = self::datevText('EXTF');
        $header[1] = '700';
        $header[2] = '21';
        $header[3] = self::datevText('Buchungsstapel');
        $header[4] = '13';
        $header[5] = date('YmdHis') . '000';
        $header[7] = self::datevText('VS');
        $header[8] = self::datevText('VetsoftOffice');
        $header[9] = self::datevText('');
        $header[10] = $beraterNr;
        $header[11] = $mandantNr;
        $header[12] = $wjBeginnVon->format('Ymd');
        $header[13] = $sachkontenlaenge;
        $header[14] = $vonTag->format('Ymd');
        $header[15] = $bisTag->format('Ymd');
        $header[16] = self::datevText('Kasseneingang ' . $vonTag->format('Ymd') . '-' . $bisTag->format('Ymd'));
        $header[17] = self::datevText('');
        $header[18] = '1';
        $header[19] = '0';
        $header[20] = '0';
        $header[21] = self::datevText($waehrung);
        $header[23] = self::datevText('');
        $header[26] = self::datevText($sachkontenrahmen);
        $header[29] = self::datevText('');
        $header[30] = self::datevText('');

        $zeilen = [implode(';', $header)];
        $zeilen[] = implode(';', array_map([self::class, 'datevText'], self::datevSpalten()));
        foreach (self::posten($db, $vonTag, $bisTag) as $posten) {
            $zeilen[] = self::datevZeile($posten);
        }
        return implode("\r\n", $zeilen) . "\r\n";
    }

    public static function lexwareAscii(object $db, string $von, string $bis): string
    {
        [$vonTag, $bisTag] = self::zeitraum($von, $bis);
        if ($vonTag->format('Y') !== $bisTag->format('Y')) {
            throw new \InvalidArgumentException('Ein Lexware-Buchungsimport darf nur ein Kalenderjahr umfassen');
        }

        $kopf = [
            'Belegdatum', 'Buchungsdatum', 'Buchungsperiode', 'Belegnummernkreis',
            'Belegnummer', 'Buchungstext', 'Buchungsbetrag', 'Sollkonto', 'Habenkonto',
            'Steuerschlüssel', 'Kostenstelle', 'Kostenträger', 'Zusatzangaben',
            'Leistungsdatum', 'EU Land', 'EU %', 'USt-IDNr.',
        ];
        $zeilen = [implode(';', array_map([self::class, 'lexwareText'], $kopf))];
        foreach (self::posten($db, $vonTag, $bisTag) as $posten) {
            $zeilen[] = self::lexwareZeile($posten);
        }
        return implode("\r\n", $zeilen) . "\r\n";
    }

    public static function cp1252(string $inhalt): string
    {
        if (function_exists('iconv')) {
            $konvertiert = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $inhalt);
            if ($konvertiert !== false) {
                return $konvertiert;
            }
        }
        throw new \RuntimeException('Die Buchhaltungsdatei konnte nicht nach Windows-1252 umgewandelt werden');
    }

    /**
     * Liefert die normalisierten Zahlungsposten auch fuer konfigurierbare
     * Exportprofile. Die festen DATEV-/Lexware-Exporte verwenden weiterhin
     * ausschliesslich die bisherigen Felder.
     *
     * @return list<array<string, mixed>>
     */
    public static function zahlungsposten(object $db, string $von, string $bis): array
    {
        [$vonTag, $bisTag] = self::zeitraum($von, $bis);
        return self::posten($db, $vonTag, $bisTag);
    }

    /** @return list<array<string, mixed>> */
    private static function posten(object $db, \DateTimeImmutable $von, \DateTimeImmutable $bis): array
    {
        $db->query_params(
            "SELECT b.bezahlt_id, to_char(b.datum, 'YYYY-MM-DD'), b.typ, " .
            "(b.brutto_a - COALESCE(b.brutto_abgabemed, 0)), COALESCE(b.brutto_abgabemed, 0), b.brutto_b, bes.name, " .
            "b.behandlung_id, r.rechnungnummer, bes.besitzer_id, bes.vorname, pat.name, b.betrag, b.transaction_id::text " .
            "FROM vs_bezahlt b JOIN vs_behandlung beh ON b.behandlung_id = beh.behandlung_id " .
            "JOIN vs_patient pat ON beh.patient_id = pat.patient_id " .
            "JOIN vs_besitzer bes ON pat.besitzer_id = bes.besitzer_id " .
            "LEFT JOIN vs_rechnung r ON b.rechnung_id = r.rechnung_id " .
            "WHERE b.datum >= $1 AND b.datum <= $2 ORDER BY b.datum, b.bezahlt_id",
            [$von->format('Y-m-d'), $bis->format('Y-m-d')]
        );
        $rohzeilen = [];
        while ($row = $db->fetch_row()) {
            $rohzeilen[] = $row;
        }
        $db->free_result();

        $posten = [];
        foreach ($rohzeilen as $row) {
            $typ = trim((string)$row[2]);
            $datum = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)$row[1]);
            if ($datum === false) {
                throw new \RuntimeException('Ungültiges Zahlungsdatum im Buchhaltungsexport');
            }
            $anteile = [
                'L' => ['label' => 'Praxis', 'wert' => $row[3], 'konto' => 'fibu_praxis'],
                'M' => ['label' => 'Arzneimittel', 'wert' => $row[4], 'konto' => 'fibu_arznei'],
                'F' => ['label' => 'Tierfutter', 'wert' => $row[5], 'konto' => 'fibu_futter'],
            ];
            $zahlweise = match ($typ) {
                'B' => 'Bar',
                'K' => 'Karte',
                'U' => 'Überweisung',
                'S' => 'Bank',
                default => throw new \RuntimeException('Nicht unterstützte Zahlungsart im Buchhaltungsexport: ' . $typ),
            };
            $besitzer = trim((string)($row[10] ?? '') . ' ' . (string)$row[6]);
            foreach ($anteile as $code => $anteil) {
                $betrag = round((float)$anteil['wert'], 2);
                if (abs($betrag) < 0.005) continue;
                $posten[] = [
                    'beleg' => 'VS' . (int)$row[0] . '-' . $code,
                    'datum' => $datum,
                    'betrag' => $betrag,
                    'text' => self::buchungstext($typ, (string)$anteil['label'], (string)$row[6]),
                    'konto' => self::zahlungskonto($typ, $code),
                    'gegenkonto' => self::erloeskonto((string)$anteil['konto']),
                    'bezahlt_id' => (int)$row[0],
                    'behandlung_id' => (int)$row[7],
                    'rechnungsnummer' => (string)($row[8] ?? ''),
                    'besitzer_id' => (int)$row[9],
                    'besitzer' => $besitzer,
                    'patient' => (string)($row[11] ?? ''),
                    'zahlbetrag' => round((float)$row[12], 2),
                    'transaktion' => (string)($row[13] ?? ''),
                    'zahlweise' => $zahlweise,
                    'leistungsart' => (string)$anteil['label'],
                    'soll_haben' => $betrag < 0 ? 'H' : 'S',
                ];
            }
        }
        return $posten;
    }

    private static function buchungstext(string $typ, string $art, string $name): string
    {
        $zahlart = match ($typ) {
            'B' => 'Bar',
            'K' => 'Karte',
            'U' => 'Überweisung',
            'S' => 'Bank',
            default => throw new \RuntimeException('Nicht unterstützte Zahlungsart im Buchhaltungsexport: ' . $typ),
        };
        return 'Kasseneingang ' . $zahlart . ' ' . $art . ' ' . $name;
    }

    private static function zahlungskonto(string $typ, string $artcode): string
    {
        $name = match ($typ) {
            'B' => 'fibu_kasse',
            'K', 'U' => $artcode === 'L' ? 'fibu_bank_praxis' : 'fibu_bank_apo',
            'S' => 'fibu_bank2_praxis',
            default => throw new \RuntimeException('Nicht unterstützte Zahlungsart im Buchhaltungsexport: ' . $typ),
        };
        return self::konfigurationswert($name, '/^\d{1,9}$/', 'Fibu-Konto ' . $name);
    }

    private static function erloeskonto(string $name): string
    {
        return self::konfigurationswert($name, '/^\d{1,9}$/', 'Fibu-Konto ' . $name);
    }

    /** @param array<string, mixed> $posten */
    private static function datevZeile(array $posten): string
    {
        $felder = array_fill(0, 125, '');
        $betrag = (float)$posten['betrag'];
        $felder[0] = number_format(abs($betrag), 2, ',', '');
        $felder[1] = self::datevText($betrag < 0 ? 'H' : 'S');
        $felder[6] = (string)$posten['konto'];
        $felder[7] = (string)$posten['gegenkonto'];
        $felder[9] = $posten['datum']->format('dm');
        $felder[10] = self::datevText((string)$posten['beleg']);
        $felder[13] = self::datevText(self::kuerzen((string)$posten['text'], 60));
        $felder[113] = '0';
        return implode(';', $felder);
    }

    /** @param array<string, mixed> $posten */
    private static function lexwareZeile(array $posten): string
    {
        $betrag = (float)$posten['betrag'];
        $sollkonto = $betrag < 0 ? $posten['gegenkonto'] : $posten['konto'];
        $habenkonto = $betrag < 0 ? $posten['konto'] : $posten['gegenkonto'];
        $felder = [
            $posten['datum']->format('d.m.Y'),
            $posten['datum']->format('d.m.Y'),
            (string)(int)$posten['datum']->format('n'),
            self::lexwareText('VS'),
            self::lexwareText((string)$posten['beleg']),
            self::lexwareText(self::kuerzen((string)$posten['text'], 79)),
            number_format(abs($betrag), 2, ',', ''),
            (string)$sollkonto,
            (string)$habenkonto,
            '',
            self::lexwareText(''),
            self::lexwareText(''),
            '',
            '',
            self::lexwareText(''),
            '',
            self::lexwareText(''),
        ];
        return implode(';', $felder);
    }

    /** @return array{0:\DateTimeImmutable,1:\DateTimeImmutable} */
    private static function zeitraum(string $von, string $bis): array
    {
        $vonTag = \DateTimeImmutable::createFromFormat('!Y-m-d', $von);
        $bisTag = \DateTimeImmutable::createFromFormat('!Y-m-d', $bis);
        if ($vonTag === false || $vonTag->format('Y-m-d') !== $von || $bisTag === false || $bisTag->format('Y-m-d') !== $bis) {
            throw new \InvalidArgumentException('Zeitraum enthält ein ungültiges Datum');
        }
        if ($bisTag < $vonTag) {
            throw new \InvalidArgumentException('Das Enddatum liegt vor dem Startdatum');
        }
        return [$vonTag, $bisTag];
    }

    private static function datevWirtschaftsjahr(\DateTimeImmutable $tag): \DateTimeImmutable
    {
        $mmdd = self::konfigurationswert('datev_wj_beginn', '/^\d{4}$/', 'DATEV-Wirtschaftsjahresbeginn');
        $monat = (int)substr($mmdd, 2, 2);
        $tagImMonat = (int)substr($mmdd, 0, 2);
        if (!checkdate($monat, $tagImMonat, 2000)) {
            throw new \RuntimeException('DATEV-Wirtschaftsjahresbeginn muss im Format TTMM ein gültiges Datum sein');
        }
        $beginn = new \DateTimeImmutable(sprintf('%04d-%02d-%02d', (int)$tag->format('Y'), $monat, $tagImMonat));
        if ($tag < $beginn) {
            $beginn = $beginn->modify('-1 year');
        }
        return $beginn;
    }

    private static function datevSachkontenrahmen(): string
    {
        $wert = defined('datev_kontenrahmen') ? trim((string)constant('datev_kontenrahmen')) : '';
        if (preg_match('/^SKR(\d{2})$/i', $wert, $treffer)) return $treffer[1];
        if (preg_match('/^\d{2}$/', $wert)) return $wert;
        return '';
    }

    private static function konfigurationswert(string $name, string $muster, string $bezeichnung): string
    {
        if (!defined($name)) {
            throw new \RuntimeException($bezeichnung . ' ist in den Fibu-Einstellungen nicht konfiguriert');
        }
        $wert = trim((string)constant($name));
        if (!preg_match($muster, $wert)) {
            throw new \RuntimeException($bezeichnung . ' hat keinen gültigen Wert');
        }
        return $wert;
    }

    private static function kuerzen(string $text, int $laenge): string
    {
        $text = trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text));
        return function_exists('mb_substr') ? mb_substr($text, 0, $laenge, 'UTF-8') : substr($text, 0, $laenge);
    }

    private static function datevText(string $text): string
    {
        return '"' . str_replace('"', '""', str_replace("\r", ' ', str_replace("\n", ' ', $text))) . '"';
    }

    private static function lexwareText(string $text): string
    {
        return self::datevText($text);
    }
}
