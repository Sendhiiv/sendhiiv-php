<?php

declare(strict_types=1);

namespace Sendhiiv\Http;

/**
 * Sends one HTTP request. The SDK uses CurlHttpClient; tests pass a fake.
 * Throw NetworkException for anything that never got a response (DNS,
 * connection refused, timeout).
 */
interface HttpClient
{
    /** @param array<string, string> $headers */
    public function send(string $method, string $url, array $headers, ?string $body, int $timeoutMs): Response;
}
