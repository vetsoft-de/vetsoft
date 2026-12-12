<?php
namespace Vetsoft\Dsfinvk;

use Vetsoft\Tse\TseRegeln;

/**
 * Baut den DSFinV-K-Kassenabschluss (cash_point_closing) aus den
 * tatsaechlich signierten Belegen (vs_transaction.json) eines
 * time_id-Fensters (von, bis]: je Beleg eine Einzelaufzeichnung
 * (BelegBuilder), die Summen (cash_statement) werden daraus gebildet.
 *
 * Welche Belege dazugehoeren, ergibt sich aus den Buchungen, die im Fenster
 * liegen und auf einen Beleg verweisen (vs_bezahlt, vs_ausbuchung,
 * vs_kasseb inkl. Storno). gv_typ 'Init' wird nie erfasst.
 */
final class ClosingBuilder
{
    /** @var array<string, bool> */
    private static array $spalten = [];

    public function __construct(
        private readonly object $db,
        private readonly TseRegeln $regeln,
    ) {
    }

    /**
     * Zeitfenster (von, bis] eines Kassenabschlusses mit time_id $zeit.
     * Der Anfangsbestand des naechsten Tages traegt time_id $zeit + 1 und
     * gehoert an den Beginn des NEUEN Zeitraums - so haben es auch die
     * Abschluesse der frueheren Oberflaeche gehalten. Jeder Abschluss
     * enthaelt damit genau einen Anfangsbestand (Befund B8). Gilt fuer alle
     * Tage; die Abschluesse ab 06.08.2026 werden damit neu aufgebaut.
     */
    public function fenster(int $vonTimeId, int $zeit, string $geschaeftsdatum = ''): array
    {
        return [$vonTimeId, $zeit];
    }

    /**
     * time_id des Kassenabschlusses UNMITTELBAR VOR $timeId (abgeschlossen,
     * nicht storniert) - die Untergrenze des Fensters. Bewusst unabhaengig
     * davon, ob der Vorgaenger bei Fiskaly eingereicht ist: frueher wurde
     * der letzte EINGEREICHTE Abschluss genommen, dadurch hat der erste je
     * eingereichte Abschluss alle Belege seit Beginn enthalten und ein
     * fehlgeschlagener Tag waere im Folgetag mitgezaehlt worden.
     */
    public function vorherigerAbschlussTimeId(int $timeId): int
    {
        $this->db->query_params(
            "SELECT time_id FROM vs_kasse WHERE kasseb_id_anfangsbestand IS NOT NULL AND storno <> '1' AND time_id < $1 ORDER BY time_id DESC LIMIT 1",
            [$timeId]
        );
        $row = $this->db->fetch_row();
        $this->db->free_result();
        return $row ? (int)$row[0] : 0;
    }

    /** Fenster (von, bis] des Kassenabschlusses mit time_id $zeit. */
    public function fensterFuer(int $zeit, string $geschaeftsdatum): array
    {
        return $this->fenster($this->vorherigerAbschlussTimeId($zeit), $zeit, $geschaeftsdatum);
    }

    /**
     * transaction_ids aller Belege im Fenster (von, bis] - bis=null = bis
     * jetzt. Original-Buchung und spaetere Storno-Gegenbuchung einer
     * Kassenbewegung werden je ueber ihr eigenes time_id/time_id_storno
     * eingeordnet (DSFinV-K ist ein Beleg-Log, keine laufende Summe).
     */
    public function transaktionen($vonTimeId, $bisTimeId = null): array
    {
        $db = $this->db;
        $ids = [];
        $bedingung = $bisTimeId !== null ? "AND time_id <= $2" : "";
        $params = $bisTimeId !== null ? [$vonTimeId, $bisTimeId] : [$vonTimeId];

        $db->query_params("SELECT transaction_id FROM vs_bezahlt WHERE transaction_id IS NOT NULL AND time_id > $1 $bedingung", $params);
        while ($row = $db->fetch_row()) $ids[] = $row[0];
        $db->free_result();

        // Forderungsentstehungen des neuen Modells (ab TSE-Stichtag) haengen
        // an der Zahlung, bei der sie entstanden sind (Befund T3).
        if ($this->spalteVorhanden('vs_bezahlt', 'transaction_id_forderung')) {
            $db->query_params("SELECT transaction_id_forderung FROM vs_bezahlt WHERE transaction_id_forderung IS NOT NULL AND time_id > $1 $bedingung", $params);
            while ($row = $db->fetch_row()) $ids[] = $row[0];
            $db->free_result();
        }

        // Ausbuchungen mit USt-Korrektur (nur Soll-Versteuerung).
        if ($this->spalteVorhanden('vs_ausbuchung', 'transaction_id')) {
            $db->query_params("SELECT transaction_id FROM vs_ausbuchung WHERE transaction_id IS NOT NULL AND time_id > $1 $bedingung", $params);
            while ($row = $db->fetch_row()) $ids[] = $row[0];
            $db->free_result();
        }

        // Forderungsentstehung des alten Modells: Verweis steht an der Rechnung,
        // eingeordnet nach dem Zeitpunkt des Belegs selbst.
        $bedingungT = $bisTimeId !== null ? "AND (t.json->>'time_start')::bigint <= $2" : "";
        $db->query_params(
            "SELECT DISTINCT t.transaction_id FROM vs_rechnung r JOIN vs_transaction t ON t.transaction_id = r.transaction_id " .
            "WHERE t.gv_typ = 'Forderungsentstehung' AND t.json->>'state' = 'FINISHED' AND (t.json->>'time_start')::bigint > $1 $bedingungT",
            $params
        );
        while ($row = $db->fetch_row()) $ids[] = $row[0];
        $db->free_result();

        // Forderungsentstehung des alten Modells ab 08/2026: steht weder an der
        // Rechnung noch an der Zahlung, sondern nur als Basistransaktion der
        // zugehoerigen Aufloesung. Nur mit gebuchter Zahlung (eine signierte
        // Entstehung, deren Buchung zurueckgerollt wurde, gehoert nicht hinein).
        $bedingungB = $bisTimeId !== null ? "AND b.time_id <= $2" : "";
        $db->query_params(
            "SELECT DISTINCT f.transaction_id FROM vs_bezahlt b JOIN vs_transaction a ON a.transaction_id = b.transaction_id " .
            "JOIN vs_transaction f ON f.transaction_id::text = a.json->'metadata'->>'Basistransaktion' " .
            "WHERE f.gv_typ = 'Forderungsentstehung' AND f.json->>'state' = 'FINISHED' AND b.time_id > $1 $bedingungB " .
            "AND (f.json->>'time_start')::bigint > $1 " . ($bisTimeId !== null ? "AND (f.json->>'time_start')::bigint <= $2" : ""),
            $params
        );
        while ($row = $db->fetch_row()) $ids[] = $row[0];
        $db->free_result();

        $db->query_params("SELECT transaction_id FROM vs_kasseb WHERE transaction_id IS NOT NULL AND time_id > $1 $bedingung", $params);
        while ($row = $db->fetch_row()) $ids[] = $row[0];
        $db->free_result();

        $bedingungStorno = $bisTimeId !== null ? "AND time_id_storno <= $2" : "";
        $db->query_params("SELECT transaction_id_storno FROM vs_kasseb WHERE transaction_id_storno IS NOT NULL AND time_id_storno > $1 $bedingungStorno", $params);
        while ($row = $db->fetch_row()) $ids[] = $row[0];
        $db->free_result();

        return array_values(array_unique($ids));
    }

    /**
     * Payload des Abschlusses; [payload, Fehler]. $exportId = vs_kasse.kasse_id
     * (cash_point_closing_export_id). $geschaeftsdatum ('Y-m-d') ist das
     * Datum des Tagesabschlusses: Fiskaly leitet das Geschaeftsdatum fuer
     * den Exportfilter aus head.export_creation_date ab - auch eine spaete
     * Neu-Einreichung (Massenkorrektur) muss das ORIGINAL-Datum tragen.
     */
    public function bauen($exportId, $vonTimeId, $bisTimeId, string $geschaeftsdatum, string $clientId): array
    {
        $transactionIds = $this->transaktionen($vonTimeId, $bisTimeId);
        if (empty($transactionIds)) {
            return [null, 'Keine TSE-Transaktionen in diesem Zeitraum gefunden.'];
        }

        $placeholders = [];
        $params = [];
        foreach ($transactionIds as $i => $tid) {
            $placeholders[] = '$' . ($i + 1);
            $params[] = $tid;
        }
        // Nur der abgeschlossene Stand: Startzeilen haben keinen Beleginhalt.
        $this->db->query_params(
            "SELECT transaction_id, gv_typ, json FROM vs_transaction WHERE transaction_id IN (" . implode(',', $placeholders) . ") " .
            "AND gv_typ NOT IN ('Init','Abbruch') AND json->>'state' = 'FINISHED' ORDER BY id",
            $params
        );
        $rows = [];
        while ($row = $this->db->fetch_row()) $rows[] = $row;
        $this->db->free_result();

        if (empty($rows)) {
            return [null, 'Keine gueltigen TSE-Belege (ohne Init) in diesem Zeitraum gefunden.'];
        }
        [$eigene, $fremde] = self::nachClient($rows, $clientId);
        if (empty($eigene)) {
            return [null, 'Keine TSE-Belege dieses Kassen-Clients in diesem Zeitraum (' . count($fremde) . ' Belege eines anderen Clients/einer frueheren TSS).'];
        }
        $ids = array_column($eigene, 0);
        $kontext = $this->belegKontext($ids);
        foreach ($eigene as $zeile) {
            $start = (int)(json_decode((string)$zeile[2], true)['time_start'] ?? 0);
            if ($start > 0 && isset($kontext[$zeile[0]]) && $this->regeln->korrigiert(date('Y-m-d', $start))) {
                $kontext[$zeile[0]]['zahlart_signiert'] = true;
            }
        }
        return [self::payload($eigene, $exportId, $geschaeftsdatum, $clientId, $kontext, $this->positionen($kontext)), null];
    }

    /**
     * Vetsoft-Buchung je transaction_id: export_id, typ, benutzer, name,
     * besitzer_id, rechnung_id, behandlung_id, rechnungnummer, storno.
     */
    public function belegKontext(array $ids): array
    {
        if (!$ids) return [];
        $liste = '{' . implode(',', $ids) . '}';
        $kontext = [];
        $felder = "b.typ, COALESCE(u.db_user, 'dummy'), bes.name, trim(to_char(bes.besitzer_id, '999999')), " .
            "r.rechnung_id, b.behandlung_id, r.rechnungnummer";
        $von = "FROM vs_bezahlt b JOIN vs_rechnung r ON r.rechnung_id = b.rechnung_id " .
            "JOIN vs_besitzer bes ON bes.besitzer_id = r.besitzer_id LEFT JOIN vs_user u ON u.user_id = r.user_id ";
        // Die Forderungsentstehung ist ein eigener Beleg neben der Zahlung und
        // braucht deshalb eine eigene Export-ID (BON_ID ist eindeutig).
        $abfragen = [
            ["SELECT b.transaction_id::text, 'Bez_ID_' || b.bezahlt_id, $felder $von WHERE b.transaction_id = ANY($1::uuid[]) ORDER BY b.bezahlt_id", false],
            ["SELECT r.transaction_id::text, 'Ford_ID_' || b.bezahlt_id, $felder $von WHERE r.transaction_id = ANY($1::uuid[]) ORDER BY b.bezahlt_id", true],
            ["SELECT a.json->'metadata'->>'Basistransaktion', 'Ford_ID_' || b.bezahlt_id, $felder $von " .
                "JOIN vs_transaction a ON a.transaction_id = b.transaction_id WHERE a.json->'metadata'->>'Basistransaktion' = ANY($1::text[]) ORDER BY b.bezahlt_id", true],
        ];
        if ($this->spalteVorhanden('vs_bezahlt', 'transaction_id_forderung')) {
            $abfragen[] = ["SELECT b.transaction_id_forderung::text, 'Ford_ID_' || b.bezahlt_id, $felder $von WHERE b.transaction_id_forderung = ANY($1::uuid[]) ORDER BY b.bezahlt_id", true];
        }
        // Zahlung aus der Karteikarte (ohne Rechnung, rechnung_id -1): Besitzer ueber die Behandlung.
        $abfragen[] = ["SELECT b.transaction_id::text, 'Bez_ID_' || b.bezahlt_id, b.typ, COALESCE(u.db_user, 'dummy'), bes.name, " .
            "trim(to_char(bes.besitzer_id, '999999')), -1, b.behandlung_id, '' FROM vs_bezahlt b " .
            "JOIN vs_behandlung h ON h.behandlung_id = b.behandlung_id JOIN vs_patient p ON p.patient_id = h.patient_id " .
            "JOIN vs_besitzer bes ON bes.besitzer_id = p.besitzer_id LEFT JOIN vs_user u ON u.user_id = b.user_id " .
            "WHERE b.rechnung_id <= 0 AND b.transaction_id = ANY($1::uuid[]) ORDER BY b.bezahlt_id", false];
        if ($this->spalteVorhanden('vs_ausbuchung', 'transaction_id')) {
            $abfragen[] = ["SELECT a.transaction_id::text, 'Aus_ID_' || a.ausbuchung_id, NULL, COALESCE(u.db_user, 'dummy'), bes.name, " .
                "trim(to_char(bes.besitzer_id, '999999')), r.rechnung_id, a.behandlung_id, r.rechnungnummer FROM vs_ausbuchung a " .
                "JOIN vs_rechnung r ON r.rechnung_id = a.rechnung_id JOIN vs_besitzer bes ON bes.besitzer_id = r.besitzer_id " .
                "LEFT JOIN vs_user u ON u.user_id = a.user_id WHERE a.transaction_id = ANY($1::uuid[])", true];
        }
        foreach ($abfragen as [$sql, $forderung]) {
            $this->db->query_params($sql, [$liste]);
            while ($r = $this->db->fetch_row()) {
                $kontext[$r[0]] ??= ['export_id' => $r[1], 'typ' => $r[2], 'benutzer' => $r[3], 'name' => $r[4], 'besitzer_id' => $r[5],
                    'rechnung_id' => (int)$r[6], 'behandlung_id' => $r[7] === null ? null : (int)$r[7], 'rechnungnummer' => (string)$r[8],
                    'storno' => !$forderung && str_ends_with((string)$r[8], 'S')];
            }
            $this->db->free_result();
        }
        foreach ([['transaction_id', false], ['transaction_id_storno', true]] as [$spalte, $storno]) {
            $this->db->query_params("SELECT $spalte, 'KAS_ID_' || kasseb_id, transaction_id FROM vs_kasseb WHERE $spalte = ANY($1::uuid[])", [$liste]);
            while ($r = $this->db->fetch_row()) {
                // Buchung und Storno koennen im selben Abschluss liegen, BON_ID ist eindeutig.
                $kontext[$r[0]] ??= ['export_id' => $r[1] . ($storno ? '_S' : ''), 'storno' => $storno] + ($storno && $r[2] ? ['original_tx' => $r[2]] : []);
            }
            $this->db->free_result();
        }
        // Stornorechnung: Originalzahlung gleicher Behandlung mit umgekehrtem Betrag.
        foreach ($kontext as $tx => $k) {
            if (empty($k['storno']) || empty($k['rechnung_id'])) continue;
            $this->db->query_params(
                "SELECT o.transaction_id FROM vs_bezahlt s JOIN vs_rechnung sr ON sr.rechnung_id = s.rechnung_id " .
                "JOIN vs_rechnung orig ON orig.rechnungnummer = rtrim(sr.rechnungnummer, 'S') " .
                "JOIN vs_bezahlt o ON o.rechnung_id = orig.rechnung_id AND o.betrag = -s.betrag AND o.behandlung_id IS NOT DISTINCT FROM s.behandlung_id " .
                "WHERE s.transaction_id = $1 AND o.transaction_id IS NOT NULL ORDER BY o.bezahlt_id",
                [$tx]
            );
            $treffer = [];
            while ($r = $this->db->fetch_row()) $treffer[] = $r[0];
            $this->db->free_result();
            if (count($treffer) === 1) $kontext[$tx]['original_tx'] = $treffer[0];
        }
        return $kontext;
    }

    /**
     * Positionen je Rechnung: [rechnung_id => [behandlung_id => [Position...]]].
     * Eine Stornorechnung zeigt auf die Positionen der Originalrechnung.
     */
    public function positionen(array $kontext): array
    {
        $nummern = [];
        $behandlungen = [];
        foreach ($kontext as $k) {
            if (empty($k['rechnung_id'])) continue;
            if (!empty($k['behandlung_id'])) $behandlungen[(int)$k['behandlung_id']] = (int)$k['rechnung_id'];
            if ($k['rechnung_id'] > 0) $nummern[(int)$k['rechnung_id']] = rtrim((string)$k['rechnungnummer'], 'S');
        }
        if (!$nummern && !$behandlungen) return [];
        $this->db->query_params(
            "SELECT o.rechnung_id, o.rechnungnummer FROM vs_rechnung o WHERE o.rechnungnummer = ANY($1::text[])",
            ['{' . implode(',', array_map(fn($n) => '"' . str_replace('"', '', $n) . '"', array_unique($nummern))) . '}']
        );
        $original = [];
        while ($r = $this->db->fetch_row()) $original[(string)$r[1]] = (int)$r[0];
        $this->db->free_result();
        $this->db->query_params(
            "SELECT h.rechnung_id, h.behandlung_id, p.behposition_id, p.menge, p.typ, p.brutto, p.netto, p.betragmwst, p.mwst, " .
            "COALESCE(NULLIF(p.bezeichnung, ''), p.rechbezeichnung), p.ziffer, h.datum, h.diagnose, h.patient_id, t.tierart, t.rasse, t.name " .
            "FROM vs_behandlung h JOIN vs_behposition p ON p.behandlung_id = h.behandlung_id LEFT JOIN vs_patient t ON t.patient_id = h.patient_id " .
            // Auch ueber die Behandlung der Zahlung: Sie kann nach dem Bezahlen
            // von der Rechnung geloest worden sein.
            "WHERE h.rechnung_id = ANY($1::bigint[]) OR h.behandlung_id = ANY($2::bigint[]) ORDER BY h.patient_id, h.datum, p.behposition_id",
            ['{' . implode(',', array_values($original)) . '}', '{' . implode(',', array_keys($behandlungen)) . '}']
        );
        $je = [];
        $jeBehandlung = [];
        while ($r = $this->db->fetch_row()) {
            $jeBehandlung[(int)$r[1]][] = $je[(int)$r[0]][(int)$r[1]][] = [
                'behposition_id' => $r[2], 'menge' => $r[3], 'typ' => $r[4], 'brutto' => $r[5], 'netto' => $r[6], 'betragmwst' => $r[7], 'mwst' => $r[8],
                'bezeichnung' => $r[9],
                'text' => implode(', ', [$r[11], $r[13], $r[14], $r[15], $r[16], $r[12], $r[2], $r[9], $r[10]]),
            ];
        }
        $this->db->free_result();
        $aus = [];
        foreach ($nummern as $rechnungId => $nummer) {
            if (isset($original[$nummer], $je[$original[$nummer]])) $aus[$rechnungId] = $je[$original[$nummer]];
        }
        foreach ($behandlungen as $behandlungId => $rechnungId) {
            if (isset($jeBehandlung[$behandlungId])) $aus[$rechnungId][$behandlungId] ??= $jeBehandlung[$behandlungId];
        }
        return $aus;
    }

    /**
     * Trennt Belegzeilen [transaction_id, gv_typ, json] nach Kassen-Client:
     * [eigene, fremde]. Ein Abschluss gehoert zu genau einem Client; Belege
     * einer frueheren TSS (anderer Client) gehoeren nicht hinein. Zeilen
     * ohne client_id im Journal zaehlen als eigene.
     */
    public static function nachClient(array $rows, string $clientId): array
    {
        $eigene = [];
        $fremde = [];
        foreach ($rows as $row) {
            $client = json_decode((string)$row[2], true)['client_id'] ?? null;
            if ($client === null || $client === '' || $client === $clientId) {
                $eigene[] = $row;
            } else {
                $fremde[] = $row;
            }
        }
        return [$eigene, $fremde];
    }

    /** Baut den Abschluss und reicht ihn ein; [closing_id, Fehler]. */
    public function einreichen(DsfinvkClient $client, string $token, $exportId, $vonTimeId, $bisTimeId, string $geschaeftsdatum): array
    {
        [$payload, $error] = $this->bauen($exportId, $vonTimeId, $bisTimeId, $geschaeftsdatum, $client->clientId());
        if ($error) return [null, $error];
        return $client->cashPointClosingEinreichen($token, $payload);
    }

    /**
     * Payload aus den Belegzeilen [transaction_id, gv_typ, json] (rein, ohne
     * Datenbank - fuer Tests). $kontext/$positionen wie belegKontext() und
     * positionen().
     */
    public static function payload(array $rows, $exportId, string $geschaeftsdatum, string $clientId, array $kontext = [], array $positionen = []): array
    {
        $belege = [];
        foreach ($rows as $zeile) {
            $bezug = $kontext[$zeile[0]] ?? null;
            $jeBehandlung = $positionen[$bezug['rechnung_id'] ?? 0] ?? [];
            // Erst die Behandlung des Belegs, dann die ganze Rechnung.
            $kandidaten = [$jeBehandlung[$bezug['behandlung_id'] ?? 0] ?? [],
                ($jeBehandlung && ($bezug['rechnung_id'] ?? 0) > 0) ? array_merge(...array_values($jeBehandlung)) : []];
            $beleg = BelegBuilder::beleg($zeile, $bezug, $kandidaten, $clientId);
            if ($beleg !== null) $belege[] = $beleg;
        }
        return [
            'cash_point_closing_export_id' => $exportId,
            'client_id' => $clientId,
            'head' => [
                'export_creation_date' => strtotime($geschaeftsdatum . ' 12:00:00 UTC'),
                'first_transaction_export_id' => $rows[0][0],
                'last_transaction_export_id' => $rows[count($rows) - 1][0],
            ],
            'cash_statement' => BelegBuilder::kassenbericht($belege),
            'transactions' => $belege,
        ];
    }

    /**
     * vat_definition_export_id (kontospezifisch, via GET /vat_definitions
     * ermittelt): 1 = 19 % (NORMAL), 2 = 7 % (REDUCED_1), 5 = nicht steuerbar.
     */
    public static function vatDefinitionId(string $vatRate): int
    {
        return match ($vatRate) {
            'NORMAL' => 1,
            'REDUCED_1' => 2,
            default => 5,
        };
    }

    public static function vatRate(string $vatRate): float
    {
        return match ($vatRate) {
            'NORMAL' => 0.19,
            'REDUCED_1' => 0.07,
            default => 0.0,
        };
    }

    public static function paymentLabel(string $paymentType): string
    {
        return $paymentType === 'CASH' ? 'Bar' : 'Unbar';
    }

    /** Ist eine Spalte vorhanden? (Code darf vor der Migration nicht scheitern.) */
    public function spalteVorhanden(string $tabelle, string $spalte): bool
    {
        $k = "$tabelle.$spalte";
        if (!isset(self::$spalten[$k])) {
            $this->db->query_params(
                "SELECT 1 FROM information_schema.columns WHERE table_name = $1 AND column_name = $2 AND table_schema = ANY (current_schemas(false))",
                [$tabelle, $spalte]
            );
            self::$spalten[$k] = (bool)$this->db->fetch_row();
            $this->db->free_result();
        }
        return self::$spalten[$k];
    }
}
