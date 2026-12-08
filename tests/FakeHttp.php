<?php

declare(strict_types=1);

namespace Sendhiiv\Tests;

use Sendhiiv\Http\HttpClient;
use Sendhiiv\Http\NetworkException;
use Sendhiiv\Http\Response;

/** Records requests and replays queued responses (or network failures). */
final class FakeHttp implements HttpClient
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    public array $requests = [];
    /** @var list<Response|NetworkException> */
    private array $queue = [];

    public function reply(int $status, array $body = [], array $headers = []): self
    {
        $this->queue[] = new Response($status, $headers, json_encode($body));
        return $this;
    }

    public function fail(string $message = 'Connection refused'): self
    {
        $this->queue[] = new NetworkException($message);
        return $this;
    }

    public function send(string $method, string $url, array $headers, ?string $body, int $timeoutMs): Response
    {
        $this->requests[] = compact('method', 'url', 'headers', 'body');
        $next = array_shift($this->queue) ?? new Response(500, [], '{}');
        if ($next instanceof NetworkException) {
            throw $next;
        }
        return $next;
    }

    public function lastJson(): array
    {
        return json_decode(end($this->requests)['body'] ?? 'null', true) ?? [];
    }
}
