<?php

namespace App\Services\Scanner\Http;

/**
 * Lets the owner of a request sequence stop it and observe the target's health.
 */
interface RequestGate
{
    public function beforeRequest(): void;

    public function recordSuccess(): void;

    public function recordFailure(string $reason): void;
}
