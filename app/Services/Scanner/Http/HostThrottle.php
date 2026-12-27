<?php

namespace App\Services\Scanner\Http;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

/**
 * Spaces out requests to one host across all workers.
 */
class HostThrottle
{
    public function wait(string $host, float $requestsPerSecond): void
    {
        $delay = Cache::lock("scanner:throttle-lock:{$host}", 10)->block(10, function () use ($host, $requestsPerSecond): float {
            $now = microtime(true);
            $slot = max($now, (float) Cache::get("scanner:throttle:{$host}", 0));

            Cache::put("scanner:throttle:{$host}", $slot + 1 / max($requestsPerSecond, 0.1), 120);

            return $slot - $now;
        });

        if ($delay > 0) {
            Sleep::for((int) ceil($delay * 1000))->milliseconds();
        }
    }
}
