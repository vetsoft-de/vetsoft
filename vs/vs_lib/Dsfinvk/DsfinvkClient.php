<?php
namespace Vetsoft\Dsfinvk;

use Vetsoft\Tse\HttpClient;
use Vetsoft\Tse\HttpResponse;
use Vetsoft\Tse\Uuid;

/**
 * Fiskaly DSFinV-K API (https://dsfinvk.fiskaly.com/api/v1) - eigene
 * Produktlinie neben der TSE-Middleware: eigener Auth-Call, dieselben
 * FISKALY_API_KEY/_SECRET. Empirisch verifizierte Eigenheiten (2026-07-23):
 * Pfade mit Unterstrichen, cash_point_closing per PUT mit selbst vergebener
 * UUID (POST liefert 404), Loeschen setzt nur state=DELETED, Export per PUT
 * /exports/{uuid} mit business_date_start/_end.
 *
 * Rueckgaben wie bisher die dsfinvk_*-Funktionen: [Wert, Fehlertext|null].
 * TSE Phase 4 (vorher vs_lib/dsfinvk_lib.php).
 */
final class DsfinvkClient
{
    public const API_URL = 'https://dsfinvk.fiskaly.com/api/v1';

    /** @var callable */
    private $schlafen;

    public function __construct(
        private readonly HttpClient $http,
        private readonly HttpClient $download,
        private readonly string $clientId,
        private readonly string $apiKey,
        private readonly string $apiSecret,
        private readonly string $apiUrl = self::API_URL,
        ?callable $schlafen = null,
    ) {
        $this->schlafen = $schlafen ?? 'sleep';
    }

    public static function standard(): self
    {
        return new self(
            new DsfinvkCurl(20, true),
            new DsfinvkCurl(60, false),
            defined('client_id') ? (string)constant('client_id') : '',
            (string)getenv('FISKALY_API_KEY'),
            (string)getenv('FISKALY_API_SECRET'),
        );
    }

    public function clientId(): string
    {
        return $this->clientId;
    }

    /** Ein Aufruf: [HTTP-Code, JSON als Array|null, Rohantwort bzw. curl-Fehler]. */
    public function call(string $method, string $path, ?string $token, ?array $body = null): array
    {
        $r = $this->http->request($method, $this->apiUrl . $path, $body !== null ? json_encode($body) : null, $token);
        return self::zerlegen($r);
    }

    /** @return array{0: ?string, 1: ?string} [Token, Fehler] */
    public function token(): array
    {
        if ($this->apiKey === '' || $this->apiSecret === '') {
            return [null, 'FISKALY_API_KEY/FISKALY_API_SECRET nicht gesetzt'];
        }
        [$code, $data, $raw] = $this->call('POST', '/auth', null, [
            'api_key' => $this->apiKey,
            'api_secret' => $this->apiSecret,
        ]);
        if ($code !== 200 || empty($data['access_token'])) {
            return [null, 'DSFinV-K-Authentifizierung fehlgeschlagen: ' . $raw];
        }
        return [$data['access_token'], null];
    }

    /** Reicht einen fertigen Abschluss ein; [closing_id, Fehler]. */
    public function cashPointClosingEinreichen(string $token, array $payload): array
    {
        $closingId = Uuid::v4();
        [$code, $data, $raw] = $this->call('PUT', '/cash_point_closings/' . $closingId, $token, $payload);
        if ($code !== 200 && $code !== 201) {
            return [null, 'DSFinV-K-Einreichung fehlgeschlagen (HTTP ' . $code . '): ' . $raw];
        }
        return [$data['closing_id'] ?? $closingId, null];
    }

    /**
     * Stammt der Abschluss von der frueheren Klassik-Oberflaeche? Die hat
     * zwischen 09/2021 und 08/2026 vollstaendige Abschluesse mit
     * Einzelaufzeichnungen eingereicht, erkennbar an metadata {"a":"b"};
     * ClosingBuilder setzt keine metadata. [ja/nein, Fehler].
     */
    public function istAltAbschluss(string $token, string $closingId): array
    {
        [$code, $data, $raw] = $this->call('GET', '/cash_point_closings/' . $closingId, $token);
        if ($code !== 200) {
            return [false, 'DSFinV-K-Abfrage fehlgeschlagen (HTTP ' . $code . '): ' . $raw];
        }
        if (($data['client_id'] ?? '') !== $this->clientId || $this->clientId === ''
            || ($data['closing_id'] ?? '') !== $closingId) {
            return [false, 'Abschluss oder Kassen-Client stimmt nicht überein. Kein Löschen möglich.'];
        }
        return [($data['metadata']['a'] ?? null) === 'b', null];
    }

    /**
     * Markiert einen Abschluss als geloescht (Fiskaly behaelt die Werte).
     * Korrektur-Strategie: niemals editieren, immer loeschen + neu einreichen.
     */
    public function cashPointClosingLoeschen(string $token, string $closingId): ?string
    {
        [$code, , $raw] = $this->call('DELETE', '/cash_point_closings/' . $closingId, $token);
        if ($code !== 200 && $code !== 204) {
            return 'DSFinV-K-Loeschen fehlgeschlagen (HTTP ' . $code . '): ' . $raw;
        }
        return null;
    }

    /**
     * Loest einen Export nach Geschaeftsdatum aus ('Y-m-d');
     * [export_id, state, Fehler].
     */
    public function exportAusloesen(string $token, string $vonDatum, string $bisDatum, string $format = 'zip'): array
    {
        $exportId = Uuid::v4();
        [$code, $data, $raw] = $this->call('PUT', '/exports/' . $exportId, $token, [
            'client_id' => $this->clientId,
            'format' => $format,
            'business_date_start' => $vonDatum,
            'business_date_end' => $bisDatum,
        ]);
        if ($code === 404 && ($data['code'] ?? null) === 'E_CASH_POINT_CLOSING_NOT_FOUND') {
            return [null, null, 'Für diesen Zeitraum liegen keine DSFinV-K-Abschlüsse vor.'];
        }
        if ($code !== 200 && $code !== 201) {
            return [null, null, 'DSFinV-K-Export fehlgeschlagen (HTTP ' . $code . '): ' . $raw];
        }
        return [$data['_id'] ?? $exportId, $data['state'] ?? 'PENDING', null];
    }

    /**
     * Wie exportAusloesen(), mit kurzem Retry: ein soeben eingereichter
     * Abschluss ist bei Fiskaly erst nach einem Moment auffindbar.
     */
    public function exportAusloesenMitRetry(string $token, string $vonDatum, string $bisDatum, string $format = 'zip', int $versuche = 4): array
    {
        $fehler = null;
        for ($i = 0; $i < $versuche; $i++) {
            [$exportId, $state, $fehler] = $this->exportAusloesen($token, $vonDatum, $bisDatum, $format);
            if (!$fehler) return [$exportId, $state, null];
            ($this->schlafen)(2);
        }
        return [null, null, $fehler];
    }

    /** [state, Fehler] - Fiskaly ist die Quelle der Wahrheit. */
    public function exportStatus(string $token, string $exportId): array
    {
        [$code, $data, $raw] = $this->call('GET', '/exports/' . $exportId, $token);
        if ($code !== 200) {
            return [null, 'Status-Abfrage fehlgeschlagen (HTTP ' . $code . '): ' . $raw];
        }
        return [$data['state'] ?? null, null];
    }

    /** Fertige Export-Datei (Rohbytes); [Inhalt, Fehler]. */
    public function exportHerunterladen(string $token, string $exportId): array
    {
        $r = $this->download->request('GET', $this->apiUrl . '/exports/' . $exportId . '/download', null, $token);
        if ($r->code !== 200 || $r->body === null) {
            return [null, 'Download fehlgeschlagen (HTTP ' . $r->code . ')'];
        }
        return [$r->body, null];
    }

    private static function zerlegen(HttpResponse $r): array
    {
        if ($r->body === null) {
            return [0, null, (string)$r->netzFehler];
        }
        return [$r->code, json_decode($r->body, true), $r->body];
    }
}
