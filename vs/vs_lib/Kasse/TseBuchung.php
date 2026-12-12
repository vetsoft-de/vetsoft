<?php
namespace Vetsoft\Kasse;

use Vetsoft\Tse\Receipt;
use Vetsoft\Tse\Reference;
use Vetsoft\Tse\TransactionJournal;
use Vetsoft\Tse\TseClient;
use Vetsoft\Tse\TseException;
use Vetsoft\Tse\TseRegeln;

/**
 * Signiert Belege und fuehrt das Journal - gemeinsamer Baustein der
 * Kassen-Services (bis Phase 4 die tse_*-Funktionen in tse_lib.php,
 * Verhalten, Rueckgabewerte und Fehlertexte unveraendert).
 *
 * $db ist die Geschaeftsverbindung (Lesen aus dem Journal), $journalDb die
 * eigene Verbindung fuer das Schreiben ins Journal (Befund B1, siehe
 * tse_journal_db()). Rueckgaben wie bisher als Array
 * ['transaction_id' => ?string, 'error' => ?string].
 */
final class TseBuchung
{
    /** @var array<string, bool> */
    private static array $spalten = [];

    private readonly object $journalDb;

    public function __construct(
        private readonly object $db,
        private readonly TseClient $client,
        private readonly TseRegeln $regeln,
        ?object $journalDb = null,
    ) {
        $this->journalDb = $journalDb ?? $db;
    }

    public function regeln(): TseRegeln
    {
        return $this->regeln;
    }

    /** Ohne konfigurierte TSE (vs_config.tse_id/client_id leer) wird nicht signiert. */
    public function aktiv(): bool
    {
        return $this->client->config()->aktiv();
    }

    /** Access-Token oder null (Fehler steht im PHP-Error-Log). */
    public function token(): ?string
    {
        try {
            return $this->client->token();
        } catch (TseException $e) {
            error_log($e->getMessage());
            return null;
        }
    }

    /** Zahlweise -> Fiskaly-Zahlart (ab dem TSE-Stichtag Karte unbar, Befund B3). */
    public function zahlart(string $zahlweise, ?string $tag = null): string
    {
        return $this->regeln->zahlart($zahlweise, $tag)->value;
    }

    /** Request-Body fuer den Abschluss einer Transaktion. */
    public function body(Receipt $receipt, ?array $metadata = null, string $state = 'FINISHED'): array
    {
        return TseClient::finishBody($this->client->config()->clientId, $receipt, $metadata, $state);
    }

    /** Startet eine TSE-Transaktion (Revision 1, ACTIVE) und vermerkt sie als 'Init'. */
    public function start(string $tseRnr, string $token, ?Reference $ref = null): array
    {
        $tx = $this->client->start($token, $fehler);
        if ($tx === null) {
            return ['tx_id' => null, 'error' => 'TSE-Init fehlgeschlagen: ' . $fehler];
        }
        $this->record($tx->id, $tx->rawJson, $tx->latestRevision, 'Init', $tseRnr, $ref, $tx->state ?: 'ACTIVE');
        return ['tx_id' => $tx->id, 'error' => null];
    }

    /** Schliesst eine Transaktion mit vollem Beleg-Body ab; bei Fehler Abbruch (B2). */
    public function finish(string $tseRnr, string $gvTyp, string $txId, string $token, array $body, ?Reference $ref = null): array
    {
        $tx = $this->client->finishRaw($token, $txId, $body, $fehler);
        if ($tx === null) {
            $this->abbrechen($tseRnr, $txId, $token, $ref);
            return ['transaction_id' => null, 'error' => 'TSE-Transaktion (' . $gvTyp . ') fehlgeschlagen: ' . $fehler];
        }
        $this->record($tx->id, $tx->rawJson, $tx->latestRevision, $gvTyp, $tseRnr, $ref, $tx->state ?: 'FINISHED');
        return ['transaction_id' => $tx->id, 'error' => null];
    }

    /**
     * Bricht eine gestartete Transaktion bei Fiskaly ab (sonst bleibt sie
     * dauerhaft ACTIVE in der TSS) und vermerkt das als 'Abbruch'.
     */
    public function abbrechen(string $tseRnr, string $txId, string $token, ?Reference $ref = null): void
    {
        $tx = $this->client->cancel($token, $txId, $fehler);
        if ($tx === null) {
            error_log("TSE-Abbruch von $txId fehlgeschlagen: $fehler");
            return;
        }
        $this->record($tx->id, $tx->rawJson, $tx->latestRevision, 'Abbruch', $tseRnr, $ref, $tx->state ?: 'CANCELLED');
    }

    /** Signiert einen Beleg (start + finish). */
    public function signieren(string $tseRnr, string $gvTyp, Receipt $receipt, ?array $metadata, string $token, ?Reference $ref = null): array
    {
        $start = $this->start($tseRnr, $token, $ref);
        if ($start['error']) return ['transaction_id' => null, 'error' => $start['error']];
        return $this->finish($tseRnr, $gvTyp, $start['tx_id'], $token, $this->body($receipt, $metadata), $ref);
    }

    /** Wie signieren(), holt aber selbst das Token (null-Token = Fehlertext wie bisher). */
    public function signierenMitToken(?string &$token, string $tseRnr, string $gvTyp, Receipt $receipt, ?array $metadata, ?Reference $ref = null): array
    {
        $token ??= $this->token();
        if ($token === null) {
            return ['transaction_id' => null, 'error' => 'TSE-Authentifizierung fehlgeschlagen'];
        }
        return $this->signieren($tseRnr, $gvTyp, $receipt, $metadata, $token, $ref);
    }

    /**
     * Zahlart, mit der ein bereits signierter Beleg gebucht wurde (aus dem
     * Journal) - fuer Storno und Zahlart-Korrektur. null, wenn unbekannt.
     */
    public function signierteZahlart(?string $transactionId): ?string
    {
        if (!$transactionId) return null;
        $this->db->query_params(
            "SELECT json->'schema'->'standard_v1'->'receipt'->'amounts_per_payment_type'->0->>'payment_type' FROM vs_transaction WHERE transaction_id = $1 ORDER BY id DESC LIMIT 1",
            [$transactionId]
        );
        $row = $this->db->fetch_row();
        $this->db->free_result();
        return in_array($row[0] ?? null, ['CASH', 'NON_CASH'], true) ? $row[0] : null;
    }

    /**
     * Storno-Gegenbeleg zu einem signierten Beleg (Befund T6): derselbe
     * Beleg mit umgekehrten Vorzeichen, gleiche USt-Saetze und Zahlarten,
     * gleicher gv_typ, Verweis auf das Original in den Metadaten. Ohne
     * Original gibt es nichts zu spiegeln.
     */
    public function gegenbuchung(string $tseRnr, ?string $origTransactionId, string $gvTyp, string $token, ?Reference $ref = null): array
    {
        if (!$origTransactionId) {
            return ['transaction_id' => null, 'error' => null];
        }
        $this->db->query_params(
            "SELECT json::text, gv_typ FROM vs_transaction WHERE transaction_id = $1 AND gv_typ NOT IN ('Init','Abbruch') ORDER BY id DESC LIMIT 1",
            [$origTransactionId]
        );
        $row = $this->db->fetch_row();
        $this->db->free_result();
        $data = $row ? json_decode((string)$row[0], true) : null;
        $schema = $data['schema']['standard_v1']['receipt'] ?? null;
        if (!is_array($schema)) {
            return ['transaction_id' => null, 'error' => 'TSE-Storno: Originalbeleg ' . $origTransactionId . ' nicht im Journal'];
        }
        // gv_typ des Originalbelegs (nicht die vs_bezahlt-Markierung: die
        // erste Teilzahlung ist dort als 'Forderungsentstehung' markiert, ihr
        // Beleg ist aber die Aufloesung).
        $gvTyp = $row[1] ?: $gvTyp;
        $meta = ['Storno' => (string)$origTransactionId];
        foreach (['Basistransaktion', 'versteuerung'] as $k) {
            if (isset($data['metadata'][$k])) $meta[$k] = (string)$data['metadata'][$k];
        }
        return $this->signieren($tseRnr, $gvTyp, Receipt::fromSchema($schema)->negated(), $meta, $token, $ref);
    }

    /**
     * Ist eine Spalte vorhanden? Neue Spalten werden erst benutzt, wenn die
     * Migration auf der jeweiligen Datenbank eingespielt ist.
     */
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

    private function record(string $transactionId, string $rawJson, int $latestRevision, string $gvTyp, string $tseRnr, ?Reference $ref, ?string $state): void
    {
        (new TransactionJournal($this->journalDb))->record($transactionId, $rawJson, $latestRevision, $gvTyp, $tseRnr, $ref, $state);
    }
}
