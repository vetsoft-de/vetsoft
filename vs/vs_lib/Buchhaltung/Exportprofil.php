<?php
namespace Vetsoft\Buchhaltung;

/**
 * Frei konfigurierbare CSV-Exportprofile fuer die Steuerberatung.
 *
 * Ein Profil waehlt nur aus fest definierten Datenbausteinen und Feldern.
 * Es gibt keine freien SQL-Abfragen und keine Formeln. Ein solches Profil
 * ist ein Datentransfer zum Empfaengerprogramm und kein automatisch
 * ausgeglichener DATEV-/Lexware-Buchungsstapel.
 */
final class Exportprofil
{
    private const GRUPPEN = [
        'behandlungserloese' => [
            'label' => 'Behandlungserlöse (bezahlt und unbezahlt)',
            'hinweis' => 'Erzeugte Erlöszeilen aus Behandlungen mit Positionen, auch wenn noch nichts bezahlt wurde.',
        ],
        'zahlungen' => [
            'label' => 'Zahlungseingänge',
            'hinweis' => 'Tatsächliche Zahlungen (Bar, Karte, Überweisung, Bank), aufgeteilt nach Praxis, Arzneimittel und Tierfutter.',
        ],
        'kassenbewegungen' => [
            'label' => 'Kassenbewegungen',
            'hinweis' => 'Privatentnahme, Privateinlage, Auszahlung und Geldtransit; Anfangsbestand und Kassenzähldifferenz bleiben außen vor.',
        ],
    ];

    private const FELDER = [
        'quelle' => ['label' => 'Quelle', 'gruppen' => ['behandlungserloese', 'zahlungen', 'kassenbewegungen']],
        'datum' => ['label' => 'Datum', 'gruppen' => ['behandlungserloese', 'zahlungen', 'kassenbewegungen']],
        'behandlung_id' => ['label' => 'Behandlungs-ID', 'gruppen' => ['behandlungserloese', 'zahlungen']],
        'bezahlt_id' => ['label' => 'Zahlungs-ID', 'gruppen' => ['zahlungen']],
        'kassenbewegung_id' => ['label' => 'Kassenbewegungs-ID', 'gruppen' => ['kassenbewegungen']],
        'steuersatz' => ['label' => 'Steuersatz', 'gruppen' => ['behandlungserloese']],
        'betrag' => ['label' => 'Betrag', 'gruppen' => ['behandlungserloese', 'zahlungen', 'kassenbewegungen']],
        'soll_haben' => ['label' => 'Soll/Haben', 'gruppen' => ['behandlungserloese', 'zahlungen', 'kassenbewegungen']],
        'konto' => ['label' => 'Konto', 'gruppen' => ['behandlungserloese', 'zahlungen', 'kassenbewegungen']],
        'gegenkonto' => ['label' => 'Gegenkonto', 'gruppen' => ['behandlungserloese', 'zahlungen', 'kassenbewegungen']],
        'beleg' => ['label' => 'Beleg', 'gruppen' => ['behandlungserloese', 'zahlungen', 'kassenbewegungen']],
        'buchungstext' => ['label' => 'Buchungstext', 'gruppen' => ['behandlungserloese', 'zahlungen', 'kassenbewegungen']],
        'rechnungsnummer' => ['label' => 'Rechnungsnummer', 'gruppen' => ['behandlungserloese', 'zahlungen']],
        'besitzer_id' => ['label' => 'Besitzer-ID', 'gruppen' => ['behandlungserloese', 'zahlungen']],
        'besitzer' => ['label' => 'Besitzer', 'gruppen' => ['behandlungserloese', 'zahlungen']],
        'patient' => ['label' => 'Patient', 'gruppen' => ['behandlungserloese', 'zahlungen']],
        'zahlweise' => ['label' => 'Zahlweise', 'gruppen' => ['zahlungen']],
        'zahlbetrag' => ['label' => 'Zahlbetrag gesamt', 'gruppen' => ['zahlungen']],
        'leistungsart' => ['label' => 'Leistungsart', 'gruppen' => ['zahlungen']],
        'bewegungsart' => ['label' => 'Bewegungsart', 'gruppen' => ['kassenbewegungen']],
        'beschreibung' => ['label' => 'Beschreibung', 'gruppen' => ['kassenbewegungen']],
    ];

    private const FORMAT_OPTIONEN = [
        'trennzeichen' => [
            ['wert' => 'semikolon', 'label' => 'Semikolon (;)'],
            ['wert' => 'komma', 'label' => 'Komma (,)'],
            ['wert' => 'tab', 'label' => 'Tabulator'],
            ['wert' => 'pipe', 'label' => 'Senkrechter Strich (|)'],
        ],
        'kodierung' => [
            ['wert' => 'utf-8', 'label' => 'UTF-8'],
            ['wert' => 'utf-8-bom', 'label' => 'UTF-8 mit BOM (für Excel)'],
            ['wert' => 'windows-1252', 'label' => 'Windows-1252 (ANSI)'],
        ],
        'datum' => [
            ['wert' => 'dd.mm.jjjj', 'label' => 'TT.MM.JJJJ (01.02.2026)'],
            ['wert' => 'd.m.jjjj', 'label' => 'T.M.JJJJ (1.2.2026)'],
            ['wert' => 'jjjj-mm-tt', 'label' => 'JJJJ-MM-TT (2026-02-01)'],
            ['wert' => 'ttmmjjjj', 'label' => 'TTMMJJJJ (01022026)'],
        ],
        'dezimaltrennzeichen' => [
            ['wert' => ',', 'label' => 'Komma (12,34)'],
            ['wert' => '.', 'label' => 'Punkt (12.34)'],
        ],
        'tausendertrennzeichen' => [
            ['wert' => '', 'label' => 'Kein Tausenderzeichen'],
            ['wert' => '.', 'label' => 'Punkt (1.234,56)'],
            ['wert' => ',', 'label' => 'Komma (1,234.56)'],
        ],
        'betrag_vorzeichen' => [
            ['wert' => 'mit_vorzeichen', 'label' => 'Vorzeichen erhalten'],
            ['wert' => 'absolut', 'label' => 'Betrag absolut (Richtung in Soll/Haben)'],
        ],
        'zeilenende' => [
            ['wert' => 'crlf', 'label' => 'Windows (CR/LF)'],
            ['wert' => 'lf', 'label' => 'Linux/macOS (LF)'],
        ],
    ];

    private const FORMAT_STANDARD = [
        'trennzeichen' => 'semikolon',
        'kodierung' => 'utf-8',
        'kopfzeile' => true,
        'datum' => 'dd.mm.jjjj',
        'dezimaltrennzeichen' => ',',
        'tausendertrennzeichen' => '',
        'betrag_vorzeichen' => 'mit_vorzeichen',
        'zeilenende' => 'crlf',
    ];

    /** @return array<string, array{label:string,hinweis:string}> */
    public static function gruppen(): array
    {
        return self::GRUPPEN;
    }

    /** @return array<string, array{label:string,gruppen:list<string>}> */
    public static function felder(): array
    {
        return self::FELDER;
    }

    public static function metadaten(): array
    {
        return [
            'gruppen' => self::GRUPPEN,
            'felder' => self::FELDER,
            'formatOptionen' => self::FORMAT_OPTIONEN,
            'standard' => self::standardKonfiguration(),
        ];
    }

    public static function standardKonfiguration(): array
    {
        return [
            'gruppen' => ['behandlungserloese'],
            'spalten' => [
                ['feld' => 'datum', 'titel' => 'Datum'],
                ['feld' => 'behandlung_id', 'titel' => 'Behandlungs-ID'],
                ['feld' => 'steuersatz', 'titel' => 'Steuersatz'],
                ['feld' => 'betrag', 'titel' => 'Betrag'],
                ['feld' => 'soll_haben', 'titel' => 'Soll/Haben'],
                ['feld' => 'konto', 'titel' => 'Konto'],
                ['feld' => 'gegenkonto', 'titel' => 'Gegenkonto'],
                ['feld' => 'rechnungsnummer', 'titel' => 'Rechnungsnummer'],
                ['feld' => 'besitzer', 'titel' => 'Besitzer'],
            ],
            'format' => self::FORMAT_STANDARD,
        ];
    }

    public static function tabelleVorhanden(object $db): bool
    {
        $db->query("SELECT to_regclass('vs_buchhaltung_exportprofil') IS NOT NULL");
        $row = $db->fetch_row();
        $db->free_result();
        return $row && ($row[0] === true || $row[0] === 't' || $row[0] === '1');
    }

    /** @return array{gruppen:list<string>,spalten:list<array{feld:string,titel:string}>,format:array<string,mixed>} */
    public static function normalisiereKonfiguration(mixed $roh): array
    {
        if (!is_array($roh)) {
            throw new \InvalidArgumentException('Die Profilkonfiguration fehlt oder ist ungültig');
        }

        $gruppen = $roh['gruppen'] ?? null;
        if (!is_array($gruppen)) {
            throw new \InvalidArgumentException('Bitte mindestens einen Datenbaustein auswählen');
        }
        $gewaehlt = [];
        foreach ($gruppen as $gruppe) {
            $gruppe = (string)$gruppe;
            if (!isset(self::GRUPPEN[$gruppe])) {
                throw new \InvalidArgumentException('Unbekannter Datenbaustein: ' . $gruppe);
            }
            $gewaehlt[$gruppe] = true;
        }
        $gruppen = array_values(array_intersect(array_keys(self::GRUPPEN), array_keys($gewaehlt)));
        if (!$gruppen) {
            throw new \InvalidArgumentException('Bitte mindestens einen Datenbaustein auswählen');
        }

        $spaltenRoh = $roh['spalten'] ?? null;
        if (!is_array($spaltenRoh) || !$spaltenRoh) {
            throw new \InvalidArgumentException('Bitte mindestens eine Ausgabespalte auswählen');
        }
        if (count($spaltenRoh) > 60) {
            throw new \InvalidArgumentException('Ein Exportprofil darf höchstens 60 Spalten enthalten');
        }
        $spalten = [];
        $gesehen = [];
        foreach ($spaltenRoh as $eintrag) {
            if (!is_array($eintrag)) {
                throw new \InvalidArgumentException('Ungültige Spaltenkonfiguration');
            }
            $feld = trim((string)($eintrag['feld'] ?? ''));
            if (!isset(self::FELDER[$feld])) {
                throw new \InvalidArgumentException('Unbekanntes Ausgabefeld: ' . $feld);
            }
            if (isset($gesehen[$feld])) {
                throw new \InvalidArgumentException('Das Ausgabefeld ' . self::FELDER[$feld]['label'] . ' ist doppelt gewählt');
            }
            if (!array_intersect(self::FELDER[$feld]['gruppen'], $gruppen)) {
                throw new \InvalidArgumentException(
                    'Das Ausgabefeld ' . self::FELDER[$feld]['label'] . ' gehört nicht zu den gewählten Datenbausteinen'
                );
            }
            $titel = trim((string)($eintrag['titel'] ?? ''));
            if ($titel === '') {
                $titel = self::FELDER[$feld]['label'];
            }
            if (self::textLaenge($titel) > 80) {
                throw new \InvalidArgumentException('Ein Spaltentitel darf höchstens 80 Zeichen lang sein');
            }
            if ($titel === '') {
                throw new \InvalidArgumentException('Ein Spaltentitel darf nicht leer sein');
            }
            if (preg_match('/[\r\n\x00]/', $titel)) {
                throw new \InvalidArgumentException('Ein Spaltentitel darf keine Zeilenumbrüche enthalten');
            }
            $gesehen[$feld] = true;
            $spalten[] = ['feld' => $feld, 'titel' => $titel];
        }

        $formatRoh = is_array($roh['format'] ?? null) ? $roh['format'] : [];
        $format = self::FORMAT_STANDARD;
        foreach (array_keys(self::FORMAT_STANDARD) as $schluessel) {
            if (!array_key_exists($schluessel, $formatRoh)) {
                continue;
            }
            if ($schluessel === 'kopfzeile') {
                $wert = filter_var($formatRoh[$schluessel], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($wert === null) {
                    throw new \InvalidArgumentException('Die Kopfzeilen-Einstellung ist ungültig');
                }
                $format[$schluessel] = $wert;
                continue;
            }
            $erlaubt = array_column(self::FORMAT_OPTIONEN[$schluessel], 'wert');
            $wert = (string)$formatRoh[$schluessel];
            if (!in_array($wert, $erlaubt, true)) {
                throw new \InvalidArgumentException('Ungültige Formatoption: ' . $schluessel);
            }
            $format[$schluessel] = $wert;
        }
        if ($format['dezimaltrennzeichen'] === $format['tausendertrennzeichen']) {
            throw new \InvalidArgumentException('Dezimal- und Tausendertrennzeichen müssen verschieden sein');
        }

        return ['gruppen' => $gruppen, 'spalten' => $spalten, 'format' => $format];
    }

    /** @return array{0:\DateTimeImmutable,1:\DateTimeImmutable} */
    public static function zeitraum(string $von, string $bis): array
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

    public static function vorschau(object $db, array $konfiguration, string $von, string $bis, int $limit = 50): array
    {
        $konfiguration = self::normalisiereKonfiguration($konfiguration);
        self::zeitraum($von, $bis);
        $limit = max(1, min(100, $limit));
        $zeilen = self::zeilen($db, $konfiguration, $von, $bis);
        $gesamt = count($zeilen);
        $ausgabe = self::formatiereZeilen(array_slice($zeilen, 0, $limit), $konfiguration);
        return [
            'spalten' => $ausgabe['spalten'],
            'zeilen' => $ausgabe['zeilen'],
            'gesamt' => $gesamt,
            'warnungen' => self::warnungen($konfiguration),
        ];
    }

    public static function csv(object $db, array $konfiguration, string $von, string $bis): string
    {
        $konfiguration = self::normalisiereKonfiguration($konfiguration);
        self::zeitraum($von, $bis);
        $ausgabe = self::formatiereZeilen(self::zeilen($db, $konfiguration, $von, $bis), $konfiguration);
        $format = $konfiguration['format'];
        $trennzeichen = match ($format['trennzeichen']) {
            'semikolon' => ';',
            'komma' => ',',
            'tab' => "\t",
            'pipe' => '|',
            default => throw new \InvalidArgumentException('Ungültiges Trennzeichen'),
        };
        $zeilenende = $format['zeilenende'] === 'lf' ? "\n" : "\r\n";
        $fp = fopen('php://temp', 'w+');
        if ($fp === false) {
            throw new \RuntimeException('Temporärer CSV-Puffer konnte nicht geöffnet werden');
        }
        if ($format['kopfzeile']) {
            fputcsv($fp, $ausgabe['spalten'], $trennzeichen, '"', '', $zeilenende);
        }
        foreach ($ausgabe['zeilen'] as $zeile) {
            fputcsv($fp, $zeile, $trennzeichen, '"', '', $zeilenende);
        }
        rewind($fp);
        $inhalt = (string)stream_get_contents($fp);
        fclose($fp);

        if ($format['kodierung'] === 'windows-1252') {
            $inhalt = Exporteure::cp1252($inhalt);
        } elseif ($format['kodierung'] === 'utf-8-bom') {
            $inhalt = "\xEF\xBB\xBF" . $inhalt;
        }
        return $inhalt;
    }

    public static function dateiname(string $bezeichnung, string $von, string $bis): string
    {
        $ascii = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT', $bezeichnung) : $bezeichnung;
        $ascii = (string)($ascii === false ? $bezeichnung : $ascii);
        $slug = trim((string)preg_replace('/[^A-Za-z0-9_-]+/', '_', $ascii), '_');
        if ($slug === '') {
            $slug = 'Exportprofil';
        }
        $slug = substr($slug, 0, 60);
        return $slug . '_' . $von . '_bis_' . $bis . '.csv';
    }

    /** @return list<string> */
    private static function warnungen(array $konfiguration): array
    {
        $warnungen = [];
        $gruppen = $konfiguration['gruppen'];
        $felder = array_column($konfiguration['spalten'], 'feld');
        if (in_array('behandlungserloese', $gruppen, true) && in_array('zahlungen', $gruppen, true)) {
            $warnungen[] = 'Behandlungserlöse und Zahlungen können dieselben Vorgänge aus zwei Perspektiven enthalten. Beim Addieren der Beträge droht eine Doppelzählung; ein ausgeglichener Buchungsstapel entsteht dadurch nicht automatisch.';
        }
        if ($konfiguration['format']['betrag_vorzeichen'] === 'absolut' && !in_array('soll_haben', $felder, true)) {
            $warnungen[] = 'Die Beträge werden absolut ausgegeben, aber die Spalte Soll/Haben ist nicht gewählt. Die Buchungsrichtung geht dadurch verloren.';
        }
        return $warnungen;
    }

    /** @return list<array<string, mixed>> */
    private static function zeilen(object $db, array $konfiguration, string $von, string $bis): array
    {
        $zeilen = [];
        $aktiv = array_flip($konfiguration['gruppen']);
        if (isset($aktiv['behandlungserloese'])) {
            $zeilen = array_merge($zeilen, self::behandlungserloese($db, $von, $bis));
        }
        if (isset($aktiv['zahlungen'])) {
            $zeilen = array_merge($zeilen, self::zahlungen($db, $von, $bis));
        }
        if (isset($aktiv['kassenbewegungen'])) {
            $zeilen = array_merge($zeilen, self::kassenbewegungen($db, $von, $bis));
        }
        usort($zeilen, static function (array $a, array $b): int {
            return strcmp((string)$a['datum'], (string)$b['datum'])
                ?: ((int)($a['_rang'] ?? 0) <=> (int)($b['_rang'] ?? 0))
                ?: strcmp((string)($a['_ordnung'] ?? ''), (string)($b['_ordnung'] ?? ''));
        });
        return $zeilen;
    }

    /** @return list<array<string, mixed>> */
    private static function behandlungserloese(object $db, string $von, string $bis): array
    {
        $db->query_params(
            "SELECT b.behandlung_id, to_char(b.datum, 'YYYY-MM-DD'), b.brutto_a, b.brutto_b, " .
            "r.rechnungnummer, bes.besitzer_id, bes.vorname, bes.name, pat.name " .
            "FROM vs_behandlung b " .
            "JOIN vs_patient pat ON b.patient_id = pat.patient_id " .
            "JOIN vs_besitzer bes ON pat.besitzer_id = bes.besitzer_id " .
            "LEFT JOIN vs_rechnung r ON b.rechnung_id = r.rechnung_id " .
            "WHERE b.datum >= $1 AND b.datum <= $2 " .
            "AND (b.brutto_a > 0 OR b.brutto_b > 0) " .
            "AND EXISTS (SELECT 1 FROM vs_behposition pos WHERE pos.behandlung_id = b.behandlung_id) " .
            "ORDER BY b.datum, b.behandlung_id",
            [$von, $bis]
        );
        $ergebnis = [];
        while ($row = $db->fetch_row()) {
            $behandlungId = (int)$row[0];
            $datum = (string)$row[1];
            $rechnungsnummer = (string)($row[4] ?? '');
            $besitzerId = (int)$row[5];
            $besitzer = trim((string)($row[6] ?? '') . ' ' . (string)$row[7]);
            $patient = (string)($row[8] ?? '');
            $beleg = trim($rechnungsnummer) !== '' ? $rechnungsnummer : 'BEH' . $behandlungId;
            foreach ([[19, $row[2], '4400', 'generiert_19'], [7, $row[3], '4300', 'generiert_7']] as $teil) {
                [$satz, $wert, $konto, $transaktion] = $teil;
                $betrag = round((float)$wert, 2);
                if ($betrag <= 0) continue;
                $ergebnis[] = [
                    'quelle' => 'Behandlungserlös',
                    'datum' => $datum,
                    'behandlung_id' => $behandlungId,
                    'bezahlt_id' => '',
                    'kassenbewegung_id' => '',
                    'steuersatz' => (float)$satz,
                    'betrag' => $betrag,
                    'soll_haben' => 'S',
                    'konto' => $konto,
                    'gegenkonto' => (string)$besitzerId,
                    'beleg' => $beleg,
                    'buchungstext' => 'Behandlungserlös ' . $satz . ' %',
                    'rechnungsnummer' => $rechnungsnummer,
                    'besitzer_id' => $besitzerId,
                    'besitzer' => $besitzer,
                    'patient' => $patient,
                    'zahlweise' => '',
                    'zahlbetrag' => '',
                    'leistungsart' => '',
                    'bewegungsart' => '',
                    'beschreibung' => '',
                    '_rang' => 0,
                    '_ordnung' => str_pad((string)$behandlungId, 12, '0', STR_PAD_LEFT) . '-' . $satz . '-' . $transaktion,
                ];
            }
        }
        $db->free_result();
        return $ergebnis;
    }

    /** @return list<array<string, mixed>> */
    private static function zahlungen(object $db, string $von, string $bis): array
    {
        $ergebnis = [];
        foreach (Exporteure::zahlungsposten($db, $von, $bis) as $posten) {
            $betrag = (float)$posten['betrag'];
            $ergebnis[] = [
                'quelle' => 'Zahlung',
                'datum' => $posten['datum']->format('Y-m-d'),
                'behandlung_id' => (int)$posten['behandlung_id'],
                'bezahlt_id' => (int)$posten['bezahlt_id'],
                'kassenbewegung_id' => '',
                'steuersatz' => '',
                'betrag' => $betrag,
                'soll_haben' => $betrag < 0 ? 'H' : 'S',
                'konto' => (string)$posten['konto'],
                'gegenkonto' => (string)$posten['gegenkonto'],
                'beleg' => (string)$posten['beleg'],
                'buchungstext' => (string)$posten['text'],
                'rechnungsnummer' => (string)$posten['rechnungsnummer'],
                'besitzer_id' => (int)$posten['besitzer_id'],
                'besitzer' => (string)$posten['besitzer'],
                'patient' => (string)$posten['patient'],
                'zahlweise' => (string)$posten['zahlweise'],
                'zahlbetrag' => (float)$posten['zahlbetrag'],
                'leistungsart' => (string)$posten['leistungsart'],
                'bewegungsart' => '',
                'beschreibung' => '',
                '_rang' => 1,
                '_ordnung' => str_pad((string)$posten['bezahlt_id'], 12, '0', STR_PAD_LEFT) . '-' . (string)$posten['beleg'],
            ];
        }
        return $ergebnis;
    }

    /** @return list<array<string, mixed>> */
    private static function kassenbewegungen(object $db, string $von, string $bis): array
    {
        $db->query_params(
            "SELECT kb.kasseb_id, to_char(kb.datum, 'YYYY-MM-DD'), kb.betrag, kb.gv_typ, kb.beschreibung " .
            "FROM vs_kasseb kb WHERE kb.datum >= $1 AND kb.datum <= $2 " .
            "AND kb.gv_typ IN ('Privatentnahme', 'Geldtransit', 'Auszahlung', 'Privateinlage') " .
            "ORDER BY kb.datum, kb.kasseb_id",
            [$von, $bis]
        );
        $ergebnis = [];
        while ($row = $db->fetch_row()) {
            $betrag = round((float)$row[2], 2);
            $typ = (string)$row[3];
            if ($typ === 'Geldtransit') {
                $typ = $betrag < 0 ? 'Geldtransit ab' : 'Geldtransit zu';
            }
            $konto = match ((string)$row[3]) {
                'Privatentnahme' => '2100',
                'Geldtransit' => '1460',
                'Auszahlung' => '6300',
                'Privateinlage' => '2180',
                default => '',
            };
            $ergebnis[] = [
                'quelle' => 'Kassenbewegung',
                'datum' => (string)$row[1],
                'behandlung_id' => '',
                'bezahlt_id' => '',
                'kassenbewegung_id' => (int)$row[0],
                'steuersatz' => '',
                'betrag' => $betrag,
                'soll_haben' => $betrag < 0 ? 'H' : 'S',
                'konto' => $konto,
                'gegenkonto' => '1461',
                'beleg' => 'KASSENBUCH',
                'buchungstext' => 'Kassenbewegung ' . $typ,
                'rechnungsnummer' => '',
                'besitzer_id' => '',
                'besitzer' => '',
                'patient' => '',
                'zahlweise' => '',
                'zahlbetrag' => '',
                'leistungsart' => '',
                'bewegungsart' => $typ,
                'beschreibung' => (string)($row[4] ?? ''),
                '_rang' => 2,
                '_ordnung' => str_pad((string)$row[0], 12, '0', STR_PAD_LEFT),
            ];
        }
        $db->free_result();
        return $ergebnis;
    }

    /** @return array{spalten:list<string>,zeilen:list<list<string>>} */
    private static function formatiereZeilen(array $zeilen, array $konfiguration): array
    {
        $spalten = array_column($konfiguration['spalten'], 'titel');
        $ausgabe = [];
        foreach ($zeilen as $zeile) {
            $werte = [];
            foreach ($konfiguration['spalten'] as $spalte) {
                $werte[] = self::formatiereWert($spalte['feld'], $zeile[$spalte['feld'] ?? ''] ?? '', $konfiguration['format']);
            }
            $ausgabe[] = $werte;
        }
        return ['spalten' => $spalten, 'zeilen' => $ausgabe];
    }

    private static function formatiereWert(string $feld, mixed $wert, array $format): string
    {
        if ($wert === null) {
            return '';
        }
        if ($feld === 'datum' && $wert !== '') {
            $datum = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)$wert);
            if ($datum !== false) {
                return match ($format['datum']) {
                    'd.m.jjjj' => $datum->format('j.n.Y'),
                    'jjjj-mm-tt' => $datum->format('Y-m-d'),
                    'ttmmjjjj' => $datum->format('dmY'),
                    default => $datum->format('d.m.Y'),
                };
            }
        }
        if ($feld === 'betrag' || $feld === 'zahlbetrag') {
            $zahl = (float)$wert;
            if ($format['betrag_vorzeichen'] === 'absolut') {
                $zahl = abs($zahl);
            }
            return number_format($zahl, 2, $format['dezimaltrennzeichen'], $format['tausendertrennzeichen']);
        }
        if ($feld === 'steuersatz' && $wert !== '') {
            $zahl = number_format((float)$wert, 2, $format['dezimaltrennzeichen'], '');
            return rtrim(rtrim($zahl, '0'), $format['dezimaltrennzeichen']);
        }
        return (string)$wert;
    }

    private static function textLaenge(string $text): int
    {
        return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    }
}
