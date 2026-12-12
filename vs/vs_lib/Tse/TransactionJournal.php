<?php
namespace Vetsoft\Tse;

/**
 * Lokales Journal der TSE-Belege (Tabelle vs_transaction).
 *
 * Die Bezugsspalten ref_typ/ref_id/behandlung_id/state kommen mit
 * vs/tools/sql/2026-11-20_vs_transaction_bezug.sql. Fehlen sie (Code schon
 * aktualisiert, Migration auf der Datenbank noch nicht eingespielt), schreibt das
 * Journal wie bisher nur die alten Spalten - die Kasse darf daran nicht
 * scheitern.
 */
final class TransactionJournal
{
    private static ?bool $bezugsSpalten = null;

    public function __construct(private readonly object $db)
    {
    }

    public function record(
        string $transactionId,
        string $rawJson,
        int $latestRevision,
        string $gvTyp,
        string $tseRnr,
        ?Reference $ref = null,
        ?string $state = null,
    ): void {
        if ($this->hatBezugsSpalten()) {
            $this->db->query_params(
                "INSERT INTO vs_transaction (transaction_id, json, latest_revision, gv_typ, tse_rnr, ref_typ, ref_id, behandlung_id, state) " .
                "VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9)",
                [$transactionId, $rawJson, $latestRevision, $gvTyp, $tseRnr, $ref?->typ, $ref?->id, $ref?->behandlungId, $state]
            );
        } else {
            $this->db->query_params(
                "INSERT INTO vs_transaction (transaction_id, json, latest_revision, gv_typ, tse_rnr) VALUES ($1,$2,$3,$4,$5)",
                [$transactionId, $rawJson, $latestRevision, $gvTyp, $tseRnr]
            );
        }
        $this->db->free_result();
    }

    private function hatBezugsSpalten(): bool
    {
        if (self::$bezugsSpalten === null) {
            $this->db->query(
                "SELECT count(*) FROM information_schema.columns WHERE table_name = 'vs_transaction' " .
                "AND column_name IN ('ref_typ','ref_id','behandlung_id','state') AND table_schema = ANY (current_schemas(false))"
            );
            $row = $this->db->fetch_row();
            $this->db->free_result();
            self::$bezugsSpalten = ((int)($row[0] ?? 0)) === 4;
        }
        return self::$bezugsSpalten;
    }
}
