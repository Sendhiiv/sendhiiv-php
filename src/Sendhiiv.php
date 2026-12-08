<?php

declare(strict_types=1);

namespace Sendhiiv;

use Sendhiiv\Http\CurlHttpClient;
use Sendhiiv\Http\HttpClient;
use Sendhiiv\Http\NetworkException;
use Sendhiiv\Http\Response;
use Sendhiiv\Resources\Messages;
use Sendhiiv\Resources\Sms;
use Sendhiiv\Resources\Suppressions;
use Sendhiiv\Resources\Verify;

/**
 * Sendhiiv PHP SDK.
 *
 *   $sendhiiv = new Sendhiiv\Sendhiiv(getenv('SENDHIIV_API_KEY'));
 *   $result = $sendhiiv->messages->send([
 *       'from' => 'Acme <hello@yourdomain.com>',
 *       'to' => 'customer@example.com',
 *       'subject' => 'Welcome aboard',
 *       'html' => '<p>Your account is ready.</p>',
 *   ]);
 *   $messageId = $result['data'][0]['id'];
 *
 * Retries: a 429 rate limit is always retried, because it's rejected before
 * anything is queued. A timeout, network error or 5xx is retried only for
 * requests that can't send twice: reads, and SMS and Verify sends (they
 * always carry an idempotency key). Email sends aren't retried on those;
 * pass an idempotency key and retry them yourself.
 */
final class Sendhiiv
{
    public const VERSION = '0.1.0';
    public const DEFAULT_BASE_URL = 'https://api.sendhiiv.com/api/v1';

    // camelCase is accepted alongside the wire format's snake_case.
    private const FIELD_MAP = [
        'replyTo' => 'reply_to',
        'templateKey' => 'template_key',
        'sendMode' => 'send_mode',
        'batchSize' => 'batch_size',
        'batchIntervalMinutes' => 'batch_interval_minutes',
        'batchId' => 'batch_id',
        'createdAfter' => 'created_after',
        'createdBefore' => 'created_before',
        'appName' => 'app_name',
        'codeLength' => 'code_length',
        'expiresInMinutes' => 'expires_in_minutes',
    ];

    public readonly Messages $messages;
    public readonly Sms $sms;
    public readonly Verify $verify;
    public readonly Suppressions $suppressions;

    private string $apiKey;
    private string $baseUrl;
    private int $timeoutMs;
    private int $maxRetries;
    private HttpClient $http;
    /** @var callable(int): void */
    private $sleep;

    /**
     * @param string|array{apiKey?: string, api_key?: string, baseUrl?: string, timeoutMs?: int, maxRetries?: int} $config
     *        An API key, or options.
     * @param HttpClient|null $http For tests; defaults to cURL.
     */
    public function __construct(string|array $config, ?HttpClient $http = null, ?callable $sleep = null)
    {
        $opts = is_string($config) ? ['apiKey' => $config] : $config;
        $apiKey = $opts['apiKey'] ?? $opts['api_key'] ?? '';
        if (!is_string($apiKey) || $apiKey === '') {
            throw new \InvalidArgumentException(
                "Sendhiiv: missing API key. new Sendhiiv('sh_live_...') or new Sendhiiv(['apiKey' => ...])"
            );
        }
        $this->apiKey = $apiKey;
        $this->baseUrl = rtrim((string) ($opts['baseUrl'] ?? self::DEFAULT_BASE_URL), '/');
        $this->timeoutMs = (int) ($opts['timeoutMs'] ?? 30000);
        $this->maxRetries = (int) ($opts['maxRetries'] ?? 2);
        $this->http = $http ?? new CurlHttpClient();
        $this->sleep = $sleep ?? static fn (int $ms) => usleep($ms * 1000);

        $this->messages = new Messages($this);
        $this->sms = new Sms($this);
        $this->verify = new Verify($this);
        $this->suppressions = new Suppressions($this);
    }

    // Method access to the resources, so the Laravel facade works:
    // Sendhiiv::messages()->send([...]). The properties work everywhere else.
    public function messages(): Messages
    {
        return $this->messages;
    }

    public function sms(): Sms
    {
        return $this->sms;
    }

    public function verify(): Verify
    {
        return $this->verify;
    }

    public function suppressions(): Suppressions
    {
        return $this->suppressions;
    }

    /**
     * @internal Used by the resources.
     * @param array<string, mixed>|null $body
     * @param array<string, scalar|null> $query
     * @param array<string, string> $headers
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, ?array $body = null, array $query = [], array $headers = [], bool $retrySafe = false): array
    {
        $query = array_filter(self::toWire($query), static fn ($v) => $v !== null);
        $url = $this->baseUrl . $path . ($query ? '?' . http_build_query($query) : '');

        $requestHeaders = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'User-Agent' => 'sendhiiv-php/' . self::VERSION,
            'Accept' => 'application/json',
        ] + $headers;
        $payload = null;
        if ($body !== null) {
            $requestHeaders['Content-Type'] = 'application/json';
            $payload = json_encode(self::toWire($body), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        for ($attempt = 0; ; $attempt++) {
            try {
                $response = $this->http->send($method, $url, $requestHeaders, $payload, $this->timeoutMs);
            } catch (NetworkException $e) {
                if ($retrySafe && $attempt < $this->maxRetries) {
                    ($this->sleep)(self::retryDelayMs(null, $attempt));
                    continue;
                }
                throw new SendhiivException($e->getMessage(), 0);
            }

            $data = json_decode($response->body, true);
            $data = is_array($data) ? $data : null;

            if ($response->status >= 200 && $response->status < 300) {
                return $data ?? [];
            }

            $retryable = $response->status === 429 || ($retrySafe && $response->status >= 500);
            if ($retryable && $attempt < $this->maxRetries) {
                ($this->sleep)(self::retryDelayMs($response, $attempt));
                continue;
            }

            // Most errors say why in "error"; plan and quota errors use "msg".
            $message = $data['error'] ?? $data['msg'] ?? "Sendhiiv API error (HTTP {$response->status})";
            throw new SendhiivException(
                (string) $message,
                $response->status,
                isset($data['code']) ? (string) $data['code'] : null,
                $data,
            );
        }
    }

    /** @internal A fresh idempotency key for sends that must never repeat. */
    public static function generatedKey(): string
    {
        return 'sdk_' . bin2hex(random_bytes(16));
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function toWire(array $values): array
    {
        $out = [];
        foreach ($values as $key => $value) {
            if ($value === null) {
                continue;
            }
            $key = self::FIELD_MAP[$key] ?? $key;
            if ($key === 'attachments' && is_array($value)) {
                $value = array_map(static function ($a) {
                    if (is_array($a) && array_key_exists('contentType', $a)) {
                        $a['content_type'] = $a['contentType'];
                        unset($a['contentType']);
                    }
                    return $a;
                }, $value);
            }
            $out[$key] = $value;
        }
        return $out;
    }

    private static function retryDelayMs(?Response $response, int $attempt): int
    {
        $retryAfter = $response?->header('retry-after');
        if ($retryAfter !== null && is_numeric($retryAfter) && (float) $retryAfter > 0) {
            return (int) round((float) $retryAfter * 1000);
        }
        return min(1000 * (2 ** $attempt), 10000);
    }
}
