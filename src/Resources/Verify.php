<?php

declare(strict_types=1);

namespace Sendhiiv\Resources;

use Sendhiiv\Sendhiiv;

final class Verify
{
    public function __construct(private readonly Sendhiiv $client)
    {
    }

    /**
     * Text a one-time code. Sendhiiv creates, expires and checks it.
     *
     *   $v = $sendhiiv->verify->send(['to' => '08031234567', 'app_name' => 'Acme']);
     *   // keep $v['data']['id'], or check by number later
     *
     * Always carries an idempotency key, so a retry never sends a second code.
     *
     * @param array<string, mixed> $params to, app_name, code_length, expires_in_minutes, message
     * @return array<string, mixed>
     */
    public function send(array $params, ?string $idempotencyKey = null): array
    {
        return $this->client->request(
            'POST',
            '/verify',
            $params,
            headers: ['Idempotency-Key' => $idempotencyKey ?? Sendhiiv::generatedKey()],
            retrySafe: true,
        );
    }

    /**
     * Is this the code the user typed? Pass `id` from send(), or `to`.
     * `data.valid` is true only the first time the right code is given.
     *
     * Never retried automatically: a retry would use up one of the user's attempts.
     *
     * @param array{id?: string, to?: string, code: string} $params
     * @return array<string, mixed>
     */
    public function check(array $params): array
    {
        return $this->client->request('POST', '/verify/check', $params);
    }

    /** @return array<string, mixed> */
    public function get(string $id): array
    {
        return $this->client->request('GET', '/verify/' . rawurlencode($id), retrySafe: true);
    }

    /** @return array<string, mixed> Stop a pending code from being used. */
    public function cancel(string $id): array
    {
        return $this->client->request('POST', '/verify/' . rawurlencode($id) . '/cancel', retrySafe: true);
    }
}
