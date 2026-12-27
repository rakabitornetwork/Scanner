<?php

namespace App\Jobs;

use App\Enums\ScanStatus;
use App\Models\Scan;
use App\Services\Scanner\ScanEngine;
use App\Services\Scanner\ScanSlots;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Throwable;

/**
 * Runs one time slice of a scan and queues the next one. The run token makes jobs that were
 * superseded by a pause, stop, abort or resume end without doing anything.
 */
#[Timeout(300)]
#[Tries(3)]
#[Backoff([10, 30])]
class RunScanJob implements ShouldQueue
{
    use Queueable;

    private const int SLOT_RETRY_SECONDS = 15;

    public function __construct(public int $scanId, public string $runToken) {}

    public function handle(ScanEngine $engine, ScanSlots $slots): void
    {
        $scan = $this->currentScan();

        if ($scan === null) {
            return;
        }

        if ($scan->status === ScanStatus::Stopping) {
            $engine->finish($scan, ScanStatus::Stopped, 'Dihentikan oleh operator. Hasil bersifat parsial.');

            return;
        }

        if (! $scan->target->isAuthorizedForScanning()) {
            $engine->finish($scan, ScanStatus::Failed, 'Izin target tidak lagi berlaku. Verifikasi ulang kepemilikan target.');

            return;
        }

        if ($scan->status === ScanStatus::Queued && ! $slots->acquire($scan)) {
            self::dispatch($this->scanId, $this->runToken)->delay(self::SLOT_RETRY_SECONDS);

            return;
        }

        if ($scan->status === ScanStatus::Running && $engine->runSlice($scan)) {
            self::dispatch($this->scanId, $this->runToken);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->currentScan()?->update([
            'status' => ScanStatus::Failed,
            'finished_at' => now(),
            'notice' => 'Scan gagal karena kesalahan internal. Periksa log aplikasi.',
        ]);
    }

    private function currentScan(): ?Scan
    {
        return Scan::query()
            ->with('target')
            ->whereKey($this->scanId)
            ->where('run_token', $this->runToken)
            ->whereIn('status', [ScanStatus::Queued, ScanStatus::Running, ScanStatus::Stopping])
            ->first();
    }
}
