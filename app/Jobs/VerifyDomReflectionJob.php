<?php

namespace App\Jobs;

use App\Models\Scan;
use App\Services\Scanner\Active\DomReflectionScanner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/**
 * Optional follow-up for a separate worker that has a headless browser available.
 */
#[Queue('headless')]
#[Timeout(330)]
#[Tries(1)]
#[DeleteWhenMissingModels]
class VerifyDomReflectionJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public Scan $scan) {}

    public function handle(DomReflectionScanner $scanner): void
    {
        $scanner->scan($this->scan);
    }
}
