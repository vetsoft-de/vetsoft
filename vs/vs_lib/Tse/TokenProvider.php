<?php
namespace Vetsoft\Tse;

/** Holt den Fiskaly-Access-Token und merkt ihn sich fuer die Dauer des Requests. */
final class TokenProvider
{
    private ?string $token = null;

    public function __construct(
        private readonly TseConfig $config,
        private readonly HttpClient $http,
    ) {
    }

    /** @throws TseException */
    public function get(): string
    {
        if ($this->token !== null) {
            return $this->token;
        }
        $response = $this->http->request('POST', $this->config->apiUrl . '/auth', json_encode([
            'api_key' => $this->config->apiKey,
            'api_secret' => $this->config->apiSecret,
        ]));
        $token = $response->ok() ? ($response->json()['access_token'] ?? null) : null;
        if (!is_string($token) || $token === '') {
            throw new TseException('Fiskaly-Authentifizierung fehlgeschlagen: ' . $response->fehlertext());
        }
        return $this->token = $token;
    }
}
