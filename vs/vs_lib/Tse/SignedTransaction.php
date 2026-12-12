<?php
namespace Vetsoft\Tse;

/** Von Fiskaly bestaetigter Transaktionsstand (Start oder Abschluss). */
final class SignedTransaction
{
    public function __construct(
        public readonly string $id,
        public readonly int $latestRevision,
        public readonly string $state,
        public readonly string $rawJson,
    ) {
    }

    /** Baut aus der Fiskaly-Antwort; null, wenn sie keine Transaktion enthaelt. */
    public static function fromResponse(HttpResponse $response, int $defaultRevision): ?self
    {
        $data = $response->ok() ? $response->json() : null;
        if ($data === null || empty($data['_id'])) {
            return null;
        }
        return new self(
            (string)$data['_id'],
            (int)($data['latest_revision'] ?? $defaultRevision),
            (string)($data['state'] ?? ''),
            (string)$response->body,
        );
    }
}
