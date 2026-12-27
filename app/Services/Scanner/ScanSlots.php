<?php

namespace App\Services\Scanner;

use App\Enums\ScanStatus;
use App\Models\Scan;
use Illuminate\Support\Facades\Cache;

/**
 * Limits how many scans run at once, and allows only one per host.
 */
class ScanSlots
{
    /**
     * Move a queued scan to running when a slot is free.
     */
    public function acquire(Scan $scan): bool
    {
        return Cache::lock('scanner:slots', 10)->block(5, function () use ($scan): bool {
            $running = Scan::query()->with('target')->where('status', ScanStatus::Running)->whereKeyNot($scan->id)->get();

            $isHostBusy = $running->contains(fn (Scan $other): bool => $other->target->host() === $scan->target->host());

            if ($isHostBusy || $running->count() >= config('scanner.limits.concurrent_scans')) {
                return false;
            }

            $wasStarted = Scan::query()
                ->whereKey($scan->id)
                ->where('run_token', $scan->run_token)
                ->where('status', ScanStatus::Queued)
                ->update(['status' => ScanStatus::Running, 'started_at' => $scan->started_at ?? now(), 'notice' => null]) === 1;

            $scan->refresh();

            return $wasStarted;
        });
    }
}
