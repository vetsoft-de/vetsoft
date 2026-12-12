<?php
namespace Vetsoft\Tse;

/**
 * Signiert Belege bei Fiskaly (SIGN DE v2): start() legt die Transaktion an
 * (Revision 1, ACTIVE), finish() schliesst sie mit dem Beleg ab (Revision 2,
 * FINISHED), cancel() bricht eine gestartete Transaktion ab.
 * Kennt keine Datenbank - das Journal fuehrt der Aufrufer.
 */
final class TseClient
{
    public function __construct(
        private readonly TseConfig $config,
        private readonly HttpClient $http,
        private ?TokenProvider $tokens = null,
    ) {
        $this->tokens ??= new TokenProvider($config, $http);
    }

    public static function standard(): self
    {
        return new self(TseConfig::fromEnvironment(), new CurlHttpClient());
    }

    public function config(): TseConfig
    {
        return $this->config;
    }

    /** @throws TseException */
    public function token(): string
    {
        return $this->tokens->get();
    }

    /**
     * Startet eine Transaktion. Rueckgabe null + $fehler, wenn Fiskaly keine
     * Transaktion bestaetigt (Fehlertext wie bisher die rohe Antwort).
     */
    public function start(string $token, ?string &$fehler = null): ?SignedTransaction
    {
        $response = $this->http->request(
            'PUT',
            $this->config->transactionUrl(Uuid::v4(), 1),
            json_encode(['state' => 'ACTIVE', 'client_id' => $this->config->clientId]),
            $token
        );
        $tx = SignedTransaction::fromResponse($response, 1);
        $fehler = $tx ? null : ($response->ok() ? (string)$response->body : $response->fehlertext());
        return $tx;
    }

    /** Schliesst eine gestartete Transaktion mit dem Beleg ab. */
    public function finish(string $token, string $txId, Receipt $receipt, ?array $metadata = null, ?string &$fehler = null): ?SignedTransaction
    {
        return $this->finishRaw($token, $txId, self::finishBody($this->config->clientId, $receipt, $metadata), $fehler);
    }

    /** Wie finish(), aber mit fertigem Request-Body (fuer die tse_lib-Funktionen). */
    public function finishRaw(string $token, string $txId, array $body, ?string &$fehler = null): ?SignedTransaction
    {
        $response = $this->http->request('PUT', $this->config->transactionUrl($txId, 2), json_encode($body), $token);
        $tx = SignedTransaction::fromResponse($response, 2);
        $fehler = $tx ? null : ($response->ok() ? (string)$response->body : $response->fehlertext());
        return $tx;
    }

    /**
     * Bricht eine gestartete, noch nicht abgeschlossene Transaktion ab (Befund
     * B2). $revision = naechste Revision (Standard 2: direkt nach dem Start).
     * Fiskaly verlangt auch beim Abbruch einen Beleginhalt (ohne: HTTP 409
     * "schema.raw.process_type must be defined", in der Sandbox geprueft):
     * leerer Beleg vom Typ ABORT = DSFinV-K "Belegabbruch".
     */
    public function cancel(string $token, string $txId, ?string &$fehler = null, int $revision = 2): ?SignedTransaction
    {
        $response = $this->http->request('PUT', $this->config->transactionUrl($txId, $revision), json_encode([
            'state' => 'CANCELLED',
            'client_id' => $this->config->clientId,
            'schema' => ['standard_v1' => ['receipt' => (new Receipt([], [], 'ABORT'))->toSchema()]],
        ]), $token);
        $tx = SignedTransaction::fromResponse($response, $revision);
        $fehler = $tx ? null : $response->fehlertext();
        return $tx;
    }

    /**
     * Fragt den aktuellen Stand einer Transaktion bei Fiskaly ab (nur lesen).
     * Liefert die vollstaendige Antwort inkl. Beleg (schema) und Signatur, im
     * selben Format wie start()/finish() - kann so ins Journal.
     */
    public function abfragen(string $token, string $txId, ?string &$fehler = null): ?SignedTransaction
    {
        $response = $this->http->request('GET', $this->config->transactionUrl($txId), null, $token);
        $tx = SignedTransaction::fromResponse($response, 0);
        $fehler = $tx ? null : $response->fehlertext();
        return $tx;
    }

    /** Request-Body fuer den Abschluss - Feldreihenfolge wie im bisherigen Code. */
    public static function finishBody(string $clientId, Receipt $receipt, ?array $metadata = null, string $state = 'FINISHED'): array
    {
        $body = [
            'state' => $state,
            'client_id' => $clientId,
            'schema' => ['standard_v1' => ['receipt' => $receipt->toSchema()]],
        ];
        if ($metadata !== null) {
            $body['metadata'] = $metadata;
        }
        return $body;
    }
}
