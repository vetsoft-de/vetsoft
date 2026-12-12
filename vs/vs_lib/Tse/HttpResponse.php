<?php
namespace Vetsoft\Tse;

/** Antwort eines HTTP-Aufrufs. code 0 = keine Antwort (Netzfehler/Timeout). */
final class HttpResponse
{
    public function __construct(
        public readonly int $code,
        public readonly ?string $body,
        public readonly ?string $netzFehler = null,
    ) {
    }

    public function ok(): bool
    {
        return $this->code === 200;
    }

    public function json(): ?array
    {
        $data = json_decode((string)$this->body, true);
        return is_array($data) ? $data : null;
    }

    /** Lesbarer Fehlertext, auch wenn die Antwort kein JSON ist (z. B. Proxy-Fehlerseite). */
    public function fehlertext(): string
    {
        if ($this->netzFehler !== null) {
            return $this->netzFehler;
        }
        $data = $this->json();
        $error = $data['error'] ?? '';
        $message = $data !== null ? ($data['message'] ?? '') : substr(trim(strip_tags((string)$this->body)), 0, 200);
        return 'Unexpected HTTP code: ' . $this->code . ' error: ' . $error . ' message: ' . $message;
    }
}
