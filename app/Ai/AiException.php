<?php

namespace App\Ai;

/** An AI call that did not produce an answer; the message is shown to the user as is (Turkish). */
class AiException extends \RuntimeException
{
    /** $rateLimited: the provider said "too many requests" (HTTP 429), so the same call can succeed a little later. */
    public function __construct(string $message, public readonly bool $tryFallback = true, public readonly bool $rateLimited = false)
    {
        parent::__construct($message);
    }
}
