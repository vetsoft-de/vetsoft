<?php
namespace Vetsoft\Tse;

/**
 * Zugangsdaten und Kennungen der TSE.
 * tss_id/client_id kommen aus vs_config (Konstanten tse_id/client_id aus
 * config.inc.php), API-Key/-Secret aus der Umgebung (FISKALY_API_KEY/_SECRET).
 */
final class TseConfig
{
    public const API_URL = 'https://kassensichv-middleware.fiskaly.com/api/v2';

    public function __construct(
        public readonly string $tssId,
        public readonly string $clientId,
        public readonly string $apiKey,
        public readonly string $apiSecret,
        public readonly string $apiUrl = self::API_URL,
    ) {
    }

    public static function fromEnvironment(): self
    {
        return new self(
            defined('tse_id') ? (string)constant('tse_id') : '',
            defined('client_id') ? (string)constant('client_id') : '',
            (string)getenv('FISKALY_API_KEY'),
            (string)getenv('FISKALY_API_SECRET'),
        );
    }

    /** Ohne TSS/Client laeuft die Kasse ohne TSE (frische Installation). */
    public function aktiv(): bool
    {
        return $this->tssId !== '' && $this->clientId !== '';
    }

    /** Ohne $revision: URL zum Abfragen (GET) des aktuellen Stands. */
    public function transactionUrl(string $txId, ?int $revision = null): string
    {
        $url = $this->apiUrl . '/tss/' . $this->tssId . '/tx/' . $txId;
        return $revision === null ? $url : $url . '?tx_revision=' . $revision;
    }
}
