<?php

declare(strict_types=1);

namespace Sendhiiv\Http;

/** The default transport: PHP's cURL extension, no other dependencies. */
final class CurlHttpClient implements HttpClient
{
    public function send(string $method, string $url, array $headers, ?string $body, int $timeoutMs): Response
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new NetworkException('Could not initialise cURL');
        }

        $responseHeaders = [];
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => min($timeoutMs, 10000),
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $result = curl_exec($ch);
        if ($result === false) {
            $errno = curl_errno($ch);
            $error = curl_error($ch);
            $timedOut = $errno === CURLE_OPERATION_TIMEDOUT;
            throw new NetworkException(
                $timedOut ? "Request timed out after {$timeoutMs}ms" : "Network error: {$error}",
                $timedOut,
            );
        }

        // No curl_close(): it has done nothing since PHP 8.0 and is
        // deprecated in 8.5; the handle is freed when it goes out of scope.
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

        return new Response($status, $responseHeaders, (string) $result);
    }
}
