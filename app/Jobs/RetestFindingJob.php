<?php

namespace App\Jobs;

use App\Enums\RetestStatus;
use App\Models\Finding;
use App\Services\Scanner\FindingRetester;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Throwable;

#[Timeout(300)]
#[Tries(1)]
#[DeleteWhenMissingModels]
class RetestFindingJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public Finding $finding) {}

    public function handle(FindingRetester $retester): void
    {
        $retester->retest($this->finding);
    }

    public function failed(?Throwable $exception): void
    {
        $this->finding->update([
            'retest_status' => RetestStatus::Inconclusive,
            'retest_message' => 'Re-test gagal karena kesalahan internal. Periksa log aplikasi.',
            'retested_at' => now(),
        ]);
    }
}
