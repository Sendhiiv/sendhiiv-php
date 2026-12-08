<?php

declare(strict_types=1);

namespace Sendhiiv\Resources;

use Sendhiiv\Sendhiiv;

final class Sms
{
    public function __construct(private readonly Sendhiiv $client)
    {
    }

    /**
     * Send one SMS to 1–1,000 numbers. Numbers that can't be used come back
     * in `data.rejected`, uncharged.
     *
     *   $sendhiiv->sms->send(['to' => '08031234567', 'message' => 'Your order has shipped.']);
     *
     * Every send carries an idempotency key (one is generated if you don't
     * pass one), so a timeout or server error is retried without texting, or
     * charging, anyone twice.
     *
     * @param array<string, mixed> $message to, message, type, from, reference, metadata
     * @return array<string, mixed>
     */
    public function send(array $message, ?string $idempotencyKey = null): array
    {
        return $this->client->request(
            'POST',
            '/sms/messages',
            $message,
            headers: ['Idempotency-Key' => $idempotencyKey ?? Sendhiiv::generatedKey()],
            retrySafe: true,
        );
    }

    /** @return array<string, mixed> One SMS by its `sms_…` id. */
    public function get(string $id): array
    {
        return $this->client->request('GET', '/sms/messages/' . rawurlencode($id), retrySafe: true);
    }

    /**
     * One page of SMS, newest first. Filter by status, reference, batch_id,
     * to, created_after, created_before; page with cursor.
     *
     * @param array<string, scalar|null> $params
     * @return array<string, mixed>
     */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/sms/messages', query: $params, retrySafe: true);
    }

    /**
     * Every SMS matching the filters, fetching pages as you go.
     *
     *   foreach ($sendhiiv->sms->listAll(['status' => 'failed']) as $sms) { … }
     *
     * @param array<string, scalar|null> $params
     * @return \Generator<int, array<string, mixed>>
     */
    public function listAll(array $params = []): \Generator
    {
        for (;;) {
            $page = $this->list($params);
            foreach ($page['data'] ?? [] as $item) {
                yield $item;
            }
            if (empty($page['has_more']) || empty($page['next_cursor'])) {
                return;
            }
            $params['cursor'] = $page['next_cursor'];
        }
    }

    /** @return array<string, mixed> Balance, price per page, and today's limit. */
    public function balance(): array
    {
        return $this->client->request('GET', '/sms/balance', retrySafe: true);
    }
}
