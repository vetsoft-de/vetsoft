<?php
namespace Vetsoft\Kasse;

use Vetsoft\Tse\Money;
use Vetsoft\Tse\PaymentType;
use Vetsoft\Tse\Receipt;
use Vetsoft\Tse\Reference;
use Vetsoft\Tse\TseRegeln;

/**
 * Zahlungen auf Rechnungen inkl. TSE (TSE Phase 4, vorher in
 * rechnung/rechnung-api.php): Rechnungszahlung im alten und im neuen
 * Forderungsmodell, Storno, Ausbuchung der Restforderung und
 * Zahlart-Umschaltung. Verhalten und Fehlertexte wie bisher; fachliche
 * Ablehnungen kommen als KasseFehler (HTTP-Status + Text) zurueck.
 *
 * Gv-Typ-Modell (siehe Kopfkommentar rechnung-api.php):
 *  - altes Modell (vor tse_stichtag): pro Rechnung Umsatz bei Vollzahlung,
 *    sonst Forderungsentstehung (erste Teilzahlung, negative Forderung mit
 *    Zahlung + verknuepfte Aufloesung) bzw. Forderungsaufloesung.
 *  - neues Modell (ab tse_stichtag mit versteuerung): je Behandlung
 *    Umsatz bei Sofortzahlung, sonst genau eine Entstehung ohne Zahlung
 *    und je Zahlung eine Aufloesung (USt nach Versteuerungsart).
 *
 * $behandlungSumme ist behandlung_summe($db, $behandlungId) aus
 * kartei/position_functions.php (Tests setzen eine Attrappe).
 */
final class ZahlungService
{
    private static ?bool $hatAusbuchung = null;

    /** @var callable */
    private $behandlungSumme;

    public function __construct(
        private readonly object $db,
        private readonly TseBuchung $tse,
        callable $behandlungSumme,
    ) {
        $this->behandlungSumme = $behandlungSumme;
    }

    // ------------------------------------------------------------------
    // Rechnungszahlung (bezahlung/create)
    // ------------------------------------------------------------------

    /**
     * Bucht eine Zahlung auf die Rechnung: vs_rech_bez-Eintrag, Verteilung
     * ueber die Behandlungen (erst brutto_a, dann Rest in brutto_b), ein
     * vs_bezahlt-Datensatz und eine TSE-Buchung je beruehrter Behandlung.
     * $data: betrag, typ, datum, bez_bemerkung, tse_ignorieren.
     */
    public function zahlen($rechnungId, array $data, $userId): array
    {
        $db = $this->db;
        // Zeilensperre auf die Rechnung bis zum COMMIT, BEVOR "offen"
        // gelesen wird: sonst koennen zwei gleichzeitige Zahlungen beide
        // denselben offenen Betrag sehen und die Rechnung ueberzahlen
        // (und doppelt signieren).
        $db->query("BEGIN");
        $db->query_params("SELECT 1 FROM vs_rechnung WHERE rechnung_id = $1 FOR UPDATE", [$rechnungId]);
        $db->free_result();
        $db->query_params(
            "SELECT offen, rechnungnummer, bezahlt, brutto FROM vs_v_rechnung WHERE rechnung_id = $1",
            [$rechnungId]
        );
        $rech = $db->fetch_row();
        $db->free_result();
        if (!$rech) throw new KasseFehler(404, 'Rechnung nicht gefunden');
        [$offen, $tseRnr, $bezahltVorher, $brutto] = $rech;
        $offen = round((float)$offen, 2);
        $bezahltVorher = round((float)$bezahltVorher, 2);
        $brutto = round((float)$brutto, 2);

        $betrag = round((float)($data['betrag'] ?? 0), 2);
        if ($betrag <= 0 || $betrag > $offen) {
            throw new KasseFehler(422, 'Betrag muss größer 0 und darf nicht größer als der offene Betrag (' .
                number_format($offen, 2, ',', '.') . ' €) sein');
        }
        $typ = trim((string)($data['typ'] ?? ''));
        if ($typ === '') throw new KasseFehler(422, 'Zahlweise ist erforderlich');
        $datum = trim((string)($data['datum'] ?? ''));
        if ($datum === '') $datum = date('Y-m-d');
        $bezBemerkung = (string)($data['bez_bemerkung'] ?? '');
        $tseIgnorieren = !empty($data['tse_ignorieren']);

        // Altes Modell (a_post_ins_bez): volle Zahlung ohne jede vorherige
        // Teilzahlung -> "Umsatz", sonst Fortsetzung ("Forderungsaufloesung")
        // bzw. erste Teilzahlung ("Forderungsentstehung").
        $tseGvTyp = ($betrag === $brutto)
            ? 'Umsatz'
            : ($bezahltVorher > 0 ? 'Forderungsaufloesung' : 'Forderungsentstehung');
        $paymentType = $this->tse->zahlart($typ);
        // Neues Forderungsmodell (Phase 3): gv_typ je Behandlung (T1/T2/T5).
        $neuesModell = $this->rechnungNeuesModell($rechnungId, $tseRnr);

        $db->query_params(
            "INSERT INTO vs_rech_bez (rechnung_id, datum, betrag, typ, quittung, bez_bemerkung) " .
            "VALUES ($1,$2,$3,$4,'1',$5) RETURNING rech_bez_id",
            [$rechnungId, $datum, $betrag, $typ, $bezBemerkung]
        );
        $row = $db->fetch_row();
        $db->free_result();
        $rechBezId = (int)$row[0];

        $db->query_params("SELECT behandlung_id FROM vs_behandlung WHERE rechnung_id = $1 ORDER BY behandlung_id", [$rechnungId]);
        $behandlungIds = [];
        while ($row = $db->fetch_row()) $behandlungIds[] = (int)$row[0];
        $db->free_result();

        // Jede betroffene Behandlung bekommt ihre EIGENE TSE-Transaktion mit
        // ihrem EIGENEN offenen Betrag als Forderung (nicht den offenen
        // Gesamtbetrag der Rechnung - sonst Mehrfachzaehlung).
        $bTime = time();
        $restbetrag = $betrag;
        $tseFehler = [];

        foreach ($behandlungIds as $behandlungId) {
            if ($restbetrag <= 0) break;

            $db->query_params("SELECT brutto, brutto_a, brutto_b, brutto_abgabemed FROM vs_behandlung WHERE behandlung_id = $1", [$behandlungId]);
            $behRow = $db->fetch_row();
            $db->free_result();

            $db->query_params(
                "SELECT COALESCE(SUM(betrag),0), COALESCE(SUM(brutto_a),0), COALESCE(SUM(brutto_b),0), COALESCE(SUM(brutto_abgabemed),0) " .
                "FROM vs_bezahlt WHERE behandlung_id = $1",
                [$behandlungId]
            );
            $bezRow = $db->fetch_row();
            $db->free_result();

            $offenBeh = round((float)$behRow[0] - (float)$bezRow[0], 2);
            $offenBeh_a = round((float)$behRow[1] - (float)$bezRow[1], 2);
            $offenBeh_b = round((float)$behRow[2] - (float)$bezRow[2], 2);
            $offenBeh_med = round((float)($behRow[3] ?? 0) - (float)$bezRow[3], 2);

            if ($offenBeh <= 0) continue;

            $betragBeh = min($restbetrag, $offenBeh);
            if ($betragBeh <= 0) continue;
            $restbetrag = round($restbetrag - $betragBeh, 2);

            if ($betragBeh <= $offenBeh_a) {
                $brutto_a_beh = $betragBeh;
                $brutto_b_beh = 0;
            } else {
                $brutto_a_beh = $offenBeh_a;
                $brutto_b_beh = $betragBeh - $offenBeh_a;
            }
            $brutto_abgabemed_beh = min($betragBeh, max($offenBeh_med, 0));
            $brutto_b_beh = round($brutto_b_beh, 2); // Befund T7

            $forderung = $neuesModell ? $this->forderungDerBehandlung($rechnungId, $behandlungId) : null;
            $gvBeh = $neuesModell ? self::gvTypNeu($forderung, $betragBeh, $offenBeh) : $tseGvTyp;

            $textN = $bezBemerkung . "\n\r * automatisch eingefügte Bezahlung über die Rechnung " . $tseRnr . " am " . date('d.m.Y');

            $db->query_params(
                "INSERT INTO vs_bezahlt (datum,typ,gebucht,quittung,betrag,brutto_a,brutto_b,brutto_abgabemed,bez_bemerkung," .
                "behandlung_id,rechnung_id,rech_bez_id,user_id,time_id,gv_typ) " .
                "VALUES ($1,$2,'1','1',$3,$4,$5,$6,$7,$8,$9,$10,$11,$12,$13) RETURNING bezahlt_id",
                [$datum, $typ, $betragBeh, $brutto_a_beh, $brutto_b_beh, $brutto_abgabemed_beh, $textN,
                    $behandlungId, $rechnungId, $rechBezId, $userId, $bTime, $gvBeh]
            );
            $row = $db->fetch_row();
            $db->free_result();
            $bezahltId = (int)$row[0];

            ($this->behandlungSumme)($db, $behandlungId);

            if ($neuesModell) {
                $tseResult = $this->signiereZahlungNeu($tseRnr, $behandlungId, $gvBeh, $forderung,
                    $brutto_a_beh, $brutto_b_beh, $betragBeh, $offenBeh_a, $offenBeh_b, $offenBeh, $paymentType);
                if ($tseResult['forderung_id']) {
                    $db->query_params("UPDATE vs_bezahlt SET transaction_id_forderung = $1 WHERE bezahlt_id = $2", [$tseResult['forderung_id'], $bezahltId]);
                    $db->free_result();
                }
            } else {
                $tseResult = $this->signiereZahlung($tseRnr, $tseGvTyp, $brutto_a_beh, $brutto_b_beh, $betragBeh, $offenBeh, $paymentType, $offenBeh_a, $offenBeh_b, $behandlungId);
            }
            $this->vermerkeTse($bezahltId, $tseResult, $tseFehler);
        }

        if (!empty($tseFehler) && !$tseIgnorieren) {
            $db->query("ROLLBACK");
            throw new KasseFehler(502, 'Zahlung nicht gebucht, TSE-Fehler: ' . implode(' / ', $tseFehler));
        }

        $db->query("COMMIT");
        return [
            'success' => true,
            'rech_bez_id' => $rechBezId,
            'tse_fehler' => $tseFehler ?: null,
        ];
    }

    /**
     * TSE-Buchung einer Zahlung im ALTEN Modell (make_transaction() in
     * Klassik-rechnung.php). $behandlungId wird nur als Bezug ins Journal
     * geschrieben. Rueckgabe ['transaction_id', 'error'].
     */
    public function signiereZahlung($tseRnr, $tseGvTyp, $brutto_a, $brutto_b, $brutto, $forderungGesamt, $paymentType, $forderungGesamt_a = null, $forderungGesamt_b = null, $behandlungId = null): array
    {
        if (!$this->tse->aktiv()) {
            return ['transaction_id' => null, 'error' => null];
        }
        $tseRnr = (string)$tseRnr;
        $ref = Reference::rechnung($tseRnr, $behandlungId === null ? null : (int)$behandlungId);
        $token = $this->tse->token();
        if ($token === null) {
            return ['transaction_id' => null, 'error' => 'TSE-Authentifizierung fehlgeschlagen'];
        }
        $zahlart = PaymentType::from($paymentType);
        $sale = fn($a, $b, $p) => Receipt::sale(Money::fromEuro($a), Money::fromEuro($b), Money::fromEuro($p), $zahlart);

        if ($tseGvTyp === 'Umsatz') {
            return $this->tse->signieren($tseRnr, 'Umsatz', $sale($brutto_a, $brutto_b, $brutto), null, $token, $ref);
        }

        if ($tseGvTyp === 'Forderungsentstehung') {
            // Teil 1: negative Forderung ueber den offenen Betrag der
            // Behandlung, mit echtem brutto_a/brutto_b-Split
            // (Grundsatzentscheidung 1, DSFinV-K-Plan).
            $minus = ((float)$forderungGesamt) * -1;
            $minusA = ($forderungGesamt_a === null ? $minus : ((float)$forderungGesamt_a) * -1);
            $minusB = ($forderungGesamt_b === null ? 0 : ((float)$forderungGesamt_b) * -1);
            $fin1 = $this->tse->signieren($tseRnr, 'Forderungsentstehung', $sale($minusA, $minusB, $minus), null, $token, $ref);
            if ($fin1['error']) return ['transaction_id' => null, 'error' => $fin1['error']];

            // Teil 2: sofort verknuepfte Aufloesung ueber den Teilbetrag.
            $start2 = $this->tse->start($tseRnr, $token, $ref);
            if ($start2['error']) return ['transaction_id' => $fin1['transaction_id'], 'error' => $start2['error']];
            $metadata = ['Teilzahlung' => 'j', 'Basistransaktion' => $fin1['transaction_id']];
            $fin2 = $this->tse->finish($tseRnr, 'Forderungsaufloesung', $start2['tx_id'], $token,
                $this->tse->body($sale($brutto_a, $brutto_b, $brutto), $metadata), $ref);
            return ['transaction_id' => $fin2['transaction_id'] ?? $fin1['transaction_id'], 'error' => $fin2['error']];
        }

        // 'Forderungsaufloesung' - weitere Teilzahlung, verknuepft mit der
        // urspruenglichen Forderungsentstehung dieser Rechnung.
        $this->db->query_params(
            "SELECT transaction_id FROM vs_transaction WHERE gv_typ = 'Forderungsentstehung' AND tse_rnr = $1 ORDER BY id DESC LIMIT 1",
            [$tseRnr]
        );
        $row = $this->db->fetch_row();
        $this->db->free_result();
        $basisId = $row[0] ?? '00000000-0000-0000-0000-000000000000';

        $metadata = ['Teilzahlung' => 'j', 'Basistransaktion' => $basisId];
        return $this->tse->signieren($tseRnr, 'Forderungsaufloesung', $sale($brutto_a, $brutto_b, $brutto), $metadata, $token, $ref);
    }

    /**
     * Gilt fuer die Rechnung das neue Forderungsmodell? Hat sie schon eine
     * Forderung nach dem ALTEN Modell (Entstehung ohne behandlung_id),
     * bleibt sie beim alten, hat sie schon Forderungen nach dem neuen, beim
     * neuen - unabhaengig von spaeteren Aenderungen an Stichtag/
     * Versteuerung. Sonst entscheidet TseRegeln.
     */
    public function rechnungNeuesModell($rechnungId, $tseRnr): bool
    {
        if (!$this->tse->aktiv() || !$this->tse->spalteVorhanden('vs_bezahlt', 'transaction_id_forderung')) {
            return false;
        }
        $this->db->query_params("SELECT 1 FROM vs_bezahlt WHERE rechnung_id = $1 AND transaction_id_forderung IS NOT NULL LIMIT 1", [$rechnungId]);
        $neu = (bool)$this->db->fetch_row();
        $this->db->free_result();
        if ($neu) return true;
        $this->db->query_params("SELECT 1 FROM vs_transaction WHERE gv_typ = 'Forderungsentstehung' AND tse_rnr = $1 LIMIT 1", [(string)$tseRnr]);
        $alt = (bool)$this->db->fetch_row();
        $this->db->free_result();
        if ($alt) return false;
        return $this->tse->regeln()->neuesForderungsmodell();
    }

    /**
     * Forderungsentstehung GENAU DIESER Behandlung auf dieser Rechnung -
     * nur aus gespeicherten Zahlungen. Liefert [transaction_id,
     * versteuerung] oder null; die Versteuerungsart der Entstehung gilt
     * auch fuer alle weiteren Aufloesungen.
     */
    public function forderungDerBehandlung($rechnungId, $behandlungId): ?array
    {
        $this->db->query_params(
            "SELECT b.transaction_id_forderung, t.json->'metadata'->>'versteuerung' FROM vs_bezahlt b " .
            "LEFT JOIN vs_transaction t ON t.transaction_id = b.transaction_id_forderung AND t.gv_typ = 'Forderungsentstehung' " .
            "WHERE b.rechnung_id = $1 AND b.behandlung_id = $2 AND b.transaction_id_forderung IS NOT NULL ORDER BY b.bezahlt_id LIMIT 1",
            [$rechnungId, $behandlungId]
        );
        $row = $this->db->fetch_row();
        $this->db->free_result();
        if (!$row) return null;
        $vst = in_array($row[1], ['ist', 'soll'], true) ? $row[1] : ($this->tse->regeln()->versteuerung ?? 'ist');
        return [$row[0], $vst];
    }

    /**
     * gv_typ einer Behandlung bei einer Zahlung im neuen Modell:
     *   schon eine Entstehung vorhanden      -> Forderungsaufloesung
     *   Zahlung deckt den Rest komplett ab   -> Umsatz (Sofortzahlung)
     *   sonst                                -> Forderungsentstehung + erste Aufloesung
     */
    public static function gvTypNeu(?array $forderung, $betragBeh, $offenBeh): string
    {
        if ($forderung !== null) return 'Forderungsaufloesung';
        if (Money::fromEuro($betragBeh)->cent === Money::fromEuro($offenBeh)->cent) return 'Umsatz';
        return 'Forderungsentstehung';
    }

    /**
     * Signiert die Zahlung einer Behandlung im neuen Modell.
     * Rueckgabe ['transaction_id' => Umsatz-/Aufloesungsbeleg,
     *            'forderung_id' => neu erzeugte Entstehung oder null, 'error'].
     */
    public function signiereZahlungNeu($tseRnr, $behandlungId, $gvTyp, $forderung, $brutto_a, $brutto_b, $brutto, $offen_a, $offen_b, $offen, $paymentType): array
    {
        $ergebnis = ['transaction_id' => null, 'forderung_id' => null, 'error' => null];
        $token = $this->tse->token();
        if ($token === null) {
            $ergebnis['error'] = 'TSE-Authentifizierung fehlgeschlagen';
            return $ergebnis;
        }
        $tseRnr = (string)$tseRnr;
        $ref = Reference::rechnung($tseRnr, (int)$behandlungId);
        $zahlart = PaymentType::from($paymentType);
        $m = fn($x) => Money::fromEuro($x);

        if ($gvTyp === 'Umsatz') {
            $receipt = Receipt::sale($m($brutto_a), $m($brutto_b), $m($brutto), $zahlart);
            $r = $this->tse->signieren($tseRnr, 'Umsatz', $receipt, null, $token, $ref);
            $ergebnis['transaction_id'] = $r['transaction_id'];
            $ergebnis['error'] = $r['error'];
            return $ergebnis;
        }

        if ($forderung === null) {
            $vst = $this->tse->regeln()->versteuerung ?? 'ist';
            $receipt = Receipt::forderungsentstehung($m($offen_a), $m($offen_b), $vst);
            $meta = ['Forderung' => $m($offen)->toFiskaly(), 'versteuerung' => $vst, 'Behandlung' => (string)$behandlungId];
            $r = $this->tse->signieren($tseRnr, 'Forderungsentstehung', $receipt, $meta, $token, $ref);
            if ($r['error']) {
                $ergebnis['error'] = $r['error'];
                return $ergebnis;
            }
            $ergebnis['forderung_id'] = $r['transaction_id'];
            $forderung = [$r['transaction_id'], $vst];
        }

        [$basisId, $vst] = $forderung;
        $receipt = Receipt::forderungsaufloesung($m($brutto_a), $m($brutto_b), $m($brutto), $zahlart, $vst);
        $meta = ['Teilzahlung' => 'j', 'Basistransaktion' => (string)$basisId, 'versteuerung' => $vst];
        $r = $this->tse->signieren($tseRnr, 'Forderungsaufloesung', $receipt, $meta, $token, $ref);
        $ergebnis['transaction_id'] = $r['transaction_id'];
        $ergebnis['error'] = $r['error'];
        return $ergebnis;
    }

    // ------------------------------------------------------------------
    // Zahlart-Umschaltung (bezahlung/switch_typ)
    // ------------------------------------------------------------------

    /**
     * Port von a_switch_bez: nachtraegliche Korrektur der Zahlweise
     * (nur Bar <-> Karte). Aendert NUR vs_bezahlt.typ (alle Zeilen der
     * Zahlung). Ab dem TSE-Stichtag mit Korrekturbeleg "Tausch von
     * Zahlungsmitteln" als Kassenbewegung 'Zahlartkorrektur' (Betrag 0);
     * steckt die Zahlung schon in einem Kassenabschluss -> abgelehnt.
     */
    public function zahlartUmschalten($rechBezId): array
    {
        $db = $this->db;
        $db->query_params("SELECT DISTINCT typ FROM vs_bezahlt WHERE rech_bez_id = $1", [$rechBezId]);
        $typen = [];
        while ($row = $db->fetch_row()) $typen[] = $row[0];
        $db->free_result();
        if (empty($typen)) throw new KasseFehler(404, 'Zahlung nicht gefunden');

        $aktuellerTyp = $typen[0];
        $neuerTyp = match ($aktuellerTyp) {
            'B' => 'K',
            'K' => 'B',
            default => null,
        };
        if ($neuerTyp === null) {
            throw new KasseFehler(422, "Zahlweise '$aktuellerTyp' kann hier nicht umgeschaltet werden (nur Bar ↔ Karte). Für Überweisung bitte stornieren und neu bezahlen.");
        }

        $korrektur = null;
        $db->query("BEGIN");
        if ($this->tse->aktiv() && $this->tse->regeln()->korrigiert()) {
            $db->query_params(
                "SELECT b.betrag, b.time_id, b.transaction_id, r.rechnungnummer FROM vs_bezahlt b " .
                "JOIN vs_rechnung r ON r.rechnung_id = b.rechnung_id WHERE b.rech_bez_id = $1 FOR UPDATE OF b",
                [$rechBezId]
            );
            $summeCent = 0;
            $maxTime = 0;
            $signiert = null;
            $rnr = '';
            while ($row = $db->fetch_row()) {
                $summeCent += Money::fromEuro($row[0])->cent;
                $maxTime = max($maxTime, (int)$row[1]);
                $signiert ??= $row[2];
                $rnr = (string)$row[3];
            }
            $db->free_result();
            $vonZahlart = $this->tse->signierteZahlart($signiert);
            $nachZahlart = $this->tse->zahlart($neuerTyp);
            if ($signiert && $vonZahlart !== null && $vonZahlart !== $nachZahlart && $summeCent !== 0) {
                $db->query("SELECT COALESCE(MAX(time_id), 0) FROM vs_kasse WHERE kasseb_id_anfangsbestand IS NOT NULL AND storno <> '1'");
                $letzterAbschluss = (int)$db->fetch_row()[0];
                $db->free_result();
                if ($maxTime <= $letzterAbschluss) {
                    throw new KasseFehler(422, 'Diese Zahlung ist bereits in einem Kassenabschluss enthalten. Bitte stornieren und mit der richtigen Zahlweise neu buchen.');
                }
                $beschreibung = 'Zahlart ' . $aktuellerTyp . ' → ' . $neuerTyp . ', Rechnung ' . $rnr . ' (Zahlung ' . $rechBezId . ')';
                $db->query_params(
                    "INSERT INTO vs_kasseb (datum, betrag, gv_typ, beschreibung, storno, time_id) VALUES ($1, 0, 'Zahlartkorrektur', $2, '0', $3) RETURNING kasseb_id",
                    [date('Y-m-d'), $beschreibung, time()]
                );
                $kassebId = (int)$db->fetch_row()[0];
                $db->free_result();
                $token = null;
                $r = $this->tse->signierenMitToken($token, (string)$kassebId, 'Zahlartkorrektur',
                    Receipt::zahlartKorrektur(PaymentType::from($vonZahlart), PaymentType::from($nachZahlart), Money::fromCent($summeCent)),
                    ['Zahlung' => (string)$rechBezId, 'Rechnung' => $rnr],
                    Reference::kassenbewegung($kassebId));
                if ($r['error']) {
                    $db->query("ROLLBACK");
                    throw new KasseFehler(502, 'Zahlweise nicht geändert, TSE-Fehler: ' . $r['error']);
                }
                $db->query_params("UPDATE vs_kasseb SET transaction_id = $1 WHERE kasseb_id = $2", [$r['transaction_id'], $kassebId]);
                $db->free_result();
                $korrektur = $r['transaction_id'];
            }
        }

        $db->query_params("UPDATE vs_bezahlt SET typ = $1 WHERE rech_bez_id = $2", [$neuerTyp, $rechBezId]);
        if ($db->result === false) {
            $db->query("ROLLBACK");
            throw new KasseFehler(422, 'Zahlweise konnte nicht geändert werden.');
        }
        $db->free_result();
        $db->query("COMMIT");
        return ['success' => true, 'typ' => $neuerTyp, 'korrektur_transaction_id' => $korrektur];
    }

    // ------------------------------------------------------------------
    // Storno (rechnung/storno)
    // ------------------------------------------------------------------

    /**
     * Darf storniert werden, und wie? 'einfach' = noch keine Zahlung (nur
     * storno_aktiv setzen, ersetzt das fruehere Loeschen), 'gegenbuchung' =
     * Stornorechnung mit TSE-Gegenbuchung. Vor dem TSE-Stichtag nur bei
     * genau einer Vollzahlung (echtes COUNT(*), siehe rechnung-api.php).
     */
    public function stornoStatus($rechnungId, $rechnungnummer, $stornoAktiv): array
    {
        $db = $this->db;
        if ($stornoAktiv === '1' || substr((string)$rechnungnummer, -1) === 'S') {
            return ['kann_stornieren' => false, 'storno_hinweis' => 'Diese Rechnung ist bereits storniert.', 'storno_typ' => null];
        }

        $db->query_params("SELECT COUNT(*) FROM vs_rech_bez WHERE rechnung_id = $1", [$rechnungId]);
        $anzahlZahlungen = (int)$db->fetch_row()[0];
        $db->free_result();

        if ($anzahlZahlungen === 0) {
            return ['kann_stornieren' => true, 'storno_hinweis' => null, 'storno_typ' => 'einfach'];
        }

        if ($this->ausgebucht($rechnungId) > 0) {
            return ['kann_stornieren' => false, 'storno_hinweis' => 'Für diese Rechnung wurde die Restforderung ausgebucht - ein Storno ist danach nicht mehr möglich.', 'storno_typ' => null];
        }

        $db->query_params("SELECT COALESCE(offen,0) FROM vs_v_rechnung WHERE rechnung_id = $1", [$rechnungId]);
        $offen = (float)($db->fetch_row()[0] ?? 0);
        $db->free_result();
        // Ab dem TSE-Stichtag (Belege werden exakt gespiegelt): auch mehrere
        // Teilzahlungen (T6) und noch offene, teilbezahlte Rechnungen.
        $gespiegelt = $this->stornoTeilzahlungenMoeglich($rechnungnummer);
        if ($offen > 0 && !$gespiegelt) {
            return ['kann_stornieren' => false, 'storno_hinweis' => 'Die Rechnung ist noch nicht vollständig bezahlt.', 'storno_typ' => null];
        }
        if ($anzahlZahlungen > 1 && !$gespiegelt) {
            return ['kann_stornieren' => false, 'storno_hinweis' => 'Diese Rechnung wurde in mehreren Teilzahlungen beglichen - Storno ist dafür (noch) nicht unterstützt.', 'storno_typ' => null];
        }
        // Was beim Storno erstattet wird, je Zahlweise (Rueckfrage im Dialog).
        $db->query_params(
            "SELECT COALESCE(NULLIF(b.typ, ''), '?'), COALESCE(w.bezeichnung, b.typ), SUM(b.betrag) FROM vs_bezahlt b " .
            "LEFT JOIN vs_zahlweise w ON w.kurz = b.typ WHERE b.rechnung_id = $1 GROUP BY 1, 2 ORDER BY 1",
            [$rechnungId]
        );
        $erstattung = [];
        while ($row = $db->fetch_row()) {
            $erstattung[] = ['typ' => $row[0], 'bezeichnung' => $row[1] ?: $row[0], 'betrag' => round((float)$row[2], 2)];
        }
        $db->free_result();
        return ['kann_stornieren' => true, 'storno_hinweis' => null, 'storno_typ' => 'gegenbuchung', 'erstattung' => $erstattung, 'offen_rest' => round($offen, 2)];
    }

    /**
     * Storno mehrerer Teilzahlungen (T6): ab dem TSE-Stichtag, solange die
     * Rechnung keine Forderung nach dem ALTEN Modell hat.
     */
    public function stornoTeilzahlungenMoeglich($rechnungnummer): bool
    {
        if (!$this->tse->regeln()->korrigiert()) return false;
        $this->db->query_params(
            "SELECT 1 FROM vs_transaction WHERE gv_typ = 'Forderungsentstehung' AND tse_rnr = $1 AND behandlung_id IS NULL LIMIT 1",
            [(string)$rechnungnummer]
        );
        $alt = (bool)$this->db->fetch_row();
        $this->db->free_result();
        return !$alt;
    }

    /**
     * Storniert eine Rechnung. $mahngebuehren = [m1, m2, m3] fuer die
     * Stornorechnung. Rueckgabe = API-Antwort.
     */
    public function stornieren($rechnungId, bool $tseIgnorieren, $userId, array $mahngebuehren): array
    {
        $db = $this->db;
        // Zeilensperre bis zum COMMIT gegen doppeltes Gegenbuchen/Signieren.
        $db->query("BEGIN");
        $db->query_params("SELECT besitzer_id, rechnungnummer, storno_aktiv FROM vs_rechnung WHERE rechnung_id = $1 FOR UPDATE", [$rechnungId]);
        $row = $db->fetch_row();
        $db->free_result();
        if (!$row) throw new KasseFehler(404, 'Rechnung nicht gefunden');
        [$besitzerId, $rechnungnummer, $stornoAktivAlt] = $row;

        $status = $this->stornoStatus($rechnungId, $rechnungnummer, $stornoAktivAlt);
        if (!$status['kann_stornieren']) {
            throw new KasseFehler(422, 'Kann nicht storniert werden: ' . $status['storno_hinweis']);
        }

        $heute = date('Y-m-d');

        // "Einfaches" Storno: keine Zahlung erfasst, kein TSE-Beleg, keine
        // Stornorechnung; Behandlungen werden wieder frei.
        if ($status['storno_typ'] === 'einfach') {
            $db->query_params("UPDATE vs_rechnung SET storno_aktiv = '1', storno_datum = $1 WHERE rechnung_id = $2", [$heute, $rechnungId]);
            $db->free_result();
            $db->query_params("UPDATE vs_behandlung SET rechnung_id = '0' WHERE rechnung_id = $1", [$rechnungId]);
            $db->free_result();
            $db->query("COMMIT");
            return ['success' => true, 'einfach' => true];
        }

        $stornoNummer = $rechnungnummer . 'S';

        $db->query_params("UPDATE vs_rechnung SET storno_aktiv = '1', storno_datum = $1 WHERE rechnung_id = $2", [$heute, $rechnungId]);
        $db->free_result();

        // Die Stornorechnung bekommt KEINE neue fortlaufende Nummer
        // (int_rn='0'), nur die "...S"-Endung.
        [$m1, $m2, $m3] = $mahngebuehren;
        $db->query_params(
            "INSERT INTO vs_rechnung (besitzer_id, rechnungdatum, ausgabedatum, ausgabeart, memo, zahlfrist, " .
            "rechnungnummer, zusatztext, int_rn, user_id, mahnung_1_gebuehr, mahnung_2_gebuehr, mahnung_3_gebuehr, " .
            "storno_datum, storno_aktiv) VALUES ($1,$2,$2,'d','Stornorechnung: ',$2,$3,'','0',$4,$5,$6,$7,$2,'0') " .
            "RETURNING rechnung_id",
            [$besitzerId, $heute, $stornoNummer, $userId, $m1, $m2, $m3]
        );
        $row = $db->fetch_row();
        $db->free_result();
        $stornoRechnungId = (int)$row[0];

        if ($this->tse->regeln()->korrigiert()) {
            // Ab dem TSE-Stichtag: jede Zahlung und jeder Beleg wird exakt
            // gespiegelt (T6, Original-Zahlweise/-Zahlart B4).
            $tseFehler = $this->stornoSpiegeln($rechnungId, $stornoRechnungId, $stornoNummer, $heute, $userId);
        } else {
            $tseFehler = $this->stornoBisher($rechnungId, $stornoRechnungId, $stornoNummer, $heute, $userId);
        }

        if (!empty($tseFehler) && !$tseIgnorieren) {
            $db->query("ROLLBACK");
            throw new KasseFehler(502, 'Storno nicht gebucht, TSE-Fehler: ' . implode(' / ', $tseFehler));
        }

        $db->query("COMMIT");
        return [
            'success' => true,
            'storno_rechnung_id' => $stornoRechnungId,
            'storno_rechnungnummer' => $stornoNummer,
            'tse_fehler' => $tseFehler ?: null,
        ];
    }

    /**
     * Bisheriges Storno (vor dem TSE-Stichtag): genau eine Zahlung ist
     * Voraussetzung; je urspruenglich betroffener Behandlung eine eigene
     * Gegenbuchung + TSE-Stornotransaktion 'Umsatz'. Liefert die
     * TSE-Fehlerliste.
     */
    private function stornoBisher($rechnungId, int $stornoRechnungId, string $stornoNummer, string $heute, $userId): array
    {
        $db = $this->db;
        $db->query_params("SELECT betrag, typ FROM vs_rech_bez WHERE rechnung_id = $1", [$rechnungId]);
        $bez = $db->fetch_row();
        $db->free_result();
        $betragGesamt = (float)$bez[0];
        $typ = $bez[1];
        $paymentType = $this->tse->zahlart((string)$typ);

        $db->query_params(
            "INSERT INTO vs_rech_bez (rechnung_id, datum, betrag, typ, quittung, bez_bemerkung) " .
            "VALUES ($1,$2,$3,$4,'1','Gegenbuchung') RETURNING rech_bez_id",
            [$stornoRechnungId, $heute, -$betragGesamt, $typ]
        );
        $row = $db->fetch_row();
        $db->free_result();
        $rechBezId = (int)$row[0];

        $db->query_params(
            "SELECT DISTINCT behandlung_id FROM vs_bezahlt WHERE rechnung_id = $1 AND behandlung_id IS NOT NULL",
            [$rechnungId]
        );
        $behandlungIds = [];
        while ($row = $db->fetch_row()) $behandlungIds[] = (int)$row[0];
        $db->free_result();

        $tseFehler = [];
        foreach ($behandlungIds as $behandlungId) {
            $db->query_params(
                "SELECT COALESCE(SUM(betrag),0), COALESCE(SUM(brutto_a),0), COALESCE(SUM(brutto_b),0), COALESCE(SUM(brutto_abgabemed),0) " .
                "FROM vs_bezahlt WHERE rechnung_id = $1 AND behandlung_id = $2",
                [$rechnungId, $behandlungId]
            );
            $sum = $db->fetch_row();
            $db->free_result();

            $betragBeh = -(float)$sum[0];
            $brutto_a_beh = -(float)$sum[1];
            $brutto_b_beh = -(float)$sum[2];
            $brutto_abgabemed_beh = -(float)$sum[3];

            $textN = "Gegenbuchung zur Stornorechnung " . $stornoNummer . " am " . date('d.m.Y');

            $db->query_params(
                "INSERT INTO vs_bezahlt (datum,typ,gebucht,quittung,betrag,brutto_a,brutto_b,brutto_abgabemed,bez_bemerkung," .
                "behandlung_id,rechnung_id,rech_bez_id,user_id,time_id,gv_typ) " .
                "VALUES ($1,$2,'1','1',$3,$4,$5,$6,$7,$8,$9,$10,$11,$12,'Umsatz') RETURNING bezahlt_id",
                [$heute, $typ, $betragBeh, $brutto_a_beh, $brutto_b_beh, $brutto_abgabemed_beh, $textN,
                    $behandlungId, $stornoRechnungId, $rechBezId, $userId, time()]
            );
            $row = $db->fetch_row();
            $db->free_result();
            $bezahltId = (int)$row[0];

            ($this->behandlungSumme)($db, $behandlungId);

            // gv_typ ist hier immer 'Umsatz' (Storno nur bei genau einer
            // Vollzahlung, siehe stornoStatus()).
            $tseResult = $this->signiereZahlung($stornoNummer, 'Umsatz', $brutto_a_beh, $brutto_b_beh, $betragBeh, 0, $paymentType, null, null, $behandlungId);
            $this->vermerkeTse($bezahltId, $tseResult, $tseFehler);
        }
        return $tseFehler;
    }

    /**
     * Gegenbuchung ab dem TSE-Stichtag: jede urspruengliche Zahlung
     * (vs_rech_bez) bekommt eine Gegenzahlung auf der Stornorechnung, jede
     * ihrer Behandlungs-Zeilen eine negative Zeile mit gleichem gv_typ und
     * gleicher Zahlweise, jeder signierte Beleg einen gespiegelten
     * Gegenbeleg. Liefert die TSE-Fehlerliste.
     */
    public function stornoSpiegeln($rechnungId, $stornoRechnungId, $stornoNummer, $heute, $userId): array
    {
        $db = $this->db;
        $tseFehler = [];
        $token = null;
        $zeit = time();
        $stornoNummer = (string)$stornoNummer;
        $text = "Gegenbuchung zur Stornorechnung " . $stornoNummer . " am " . date('d.m.Y');

        $db->query_params("SELECT rech_bez_id, betrag, typ FROM vs_rech_bez WHERE rechnung_id = $1 ORDER BY rech_bez_id", [$rechnungId]);
        $zahlungen = [];
        while ($row = $db->fetch_row()) $zahlungen[] = $row;
        $db->free_result();

        $behandlungen = [];
        foreach ($zahlungen as [$rbId, $rbBetrag, $rbTyp]) {
            $db->query_params(
                "SELECT bezahlt_id, typ, betrag, brutto_a, brutto_b, brutto_abgabemed, behandlung_id, gv_typ, transaction_id, transaction_id_forderung " .
                "FROM vs_bezahlt WHERE rech_bez_id = $1 AND rechnung_id = $2 ORDER BY bezahlt_id",
                [$rbId, $rechnungId]
            );
            $zeilen = [];
            while ($row = $db->fetch_row()) $zeilen[] = $row;
            $db->free_result();

            $typ = ($zeilen[0][1] ?? '') !== '' ? $zeilen[0][1] : $rbTyp; // vs_bezahlt.typ ist massgeblich (switch_typ)
            $db->query_params(
                "INSERT INTO vs_rech_bez (rechnung_id, datum, betrag, typ, quittung, bez_bemerkung) VALUES ($1,$2,$3,$4,'1','Gegenbuchung') RETURNING rech_bez_id",
                [$stornoRechnungId, $heute, -(float)$rbBetrag, $typ]
            );
            $neuRbId = (int)$db->fetch_row()[0];
            $db->free_result();

            foreach ($zeilen as [$bezId, $zTyp, $betrag, $bA, $bB, $bMed, $behId, $gv, $txId, $txForderung]) {
                $gv = $gv ?: 'Umsatz';
                $db->query_params(
                    "INSERT INTO vs_bezahlt (datum,typ,gebucht,quittung,betrag,brutto_a,brutto_b,brutto_abgabemed,bez_bemerkung," .
                    "behandlung_id,rechnung_id,rech_bez_id,user_id,time_id,gv_typ) " .
                    "VALUES ($1,$2,'1','1',$3,$4,$5,$6,$7,$8,$9,$10,$11,$12,$13) RETURNING bezahlt_id",
                    [$heute, $zTyp ?: $typ, -(float)$betrag, -(float)$bA, -(float)$bB, -(float)$bMed, $text,
                        $behId, $stornoRechnungId, $neuRbId, $userId, $zeit, $gv]
                );
                $neuBezId = (int)$db->fetch_row()[0];
                $db->free_result();
                if ($behId !== null) $behandlungen[(int)$behId] = true;

                if (!$this->tse->aktiv() || (!$txId && !$txForderung)) continue;
                $token ??= $this->tse->token();
                if ($token === null) {
                    $tseFehler[] = 'TSE-Authentifizierung fehlgeschlagen';
                    continue;
                }
                $ref = Reference::rechnung($stornoNummer, $behId !== null ? (int)$behId : null);
                if ($txForderung) {
                    $r = $this->tse->gegenbuchung($stornoNummer, $txForderung, 'Forderungsentstehung', $token, $ref);
                    if ($r['transaction_id']) {
                        $db->query_params("UPDATE vs_bezahlt SET transaction_id_forderung = $1 WHERE bezahlt_id = $2", [$r['transaction_id'], $neuBezId]);
                        $db->free_result();
                    }
                    if ($r['error']) $tseFehler[] = $r['error'];
                }
                $r = $this->tse->gegenbuchung($stornoNummer, $txId, $gv, $token, $ref);
                $this->vermerkeTse($neuBezId, $r, $tseFehler);
            }
        }
        foreach (array_keys($behandlungen) as $behId) {
            ($this->behandlungSumme)($db, $behId);
        }
        return $tseFehler;
    }

    // ------------------------------------------------------------------
    // Ausbuchung der Restforderung (rechnung/ausbuchen)
    // ------------------------------------------------------------------

    /** Summe der ausgebuchten Restforderung einer Rechnung (0 ohne Tabelle). */
    public function ausgebucht($rechnungId): float
    {
        if (!$this->hatAusbuchungstabelle(true)) return 0.0;
        $this->db->query_params("SELECT COALESCE(SUM(betrag), 0) FROM vs_ausbuchung WHERE rechnung_id = $1", [$rechnungId]);
        $summe = (float)($this->db->fetch_row()[0] ?? 0);
        $this->db->free_result();
        return round($summe, 2);
    }

    /**
     * Darf die Restforderung ausgebucht werden? Nur fuer nicht stornierte
     * Rechnungen mit offenem Betrag (mit oder ohne Teilzahlungen).
     */
    public function ausbuchStatus($rechnungId, $rechnungnummer, $stornoAktiv): array
    {
        if ($stornoAktiv === '1' || substr((string)$rechnungnummer, -1) === 'S') {
            return ['kann_ausbuchen' => false, 'ausbuch_hinweis' => 'Die Rechnung ist storniert.'];
        }
        if (!$this->hatAusbuchungstabelle(false)) {
            return ['kann_ausbuchen' => false, 'ausbuch_hinweis' => 'Migration 2026-11-20_vs_ausbuchung.sql fehlt.'];
        }
        $this->db->query_params("SELECT COALESCE(offen,0) FROM vs_v_rechnung WHERE rechnung_id = $1", [$rechnungId]);
        $offen = (float)($this->db->fetch_row()[0] ?? 0);
        $this->db->free_result();
        if ($offen <= 0) {
            return ['kann_ausbuchen' => false, 'ausbuch_hinweis' => 'Es ist kein offener Betrag vorhanden.'];
        }
        return ['kann_ausbuchen' => true, 'ausbuch_hinweis' => null];
    }

    /**
     * Restforderung ausbuchen (uneinbringlich, Kulanz, Nachlass): die
     * bisherigen Zahlungen bleiben, der offene Rest jeder Behandlung wird in
     * vs_ausbuchung festgehalten (KEIN Geldeingang, nie in vs_bezahlt).
     * TSE: bei Ist-Versteuerung kein Beleg; bei Soll-Versteuerung - nur wenn
     * fuer die Behandlung eine Entstehung mit USt signiert wurde - ein
     * Gegenbeleg ueber den Rest (USt-Korrektur, § 17 UStG).
     */
    public function ausbuchen($rechnungId, $grund, bool $tseIgnorieren, $userId): array
    {
        $db = $this->db;
        $grund = trim((string)$grund);
        if (mb_strlen($grund) < 3) throw new KasseFehler(422, 'Bitte einen Grund für die Ausbuchung angeben.');
        $grund = mb_substr($grund, 0, 500);

        $db->query("BEGIN");
        $db->query_params("SELECT rechnungnummer, storno_aktiv FROM vs_rechnung WHERE rechnung_id = $1 FOR UPDATE", [$rechnungId]);
        $row = $db->fetch_row();
        $db->free_result();
        if (!$row) throw new KasseFehler(404, 'Rechnung nicht gefunden');
        [$rnr, $stornoAktiv] = $row;
        $status = $this->ausbuchStatus($rechnungId, $rnr, $stornoAktiv);
        if (!$status['kann_ausbuchen']) throw new KasseFehler(422, 'Kann nicht ausgebucht werden: ' . $status['ausbuch_hinweis']);

        $db->query_params(
            "SELECT h.behandlung_id, h.brutto, h.brutto_a, h.brutto_b, " .
            "COALESCE((SELECT SUM(betrag) FROM vs_bezahlt WHERE behandlung_id = h.behandlung_id), 0), " .
            "COALESCE((SELECT SUM(brutto_a) FROM vs_bezahlt WHERE behandlung_id = h.behandlung_id), 0), " .
            "COALESCE((SELECT SUM(brutto_b) FROM vs_bezahlt WHERE behandlung_id = h.behandlung_id), 0), " .
            "COALESCE((SELECT SUM(betrag) FROM vs_ausbuchung WHERE behandlung_id = h.behandlung_id), 0), " .
            "COALESCE((SELECT SUM(brutto_a) FROM vs_ausbuchung WHERE behandlung_id = h.behandlung_id), 0), " .
            "COALESCE((SELECT SUM(brutto_b) FROM vs_ausbuchung WHERE behandlung_id = h.behandlung_id), 0) " .
            "FROM vs_behandlung h WHERE h.rechnung_id = $1 ORDER BY h.behandlung_id",
            [$rechnungId]
        );
        $behs = [];
        while ($row = $db->fetch_row()) $behs[] = $row;
        $db->free_result();

        $heute = date('Y-m-d');
        $zeit = time();
        $gesamt = 0.0;
        $tseFehler = [];
        $token = null;
        foreach ($behs as [$behId, $brutto, $bA, $bB, $zahl, $zahlA, $zahlB, $aus, $ausA, $ausB]) {
            $rest = round((float)$brutto - (float)$zahl - (float)$aus, 2);
            if ($rest <= 0) continue;
            $restA = round(min($rest, max(0, (float)$bA - (float)$zahlA - (float)$ausA)), 2);
            $restB = round($rest - $restA, 2);

            $db->query_params(
                "INSERT INTO vs_ausbuchung (rechnung_id, behandlung_id, datum, betrag, brutto_a, brutto_b, grund, user_id, time_id) " .
                "VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9) RETURNING ausbuchung_id",
                [$rechnungId, $behId, $heute, $rest, $restA, $restB, $grund, $userId, $zeit]
            );
            $ausbuchungId = (int)$db->fetch_row()[0];
            $db->free_result();
            $gesamt += $rest;

            if ($this->tse->aktiv() && $this->tse->spalteVorhanden('vs_bezahlt', 'transaction_id_forderung')) {
                $forderung = $this->forderungDerBehandlung($rechnungId, $behId);
                if ($forderung !== null && $forderung[1] === TseRegeln::SOLL) {
                    $m = fn($x) => Money::fromEuro($x);
                    $r = $this->tse->signierenMitToken($token, (string)$rnr, 'Forderungsentstehung',
                        Receipt::forderungsentstehung($m($restA), $m($restB), 'soll')->negated(),
                        ['Ausbuchung' => 'j', 'Basistransaktion' => (string)$forderung[0], 'versteuerung' => 'soll'],
                        Reference::rechnung((string)$rnr, (int)$behId));
                    if ($r['transaction_id']) {
                        $db->query_params("UPDATE vs_ausbuchung SET transaction_id = $1 WHERE ausbuchung_id = $2", [$r['transaction_id'], $ausbuchungId]);
                        $db->free_result();
                    }
                    if ($r['error']) $tseFehler[] = $r['error'];
                }
            }
            ($this->behandlungSumme)($db, (int)$behId);
        }

        if ($tseFehler && !$tseIgnorieren) {
            $db->query("ROLLBACK");
            throw new KasseFehler(502, 'Nicht ausgebucht, TSE-Fehler: ' . implode(' / ', $tseFehler));
        }
        $db->query("COMMIT");
        return ['success' => true, 'ausgebucht' => round($gesamt, 2), 'tse_fehler' => $tseFehler ?: null];
    }

    // ------------------------------------------------------------------

    /** transaction_id bzw. tse_error an der vs_bezahlt-Zeile vermerken. */
    private function vermerkeTse(int $bezahltId, array $tseResult, array &$tseFehler): void
    {
        if ($tseResult['transaction_id']) {
            $this->db->query_params("UPDATE vs_bezahlt SET transaction_id = $1 WHERE bezahlt_id = $2", [$tseResult['transaction_id'], $bezahltId]);
            $this->db->free_result();
        }
        if ($tseResult['error']) {
            $tseFehler[] = $tseResult['error'];
            $this->db->query_params("UPDATE vs_bezahlt SET tse_error = $1 WHERE bezahlt_id = $2", [substr($tseResult['error'], 0, 200), $bezahltId]);
            $this->db->free_result();
        }
    }

    /**
     * Gibt es vs_ausbuchung schon? $merken = bisheriges Verhalten von
     * rechnung_ausgebucht() (einmal je Request), ausbuchStatus() fragte
     * bisher jedes Mal neu.
     */
    private function hatAusbuchungstabelle(bool $merken): bool
    {
        if ($merken && self::$hatAusbuchung !== null) return self::$hatAusbuchung;
        $this->db->query("SELECT to_regclass('vs_ausbuchung') IS NOT NULL");
        $hat = (($this->db->fetch_row()[0] ?? 'f') === 't');
        $this->db->free_result();
        if ($merken) self::$hatAusbuchung = $hat;
        return $hat;
    }
}
