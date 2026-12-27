<?php

namespace App\Services\Scanner;

use App\Enums\ScanStatus;
use App\Exceptions\Scanner\CircuitOpenException;
use App\Exceptions\Scanner\RequestBudgetExhaustedException;
use App\Exceptions\Scanner\ScanInterruptedException;
use App\Models\Scan;
use App\Services\Scanner\Http\RequestGate;

/**
 * Checked before every request, so pause, stop and abort take effect within one request.
 */
final class ScanGate implements RequestGate
{
    public function __construct(private Scan $scan) {}

    public function beforeRequest(): void
    {
        $isCurrent = Scan::query()
            ->whereKey($this->scan->id)
            ->where('run_token', $this->scan->run_token)
            ->where('status', ScanStatus::Running)
            ->exists();

        if (! $isCurrent) {
            throw new ScanInterruptedException;
        }

        if ($this->scan->requests_count >= config('scanner.limits.max_requests')) {
            throw new RequestBudgetExhaustedException;
        }

        $this->scan->increment('requests_count');
    }

    public function recordSuccess(): void
    {
        if ($this->scan->consecutive_failures > 0) {
            $this->scan->update(['consecutive_failures' => 0]);
        }
    }

    public function recordFailure(string $reason): void
    {
        $this->scan->increment('consecutive_failures');

        if ($this->scan->consecutive_failures >= config('scanner.http.circuit_breaker_threshold')) {
            throw new CircuitOpenException($reason);
        }
    }
}
