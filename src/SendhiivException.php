<?php

declare(strict_types=1);

namespace Sendhiiv;

/**
 * Thrown for any failed request.
 *
 *   try {
 *       $sendhiiv->messages->send([...]);
 *   } catch (SendhiivException $e) {
 *       $e->status;      // 401, 413, 429… or 0 for a network error/timeout
 *       $e->errorCode;   // "CONTENT_COMPLIANCE_BLOCKED", "QUOTA_EXCEEDED"… or null
 *       $e->body;        // the full JSON body, when there was one
 *       $e->compliance;  // the reasons, when content was blocked
 *   }
 */
class SendhiivException extends \RuntimeException
{
    /**
     * @param array<string, mixed>|null $body
     */
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly ?string $errorCode = null,
        public readonly ?array $body = null,
    ) {
        parent::__construct($message, $status);
    }

    /** @return array{score?: int, severity?: string, reasons?: list<string>}|null */
    public function compliance(): ?array
    {
        $c = $this->body['compliance'] ?? null;
        return is_array($c) ? $c : null;
    }

    public function __get(string $name): mixed
    {
        return $name === 'compliance' ? $this->compliance() : null;
    }
}
