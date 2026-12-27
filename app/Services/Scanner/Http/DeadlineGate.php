<?php

namespace App\Services\Scanner\Http;

use App\Exceptions\Scanner\RequestBudgetExhaustedException;

/**
 * Stops a request sequence that runs inside a web request before it occupies the server for too long.
 */
class DeadlineGate implements RequestGate
{
    private float $deadline;

    public function __construct(float $seconds)
    {
        $this->deadline = microtime(true) + $seconds;
    }

    public function beforeRequest(): void
    {
        if (microtime(true) >= $this->deadline) {
            throw new RequestBudgetExhaustedException('Batas waktu pemeriksaan habis.');
        }
    }

    public function recordSuccess(): void {}

    public function recordFailure(string $reason): void {}
}
