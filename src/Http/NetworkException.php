<?php

declare(strict_types=1);

namespace Sendhiiv\Http;

/** No response at all: connection failed or timed out. */
final class NetworkException extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $timedOut = false)
    {
        parent::__construct($message);
    }
}
