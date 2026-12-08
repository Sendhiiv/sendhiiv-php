<?php

declare(strict_types=1);

namespace Sendhiiv\Resources;

use Sendhiiv\Sendhiiv;

final class Suppressions
{
    public function __construct(private readonly Sendhiiv $client)
    {
    }

    /**
     * @param array<string, scalar|null> $params limit, reason, …
     * @return array<string, mixed> Addresses this account won't send to.
     */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/suppressions', query: $params, retrySafe: true);
    }

    /**
     * @param array{email: string, reason?: string, details?: string} $suppression
     * @return array<string, mixed>
     */
    public function add(array $suppression): array
    {
        return $this->client->request('POST', '/suppressions', $suppression);
    }

    /** @return array<string, mixed> Only `manual` and `invalid` entries can be removed. */
    public function remove(string $email): array
    {
        return $this->client->request('DELETE', '/suppressions/' . rawurlencode($email));
    }

    /**
     * Bulk import, e.g. a SendGrid export.
     *
     *   $sendhiiv->suppressions->import(['reason' => 'bounce', 'csv' => file_get_contents('bounces.csv')]);
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function import(array $payload): array
    {
        return $this->client->request('POST', '/suppressions/import', $payload);
    }
}
