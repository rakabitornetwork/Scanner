<?php

namespace App\Services\Scanner;

use App\Enums\ScanAction;
use App\Enums\ScanMode;
use App\Enums\ScanPhase;
use App\Enums\ScanStatus;
use App\Jobs\RunScanJob;
use App\Models\Scan;
use App\Models\Target;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

class ScanLifecycle
{
    /**
     * Create a scan with the operator's recorded consent and queue it.
     */
    public function start(Target $target, ScanMode $mode, string $consentBy, ?string $consentIp, ?CarbonInterface $scheduledAt = null): Scan
    {
        $scan = $target->scans()->create([
            'mode' => $mode,
            'status' => ScanStatus::Queued,
            'phase' => ScanPhase::Preflight,
            'run_token' => Str::random(40),
            'consent_by' => $consentBy,
            'consent_ip' => $consentIp,
            'consent_at' => now(),
            'scheduled_at' => $scheduledAt,
        ]);

        RunScanJob::dispatch($scan->id, $scan->run_token)->delay($scheduledAt);

        return $scan;
    }

    /**
     * Apply an operator action. A new run token makes any worker still busy with the scan stop at its next request.
     *
     * @return bool False when the scan's current status does not allow the action
     */
    public function apply(Scan $scan, ScanAction $action): bool
    {
        $wasApplied = Scan::query()
            ->whereKey($scan->id)
            ->whereIn('status', $action->allowedFrom())
            ->update([
                'status' => $action->resultingStatus(),
                'run_token' => Str::random(40),
                ...($action === ScanAction::Abort ? ['finished_at' => now(), 'notice' => 'Dibatalkan oleh operator.'] : []),
            ]) === 1;

        if (! $wasApplied) {
            return false;
        }

        $scan->refresh();

        if ($action === ScanAction::Resume) {
            RunScanJob::dispatch($scan->id, $scan->run_token)->delay($scan->scheduled_at?->isFuture() ? $scan->scheduled_at : null);
        }

        if ($action === ScanAction::Stop) {
            RunScanJob::dispatch($scan->id, $scan->run_token);
        }

        return true;
    }
}
