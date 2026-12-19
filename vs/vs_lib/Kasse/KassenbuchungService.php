<?php
namespace Vetsoft\Kasse;

use Vetsoft\Tse\Money;
use Vetsoft\Tse\PaymentType;
use Vetsoft\Tse\Receipt;
use Vetsoft\Tse\Reference;

/**
 * Kassenbuchungen inkl. TSE (TSE Phase 4, vorher in tools/kasse-api.php,
 * tools/kassenbewegung-api.php und tse_lib.php::tse_execute_cash_booking()):
 * Kassenbewegung (Einlage/Entnahme/Transit/Auszahlung) und ihr Storno,
 * Kassenabschluss (DifferenzSollIst + Anfangsbestand) und sein Storno.
 * Kassenbewegungen sind nicht steuerbar (vat_rate NULL). Verhalten und
 * Fehlertexte wie bisher; Ablehnungen als KasseFehler.
 */
final class KassenbuchungService
{
    public function __construct(
        private readonly object $db,
        private readonly TseBuchung $tse,
    ) {
    }

    /**
     * Eine TSE-Buchung fuer Kassenbewegung/Kassenabschluss (start + finish).
     * $betrag VORZEICHENBEHAFTET (Storno = invertierter Betrag);
     * $tseRnr ist immer die kasseb_id.
     */
    public function signieren($tseRnr, string $gvTyp, $betrag, string $paymentType = 'CASH', ?array $metadata = null): array
    {
        if (!$this->tse->aktiv()) {
            return ['transaction_id' => null, 'error' => null];
        }
        $token = $this->tse->token();
        if ($token === null) {
            return ['transaction_id' => null, 'error' => 'TSE-Authentifizierung fehlgeschlagen'];
        }
        $tseRnr = (string)$tseRnr;
        $receipt = Receipt::cashMovement(Money::fromEuro($betrag), PaymentType::from($paymentType));
        $r = $this->tse->signieren($tseRnr, $gvTyp, $receipt, $metadata, $token, Reference::kassenbewegung($tseRnr));
        return ['transaction_id' => $r['transaction_id'], 'error' => $r['error']];
    }

    // ------------------------------------------------------------------
    // Kassenbewegung
    // ------------------------------------------------------------------

    /**
     * Wie kassenbewegung.php: Entnahme/Transit-ab/Auszahlung negativ,
     * Einlage/Transit-zu positiv; "Geldtransit zu/ab" intern einheitlich
     * gv_typ='Geldtransit'. null bei ungueltiger Bewegungsart.
     */
    public static function gvTypUndVorzeichen($bewegungsart, $betragAbsolut): ?array
    {
        $betrag = abs((float)$betragAbsolut);
        switch ($bewegungsart) {
            case 'Privatentnahme':
            case 'Auszahlung':
                return ['gv_typ' => $bewegungsart, 'betrag' => -$betrag];
            case 'Geldtransit ab':
                return ['gv_typ' => 'Geldtransit', 'betrag' => -$betrag];
            case 'Privateinlage':
                return ['gv_typ' => $bewegungsart, 'betrag' => $betrag];
            case 'Geldtransit zu':
                return ['gv_typ' => 'Geldtransit', 'betrag' => $betrag];
            default:
                return null;
        }
    }

    /** Erfasst eine Kassenbewegung mit TSE-Buchung; Rueckgabe kasseb_id. */
    public function bewegungBuchen(string $datum, string $gvTyp, $betrag, string $beschreibung): int
    {
        $db = $this->db;
        $db->query("BEGIN");
        $db->query_params(
            "INSERT INTO vs_kasseb (datum, betrag, gv_typ, beschreibung, storno, time_id) VALUES ($1,$2,$3,$4,'0',$5) RETURNING kasseb_id",
            [$datum, $betrag, $gvTyp, $beschreibung, time()]
        );
        $row = $db->fetch_row();
        $db->free_result();
        $kassebId = (int)$row[0];

        $tseResult = $this->signieren($kassebId, $gvTyp, $betrag);
        if ($tseResult['error']) {
            $db->query("ROLLBACK");
            throw new KasseFehler(502, 'Kassenbewegung nicht gebucht, TSE-Fehler: ' . $tseResult['error']);
        }
        $db->query_params("UPDATE vs_kasseb SET transaction_id = $1 WHERE kasseb_id = $2", [$tseResult['transaction_id'], $kassebId]);
        $db->free_result();
        $db->query("COMMIT");
        return $kassebId;
    }

    /** Storniert eine Kassenbewegung durch eine invertierte TSE-Buchung. */
    public function bewegungStornieren($kassebId): void
    {
        $db = $this->db;
        // Zeilensperre bis zum COMMIT gegen Doppelstorno (= zweite
        // TSE-Gegenbuchung) bei Doppelklick/zwei Arbeitsplaetzen.
        $db->query("BEGIN");
        $db->query_params("SELECT betrag, gv_typ, storno FROM vs_kasseb WHERE kasseb_id = $1 FOR UPDATE", [$kassebId]);
        $row = $db->fetch_row();
        $db->free_result();
        if (!$row) {
            throw new KasseFehler(404, 'Kassenbewegung nicht gefunden');
        }
        if (($row[2] ?? '0') === '1') {
            throw new KasseFehler(422, 'Diese Kassenbewegung ist bereits storniert.');
        }
        if (($row[1] ?? '') === 'Zahlartkorrektur') {
            throw new KasseFehler(422, 'Eine Zahlart-Korrektur wird über die Zahlung der Rechnung geändert, nicht als Kassenbewegung storniert.');
        }
        $invertiert = -(float)$row[0];
        $gvTyp = (string)$row[1];

        $db->query_params("UPDATE vs_kasseb SET storno = '1', time_id_storno = $1 WHERE kasseb_id = $2", [time(), $kassebId]);
        $db->free_result();

        $tseResult = $this->signieren($kassebId, $gvTyp, $invertiert);
        if ($tseResult['error']) {
            $db->query("ROLLBACK");
            throw new KasseFehler(502, 'Storno nicht gebucht, TSE-Fehler: ' . $tseResult['error']);
        }
        $db->query_params("UPDATE vs_kasseb SET transaction_id_storno = $1 WHERE kasseb_id = $2", [$tseResult['transaction_id'], $kassebId]);
        $db->free_result();
        $db->query("COMMIT");
    }

    // ------------------------------------------------------------------
    // Kassenabschluss
    // ------------------------------------------------------------------

    /**
     * Letzter bereits ABGESCHLOSSENER Tagesabschluss (kasseb_id_anfangsbestand
     * gesetzt, nicht storniert) - Basis fuer die Soll-Berechnung.
     */
    public function letzterAbgeschlossener($excludeId = null): ?array
    {
        $sql = "SELECT ist, time_id FROM vs_kasse WHERE kasseb_id_anfangsbestand IS NOT NULL AND storno <> '1'";
        $params = [];
        if ($excludeId !== null) {
            $sql .= " AND kasse_id != $1";
            $params[] = $excludeId;
        }
        // time_id hat Sekundenauflösung. Bei Gleichstand entscheidet die Anlagefolge.
        $sql .= " ORDER BY time_id DESC, kasse_id DESC LIMIT 1";
        $this->db->query_params($sql, $params);
        $row = $this->db->fetch_row();
        $this->db->free_result();
        return $row ?: null;
    }

    /** Kassen-Soll im time_id-Fenster seit dem letzten Abschluss (wie Klassik-kasse.php). */
    public function soll($excludeId = null): array
    {
        $letzter = $this->letzterAbgeschlossener($excludeId);
        $vortagIst = $letzter ? (float)$letzter[0] : 0.0;
        $vonTimeId = $letzter ? (int)$letzter[1] : 0;

        $this->db->query_params(
            "SELECT COALESCE(SUM(betrag),0) FROM vs_kasseb WHERE storno = '0' AND time_id > $1 AND gv_typ NOT IN ('Anfangsbestand','DifferenzSollIst')",
            [$vonTimeId]
        );
        $bewegungen = (float)$this->db->fetch_row()[0];
        $this->db->free_result();

        $this->db->query_params("SELECT COALESCE(SUM(betrag),0) FROM vs_bezahlt WHERE typ = 'B' AND time_id > $1", [$vonTimeId]);
        $einnahme = (float)$this->db->fetch_row()[0];
        $this->db->free_result();

        return [
            'vortag' => $vortagIst,
            'einnahme' => $einnahme,
            'bewegungen' => $bewegungen,
            'soll' => round($vortagIst + $einnahme + $bewegungen, 2),
            'ist_erster_abschluss' => $letzter === null,
        ];
    }

    /**
     * Stornierbar nur, solange kein NEUERER (nicht stornierter)
     * Tagesabschluss existiert - sonst bricht die Vortag/Soll-Kette.
     */
    public function stornoStatus($kasseId): array
    {
        $db = $this->db;
        $db->query_params("SELECT storno, time_id, kasseb_id_anfangsbestand FROM vs_kasse WHERE kasse_id = $1", [$kasseId]);
        $row = $db->fetch_row();
        $db->free_result();
        if (!$row) return ['kann_stornieren' => false, 'storno_hinweis' => 'Kassenabrechnung nicht gefunden.'];
        if (($row[0] ?? '0') === '1') {
            return ['kann_stornieren' => false, 'storno_hinweis' => 'Diese Kassenabrechnung ist bereits storniert.'];
        }
        if (empty($row[2])) {
            return ['kann_stornieren' => false, 'storno_hinweis' => 'Diese Kassenabrechnung wurde noch nicht abgeschlossen.'];
        }
        $db->query_params("SELECT 1 FROM vs_kasse WHERE storno <> '1' AND (time_id, kasse_id) > ($1, $2) LIMIT 1", [$row[1], $kasseId]);
        $hatSpaeteren = (bool)$db->fetch_row();
        $db->free_result();
        if ($hatSpaeteren) {
            return ['kann_stornieren' => false, 'storno_hinweis' => 'Es gibt bereits eine neuere Kassenabrechnung - Storno ist nur für den letzten Abschluss möglich.'];
        }
        return ['kann_stornieren' => true, 'storno_hinweis' => null];
    }

    /**
     * Schliesst eine Kassenabrechnung ab: DifferenzSollIst (nicht beim
     * ersten Abschluss) und Anfangsbestand, beide signiert, in einer
     * Transaktion. $datum/$zeit = datum/time_id des vs_kasse-Satzes.
     * Rueckgabe ['differenz' => ?float, 'kasseb_id_anfangsbestand' => int].
     */
    public function abschliessen($kasseId, $datum, int $zeit, float $ist, string $bemerkung): array
    {
        $db = $this->db;
        // Zeilensperre bis zum COMMIT und erneute Pruefung: ein zweiter,
        // gleichzeitiger Abschluss (Doppelklick) wartet hier und sieht danach
        // den bereits gesetzten Anfangsbestand.
        $db->query("BEGIN");
        $db->query_params("SELECT kasseb_id_anfangsbestand FROM vs_kasse WHERE kasse_id = $1 FOR UPDATE", [$kasseId]);
        $gesperrt = $db->fetch_row();
        $db->free_result();
        if (!empty($gesperrt[0])) {
            throw new KasseFehler(422, 'Diese Kassenabrechnung wurde bereits abgeschlossen.');
        }

        $sollInfo = $this->soll($kasseId);
        if (!$sollInfo['ist_erster_abschluss'] && $ist <= 0) {
            throw new KasseFehler(422, 'Ist-Wert muss größer 0.00 sein');
        }

        $differenz = round($ist - $sollInfo['soll'], 2);
        $kassebSollistId = null;

        if (!$sollInfo['ist_erster_abschluss']) {
            $db->query_params(
                "INSERT INTO vs_kasseb (datum, betrag, gv_typ, beschreibung, storno, time_id) VALUES ($1,$2,'DifferenzSollIst',$3,'0',$4) RETURNING kasseb_id",
                [$datum, $differenz, $bemerkung, $zeit]
            );
            $row = $db->fetch_row();
            $db->free_result();
            $kassebSollistId = (int)$row[0];

            $tseResult = $this->signieren($kassebSollistId, 'DifferenzSollIst', $differenz);
            if ($tseResult['error']) {
                $db->query("ROLLBACK");
                throw new KasseFehler(502, 'Kassenabrechnung nicht gebucht, TSE-Fehler (DifferenzSollIst): ' . $tseResult['error']);
            }
            $db->query_params("UPDATE vs_kasseb SET transaction_id = $1 WHERE kasseb_id = $2", [$tseResult['transaction_id'], $kassebSollistId]);
            $db->free_result();
        }

        // +1, damit Anfangsbestand nicht denselben time_id wie
        // DifferenzSollIst traegt (wie im Original, "zeit_anf").
        $db->query_params(
            "INSERT INTO vs_kasseb (datum, betrag, gv_typ, beschreibung, storno, time_id) VALUES ($1,$2,'Anfangsbestand','','0',$3) RETURNING kasseb_id",
            [$datum, $ist, $zeit + 1]
        );
        $row = $db->fetch_row();
        $db->free_result();
        $kassebAnfangId = (int)$row[0];

        $tseResult2 = $this->signieren($kassebAnfangId, 'Anfangsbestand', $ist);
        if ($tseResult2['error']) {
            $db->query("ROLLBACK");
            throw new KasseFehler(502, 'Kassenabrechnung nicht gebucht, TSE-Fehler (Anfangsbestand): ' . $tseResult2['error']);
        }
        $db->query_params("UPDATE vs_kasseb SET transaction_id = $1 WHERE kasseb_id = $2", [$tseResult2['transaction_id'], $kassebAnfangId]);
        $db->free_result();

        $db->query_params(
            "UPDATE vs_kasse SET ist = $1, bemerkung = $2, differenzsollist = $3, kasseb_id_sollist = $4, kasseb_id_anfangsbestand = $5 WHERE kasse_id = $6",
            [$ist, $bemerkung, $sollInfo['ist_erster_abschluss'] ? null : $differenz, $kassebSollistId, $kassebAnfangId, $kasseId]
        );
        $db->free_result();
        $db->query("COMMIT");

        return [
            'differenz' => $sollInfo['ist_erster_abschluss'] ? null : $differenz,
            'kasseb_id_anfangsbestand' => $kassebAnfangId,
        ];
    }

    /** Storniert einen Kassenabschluss (invertierte Buchungen beider Bewegungen). */
    public function abschlussStornieren($kasseId): void
    {
        $db = $this->db;
        // Zeilensperre bis zum COMMIT gegen Doppelstorno; Statuspruefung danach.
        $db->query("BEGIN");
        $db->query_params("SELECT 1 FROM vs_kasse WHERE kasse_id = $1 FOR UPDATE", [$kasseId]);
        $db->free_result();
        $status = $this->stornoStatus($kasseId);
        if (!$status['kann_stornieren']) {
            throw new KasseFehler(422, 'Kann nicht storniert werden: ' . $status['storno_hinweis']);
        }

        $db->query_params("SELECT kasseb_id_sollist, kasseb_id_anfangsbestand FROM vs_kasse WHERE kasse_id = $1", [$kasseId]);
        $ids = $db->fetch_row();
        $db->free_result();
        $zeitStorno = time();

        foreach ([$ids[0], $ids[1]] as $kassebId) {
            if (empty($kassebId)) continue;
            $db->query_params("SELECT betrag, gv_typ FROM vs_kasseb WHERE kasseb_id = $1", [$kassebId]);
            $bewegung = $db->fetch_row();
            $db->free_result();
            $invertiert = -(float)$bewegung[0];

            $db->query_params("UPDATE vs_kasseb SET storno = '1', time_id_storno = $1 WHERE kasseb_id = $2", [$zeitStorno, $kassebId]);
            $db->free_result();

            $tseResult = $this->signieren($kassebId, (string)$bewegung[1], $invertiert);
            if ($tseResult['error']) {
                $db->query("ROLLBACK");
                throw new KasseFehler(502, 'Storno nicht gebucht, TSE-Fehler: ' . $tseResult['error']);
            }
            $db->query_params("UPDATE vs_kasseb SET transaction_id_storno = $1 WHERE kasseb_id = $2", [$tseResult['transaction_id'], $kassebId]);
            $db->free_result();
        }
        $db->query_params("UPDATE vs_kasse SET storno = '1' WHERE kasse_id = $1", [$kasseId]);
        $db->free_result();
        $db->query("COMMIT");
    }
}
