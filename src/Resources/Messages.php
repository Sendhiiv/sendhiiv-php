<?php

declare(strict_types=1);

namespace Sendhiiv\Resources;

use Sendhiiv\Sendhiiv;

final class Messages
{
    public function __construct(private readonly Sendhiiv $client)
    {
    }

    /**
     * Send a transactional email. Returns the 202 confirmation, whose
     * `data` holds one `msg_…` id per recipient. Throws SendhiivException.
     *
     * Pass an idempotency key to make a retry safe: if the request was
     * already accepted, you get the original response and nothing is sent again.
     *
     *   $sendhiiv->messages->send($message, idempotencyKey: "receipt-{$order->id}");
     *
     * @param array<string, mixed> $message to, subject, html, text, from, reply_to,
     *        template_key, variables, attachments, send_mode, batch_size, batch_interval_minutes
     * @return array<string, mixed>
     */
    public function send(array $message, ?string $idempotencyKey = null): array
    {
        return $this->client->request(
            'POST',
            '/messages',
            $message,
            headers: $idempotencyKey !== null ? ['Idempotency-Key' => $idempotencyKey] : [],
        );
    }

    /**
     * Current status of one message, by the id returned when it was sent.
     *
     * @return array<string, mixed>
     */
    public function get(string $id): array
    {
        return $this->client->request('GET', '/messages/' . rawurlencode($id), retrySafe: true);
    }
}
