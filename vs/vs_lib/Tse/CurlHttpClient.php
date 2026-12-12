<?php
namespace Vetsoft\Tse;

/**
 * cURL-Zugriff auf Fiskaly mit Timeouts und Wiederholung bei Netzfehler,
 * Timeout, HTTP 429 und 5xx. Die Wiederholung ist sicher, weil alle
 * Fiskaly-Aufrufe der Kasse idempotent sind: /auth liefert nur einen Token,
 * PUT /tss/{tss}/tx/{tx}?tx_revision=n mit gleicher tx_id und Revision
 * liefert denselben Beleg erneut (in der Sandbox geprueft: gleiche Nummer,
 * gleicher Signaturzaehler).
 */
final class CurlHttpClient implements HttpClient
{
    public function __construct(
        private readonly int $connectTimeout = 5,
        private readonly int $timeout = 20,
        private readonly int $versuche = 3,
    ) {
    }

    public function request(string $method, string $url, ?string $body, ?string $token = null): HttpResponse
    {
        $header = ['Content-Type: application/json'];
        if ($token !== null) {
            $header[] = 'Authorization: Bearer ' . $token;
        }
        $antwort = new HttpResponse(0, null, 'Kein Versuch');
        for ($versuch = 1; $versuch <= $this->versuche; $versuch++) {
            $curl = curl_init();
            curl_setopt_array($curl, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => $header,
            ]);
            $raw = curl_exec($curl);
            $antwort = $raw === false
                ? new HttpResponse(0, null, 'Keine Verbindung zu Fiskaly: ' . curl_error($curl))
                : new HttpResponse((int)curl_getinfo($curl, CURLINFO_HTTP_CODE), $raw);
            $nochmal = $antwort->code === 0 || $antwort->code === 429 || $antwort->code >= 500;
            if (!$nochmal || $versuch === $this->versuche) {
                break;
            }
            error_log("Fiskaly $method $url: Versuch $versuch fehlgeschlagen (HTTP {$antwort->code}), wiederhole");
            sleep($versuch);
        }
        return $antwort;
    }
}
