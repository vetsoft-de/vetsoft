<?php
namespace Vetsoft\Kasse;

use Vetsoft\Tse\Money;
use Vetsoft\Tse\PaymentType;
use Vetsoft\Tse\Receipt;
use Vetsoft\Tse\Reference;

/**
 * Karteikarten-Sammelzahlung (TSE Phase 4, vorher in
 * kartei/karteikarte-api.php, Modul "sammelzahlung"): Direktzahlung auf
 * Behandlungen ohne Rechnung, je Besitzer, Patient oder Behandlung.
 * Ab dem TSE-Stichtag wird jede Zahlung signiert (Befund B11, § 146a AO):
 * je Behandlung ein Beleg "Umsatz" mit USt-Aufteilung.
 *
 * $behandlungSumme ist behandlung_summe($db, $behandlungId) aus
 * kartei/behandlung_position_lib.php.
 */
final class SammelzahlungService
{
    /** @var callable */
    private $behandlungSumme;

    public function __construct(
        private readonly object $db,
        private readonly TseBuchung $tse,
        callable $behandlungSumme,
    ) {
        $this->behandlungSumme = $behandlungSumme;
    }

    /**
     * Offene Summen fuer den Dialog (wie behbez_dialog.php::make_bez_window()):
     * Behandlungen ohne Rechnung/Quittung (rechnung_id < 1 und > -1000).
     */
    public function summen($besitzerId, $patientId, $behandlungId): array
    {
        $db = $this->db;
        $db->query_params(
            "SELECT COALESCE(SUM(b.offen), 0) FROM vs_behandlung b, vs_patient p " .
            "WHERE b.patient_id = p.patient_id AND p.besitzer_id = $1 " .
            "AND b.rechnung_id < 1 AND b.rechnung_id > -1000 AND b.offen > 0",
            [$besitzerId]
        );
        $row = $db->fetch_row();
        $db->free_result();
        $besSumme = (float)$row[0];

        $patSumme = 0.0;
        if ($patientId) {
            $db->query_params(
                "SELECT COALESCE(SUM(offen), 0) FROM vs_behandlung " .
                "WHERE patient_id = $1 AND rechnung_id < 1 AND rechnung_id > -1000 AND offen > 0",
                [$patientId]
            );
            $row = $db->fetch_row();
            $db->free_result();
            $patSumme = (float)$row[0];
        }

        $behSumme = 0.0;
        if ($behandlungId) {
            $db->query_params(
                "SELECT COALESCE(offen, 0) FROM vs_behandlung WHERE behandlung_id = $1 " .
                "AND rechnung_id < 1 AND rechnung_id > -1000",
                [$behandlungId]
            );
            $row = $db->fetch_row();
            $db->free_result();
            $behSumme = $row ? (float)$row[0] : 0.0;
        }

        return ['bes_sum' => $besSumme, 'pat_sum' => $patSumme, 'beh_sum' => $behSumme];
    }

    /**
     * Bucht die Sammelzahlung. $auswahl 'bes'|'pat'|'beh' (vom Aufrufer
     * geprueft), $erwarteteSumme = dem Nutzer angezeigte Summe (409, wenn
     * inzwischen anders). $bemerkung = fertiger bez_bemerkung-Text,
     * $time = time_id. Rueckgabe: tse_fehler (Liste) und anzahl.
     */
    public function zahlen(string $auswahl, $besitzerId, $patientId, $behandlungId, float $erwarteteSumme,
        $datum, $typ, string $quittung, string $bemerkung, $userId, int $time, bool $tseIgnorieren): array
    {
        $db = $this->db;
        // Wie im Original: stimmt die angezeigte (evtl. veraltete) Summe noch?
        $summen = $this->summen($besitzerId, $patientId, $behandlungId);
        $aktuelleSumme = $summen[['bes' => 'bes_sum', 'pat' => 'pat_sum', 'beh' => 'beh_sum'][$auswahl]];
        if (abs($aktuelleSumme - $erwarteteSumme) > 0.01) {
            throw new KasseFehler(409, 'Die Zahlung kann nicht verbucht werden: Die Summe ist nicht mehr aktuell (' .
                number_format($aktuelleSumme, 2, ',', '.') . ' €). Bitte neu laden.');
        }

        $behandlungIds = $this->behandlungen($auswahl, $besitzerId, $patientId, $behandlungId);

        // Alles in einer Transaktion; bei TSE-Fehler wird nichts gebucht,
        // ausser "tse_ignorieren" ist gesetzt - dann wird gebucht und der
        // Fehler an vs_bezahlt.tse_error vermerkt.
        $signieren = $this->tse->aktiv() && $this->tse->regeln()->korrigiert();
        $tseFehler = [];
        $tseToken = null;
        $db->query("BEGIN");

        $anzahlBezahlt = 0;
        foreach ($behandlungIds as $bId) {
            $db->query_params(
                "SELECT brutto, brutto_a, brutto_b, brutto_abgabemed, offen FROM vs_behandlung WHERE behandlung_id = $1",
                [$bId]
            );
            $beh = $db->fetch_row();
            $db->free_result();
            if (!$beh || (float)$beh[4] <= 0) continue; // Behandlung ist bereits voll bezahlt

            $db->query_params(
                "SELECT SUM(betrag), SUM(brutto_a), SUM(brutto_b), SUM(brutto_abgabemed) FROM vs_bezahlt WHERE behandlung_id = $1",
                [$bId]
            );
            $bez = $db->fetch_row();
            $db->free_result();
            $brutto = $beh[0] - ($bez[0] ?? 0);
            $bruttoA = $beh[1] - ($bez[1] ?? 0);
            $bruttoB = $beh[2] - ($bez[2] ?? 0);
            $bruttoAbgabemed = $beh[3] - ($bez[3] ?? 0);

            $db->query_params(
                "INSERT INTO vs_bezahlt (datum, typ, gebucht, quittung, betrag, brutto_a, brutto_b, " .
                "brutto_abgabemed, bez_bemerkung, behandlung_id, rechnung_id, user_id, time_id, gv_typ) VALUES " .
                "($1, $2, '0', $3, $4, $5, $6, $7, $8, $9, '-1', $10, $11, $12) RETURNING bezahlt_id",
                [$datum, $typ, $quittung, $brutto, $bruttoA, $bruttoB, $bruttoAbgabemed, $bemerkung, $bId, $userId, $time,
                    $signieren ? 'Umsatz' : null]
            );
            $bezahltId = (int)($db->fetch_row()[0] ?? 0);
            $db->free_result();

            ($this->behandlungSumme)($db, $bId);

            if ($signieren) {
                $m = fn($x) => Money::fromEuro($x);
                $r = $this->tse->signierenMitToken($tseToken, 'BEH-' . $bId, 'Umsatz',
                    Receipt::sale($m($bruttoA), $m($bruttoB), $m($brutto), PaymentType::from($this->tse->zahlart((string)$typ))),
                    null, Reference::behandlung($bId));
                if ($r['transaction_id']) {
                    $db->query_params("UPDATE vs_bezahlt SET transaction_id = $1 WHERE bezahlt_id = $2", [$r['transaction_id'], $bezahltId]);
                    $db->free_result();
                }
                if ($r['error']) {
                    $tseFehler[] = $r['error'];
                    $db->query_params("UPDATE vs_bezahlt SET tse_error = $1 WHERE bezahlt_id = $2", [substr($r['error'], 0, 200), $bezahltId]);
                    $db->free_result();
                }
            }

            if ($quittung === '1') {
                $db->query_params("UPDATE vs_behandlung SET rechnung_id = '-1000' WHERE behandlung_id = $1", [$bId]);
                $db->free_result();
            }
            $anzahlBezahlt++;
        }

        if ($tseFehler && !$tseIgnorieren) {
            $db->query("ROLLBACK");
            throw new KasseFehler(502, 'Zahlung nicht gebucht, TSE-Fehler: ' . implode(' / ', $tseFehler));
        }
        $db->query("COMMIT");
        return ['tse_fehler' => $tseFehler, 'anzahl' => $anzahlBezahlt];
    }

    /** Behandlungen der Auswahl (Behandlung / offene des Patienten / alle des Besitzers ohne Rechnung). */
    private function behandlungen(string $auswahl, $besitzerId, $patientId, $behandlungId): array
    {
        if ($auswahl === 'beh') {
            return [(int)$behandlungId];
        }
        if ($auswahl === 'pat') {
            $this->db->query_params(
                "SELECT behandlung_id FROM vs_behandlung WHERE offen > 0.01 AND patient_id = $1 " .
                "AND rechnung_id < 1 AND rechnung_id > -1000",
                [$patientId]
            );
        } else { // bes
            $this->db->query_params(
                "SELECT b.behandlung_id FROM vs_behandlung b, vs_patient p WHERE b.patient_id = p.patient_id " .
                "AND p.besitzer_id = $1 AND b.rechnung_id < 1 AND b.rechnung_id > -1000",
                [$besitzerId]
            );
        }
        $ids = [];
        while ($row = $this->db->fetch_row()) $ids[] = (int)$row[0];
        $this->db->free_result();
        return $ids;
    }
}
