<?php
namespace Vetsoft\Dsfinvk;

use Vetsoft\Tse\HttpClient;
use Vetsoft\Tse\HttpResponse;

/**
 * cURL-Zugriff auf die Fiskaly-DSFinV-K-API - bewusst wie bisher
 * dsfinvk_call(): ein Versuch (Einreichung und Export sind nicht
 * idempotent), fester Gesamt-Timeout, bei Netzfehler HttpResponse(0) mit
 * dem rohen curl-Fehlertext in netzFehler.
 */
final class DsfinvkCurl implements HttpClient
{
    public function __construct(
        private readonly int $timeout = 20,
        private readonly bool $json = true,
    ) {
    }

    public function request(string $method, string $url, ?string $body, ?string $token = null): HttpResponse
    {
        $curl = curl_init();
        $header = $this->json ? ['Content-Type: application/json'] : [];
        if ($token !== null) {
            $header[] = 'Authorization: Bearer ' . $token;
        }
        $opts = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $header,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($curl, $opts);
        $response = curl_exec($curl);
        if ($response === false) {
            return new HttpResponse(0, null, curl_error($curl));
        }
        return new HttpResponse((int)curl_getinfo($curl, CURLINFO_HTTP_CODE), $response);
    }
}
