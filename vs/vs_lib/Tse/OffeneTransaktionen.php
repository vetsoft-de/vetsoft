<?php
namespace Vetsoft\Tse;

/**
 * TSE-Transaktionen, die im lokalen Journal nur als gestartet (ACTIVE)
 * stehen. Vor jedem Eingriff wird der echte Stand bei Fiskaly abgefragt:
 *
 * - Bei Fiskaly abgeschlossen (FINISHED) oder abgebrochen (CANCELLED): Der
 *   Vorgang ist laengst erledigt, nur die Antwort wurde nie ins Journal
 *   geschrieben. Das betrifft vor allem Kassenbewegungen der frueheren
 *   Klassik-Oberflaeche (Geldtransit, Auszahlung, Privatentnahme/-einlage),
 *   die in der Regel ordnungsgemaess signiert waren.
 *   Der Fiskaly-Stand wird unveraendert nachgetragen ("nachgezogen"), bei
 *   FINISHED mit dem urspruenglichen gv_typ - damit findet die DSFinV-K-
 *   Nachreichung den Beleginhalt.
 * - Bei Fiskaly wirklich offen (ACTIVE): abbrechen (CANCELLED), mit der
 *   naechsten Revision laut Fiskaly. NICHT nachtraeglich abschliessen (das
 *   ergaebe Belege mit heutigem Zeitpunkt fuer alte Vorgaenge); der Abbruch
 *   kommt wie ueblich als gv_typ 'Abbruch' ins Journal.
 *
 * Nur Transaktionen, die aelter als $mindestAlter Sekunden sind - ein
 * gerade laufender Vorgang wird nie angefasst. TSS und Client stehen im
 * Journal (Fiskaly-Antwort); $clientFabrik baut dafuer den TseClient.
 */
final class OffeneTransaktionen
{
    /** @var callable(string $tssId, string $clientId): TseClient */
    private $clientFabrik;

    public function __construct(
        private readonly object $db,
        private readonly object $journalDb,
        callable $clientFabrik,
        private readonly int $mindestAlter = 86400,
        private readonly ?int $jetzt = null,
    ) {
        $this->clientFabrik = $clientFabrik;
    }

    /**
     * Offene Transaktionen, aelteste zuerst: je ['transaction_id', 'tss_id',
     * 'client_id', 'revision' (letzte), 'gv_typ', 'tse_rnr', 'start' (Unix)].
     */
    public function liste(): array
    {
        $grenze = ($this->jetzt ?? time()) - $this->mindestAlter;
        $this->db->query_params(
            "SELECT transaction_id::text, min(json->>'tss_id'), min(json->>'client_id'), max(latest_revision), " .
            // gv_typ: der fachliche Typ, nicht 'Init' (min() wuerde 'Init' vor z. B. 'Privatentnahme' waehlen)
            "COALESCE(min(gv_typ) FILTER (WHERE gv_typ <> 'Init'), min(gv_typ)), min(tse_rnr), " .
            "min((json->>'time_start')::bigint) FROM vs_transaction " .
            "GROUP BY transaction_id " .
            "HAVING bool_and(COALESCE(json->>'state', state) = 'ACTIVE') AND min((json->>'time_start')::bigint) < $1 " .
            "ORDER BY 7, 1",
            [$grenze]
        );
        $liste = [];
        while ($row = $this->db->fetch_row()) {
            $liste[] = [
                'transaction_id' => (string)$row[0],
                'tss_id' => (string)$row[1],
                'client_id' => (string)$row[2],
                'revision' => (int)$row[3],
                'gv_typ' => (string)$row[4],
                'tse_rnr' => (string)$row[5],
                'start' => (int)$row[6],
            ];
        }
        $this->db->free_result();
        return $liste;
    }

    /** Anzahl je gv_typ und Zeitraum (fuer die Vorschau). */
    public static function zusammenfassung(array $liste): array
    {
        $z = [];
        foreach ($liste as $t) {
            $g = $t['gv_typ'];
            $z[$g] ??= ['anzahl' => 0, 'von' => $t['start'], 'bis' => $t['start']];
            $z[$g]['anzahl']++;
            $z[$g]['von'] = min($z[$g]['von'], $t['start']);
            $z[$g]['bis'] = max($z[$g]['bis'], $t['start']);
        }
        return $z;
    }

    /**
     * Nur lesen: fragt fuer jede offene Transaktion den Stand bei Fiskaly ab.
     * Rueckgabe ['stand' => [Fiskaly-state => [gv_typ => n]], 'fehler' => [transaction_id => Text]].
     */
    public function pruefen(?callable $fortschritt = null): array
    {
        $bericht = ['stand' => [], 'fehler' => []];
        foreach ($this->liste() as $t) {
            $stand = $this->fiskalyStand($t, $fehler);
            if ($stand === null) {
                $bericht['fehler'][$t['transaction_id']] = (string)$fehler;
                continue;
            }
            $bericht['stand'][$stand[2]->state][$t['gv_typ']] = ($bericht['stand'][$stand[2]->state][$t['gv_typ']] ?? 0) + 1;
            if ($fortschritt) $fortschritt("{$stand[2]->state}: {$t['transaction_id']} ({$t['gv_typ']}, " . date('d.m.Y', $t['start']) . ")");
        }
        return $bericht;
    }

    /**
     * Gleicht alle offenen Transaktionen mit Fiskaly ab: bei Fiskaly schon
     * abgeschlossene/abgebrochene werden ins Journal nachgezogen, wirklich
     * offene abgebrochen. Ein Fehler stoppt den Lauf nicht (der naechste
     * Lauf versucht es erneut).
     * Rueckgabe ['abgebrochen' => n, 'nachgezogen' => n, 'fehler' => [transaction_id => Text]].
     */
    public function abbrechen(?callable $fortschritt = null): array
    {
        $bericht = ['abgebrochen' => 0, 'nachgezogen' => 0, 'fehler' => []];
        $journal = new TransactionJournal($this->journalDb);
        foreach ($this->liste() as $t) {
            $stand = $this->fiskalyStand($t, $fehler);
            if ($stand === null) {
                $bericht['fehler'][$t['transaction_id']] = (string)$fehler;
                continue;
            }
            [$client, $token, $tx] = $stand;
            $wann = date('d.m.Y', $t['start']);
            if ($tx->state === 'FINISHED' || $tx->state === 'CANCELLED') {
                $gvTyp = $tx->state === 'FINISHED' ? $t['gv_typ'] : 'Abbruch';
                $journal->record($tx->id, $tx->rawJson, $tx->latestRevision, $gvTyp, $t['tse_rnr'], null, $tx->state);
                $bericht['nachgezogen']++;
                if ($fortschritt) $fortschritt("nachgezogen ({$tx->state}): {$t['transaction_id']} ({$t['gv_typ']}, $wann)");
                continue;
            }
            $abbruch = $client->cancel($token, $t['transaction_id'], $fehler, $tx->latestRevision + 1);
            if ($abbruch === null) {
                $bericht['fehler'][$t['transaction_id']] = (string)$fehler;
                continue;
            }
            $journal->record($abbruch->id, $abbruch->rawJson, $abbruch->latestRevision, 'Abbruch', $t['tse_rnr'], null, $abbruch->state ?: 'CANCELLED');
            $bericht['abgebrochen']++;
            if ($fortschritt) $fortschritt("abgebrochen: {$t['transaction_id']} ({$t['gv_typ']}, $wann)");
        }
        return $bericht;
    }

    /**
     * Kassenbuchungen (vs_kasseb) ohne Verweis auf ihren TSE-Beleg mit dem
     * signierten Beleg im Journal verknuepfen. Die fruehere Oberflaeche hat
     * den Verweis bei vielen Kassenbewegungen nicht gespeichert; die
     * DSFinV-K-Abschluesse finden die Belege aber nur ueber ihn. Verknuepft
     * wird nur, wenn Belegnummer (tse_rnr = kasseb_id), gv_typ und Betrag
     * uebereinstimmen und die Zuordnung in beide Richtungen eindeutig ist.
     * Ohne $ausfuehren nur zaehlen. Rueckgabe: Anzahl.
     */
    public function kassenbuchVerknuepfen(bool $ausfuehren = false): int
    {
        $eindeutig =
            "WITH kand AS (" .
            " SELECT k.kasseb_id, t.transaction_id FROM vs_kasseb k JOIN vs_transaction t" .
            "  ON t.tse_rnr = k.kasseb_id::text AND t.gv_typ = k.gv_typ AND t.json->>'state' = 'FINISHED'" .
            "  AND (t.json->'schema'->'standard_v1'->'receipt'->'amounts_per_payment_type'->0->>'amount')::numeric = k.betrag" .
            " WHERE k.transaction_id IS NULL" .
            "  AND NOT EXISTS (SELECT 1 FROM vs_kasseb k2 WHERE k2.transaction_id = t.transaction_id OR k2.transaction_id_storno = t.transaction_id)" .
            "), eind AS (" .
            " SELECT kasseb_id, min(transaction_id::text) AS tx FROM kand GROUP BY kasseb_id HAVING count(DISTINCT transaction_id) = 1" .
            "), paare AS (" .
            " SELECT e.kasseb_id, e.tx FROM eind e WHERE (SELECT count(*) FROM eind e2 WHERE e2.tx = e.tx) = 1" .
            ")";
        $sql = $ausfuehren
            ? $eindeutig . ", upd AS (UPDATE vs_kasseb k SET transaction_id = p.tx::uuid FROM paare p " .
              "WHERE k.kasseb_id = p.kasseb_id AND k.transaction_id IS NULL RETURNING 1) SELECT count(*) FROM upd"
            : $eindeutig . " SELECT count(*) FROM paare";
        $this->db->query_params($sql, []);
        $row = $this->db->fetch_row();
        $this->db->free_result();
        return (int)($row[0] ?? 0);
    }

    /** @var array<string, TseClient> */
    private array $clients = [];
    /** @var array<string, string> */
    private array $tokens = [];

    /** [TseClient, Token, Fiskaly-Stand] oder null + $fehler. */
    private function fiskalyStand(array $t, ?string &$fehler): ?array
    {
        $schluessel = $t['tss_id'] . '|' . $t['client_id'];
        try {
            $client = $this->clients[$schluessel] ??= ($this->clientFabrik)($t['tss_id'], $t['client_id']);
            $token = $this->tokens[$schluessel] ??= $client->token();
        } catch (TseException $e) {
            $fehler = $e->getMessage();
            return null;
        }
        $tx = $client->abfragen($token, $t['transaction_id'], $fehler);
        return $tx === null ? null : [$client, $token, $tx];
    }
}
