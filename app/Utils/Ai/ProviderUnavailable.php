<?php

namespace App\Utils\Ai;

use RuntimeException;

/** An AI service cannot answer now: skip it for $retryAfter seconds and try the next one (as E-Ride's assistant). */
class ProviderUnavailable extends RuntimeException
{
    /** Overloaded or slow rather than refused: another model of the same service may answer. */
    public $busy = false;

    public $retryAfter;

    public function __construct(string $message, int $retryAfter = 120)
    {
        parent::__construct($message);
        $this->retryAfter = $retryAfter;
    }

    /** Free quotas and credits come back the next day. */
    public static function untilTomorrow(string $message): self
    {
        return new self($message, (int) max(600, now()->diffInSeconds(now()->addDay()->startOfDay(), false)));
    }
}
