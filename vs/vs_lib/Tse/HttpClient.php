<?php
namespace Vetsoft\Tse;

/** Austauschbar, damit Tests ohne echte Fiskaly-Verbindung laufen (FakeHttpClient). */
interface HttpClient
{
    public function request(string $method, string $url, ?string $body, ?string $token = null): HttpResponse;
}
