<?php

namespace Tests\Feature\Jobs;

use App\Enums\ScanMode;
use App\Enums\ScanStatus;
use App\Jobs\RunScanJob;
use App\Models\Scan;
use App\Models\Target;
use App\Services\Scanner\ScanEngine;
use App\Services\Scanner\ScanSlots;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RunScanJobTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_runs_queued_scan_to_completion(): void
    {
        Http::fake(['*' => Http::response('<p>ok</p>', 200, ['Content-Type' => 'text/html'])]);
        $scan = Scan::factory()->for($this->httpTarget())->create();

        $this->runJob($scan);

        $this->assertSame(ScanStatus::Completed, $scan->refresh()->status);
        $this->assertNotNull($scan->started_at);
    }

    public function test_does_nothing_when_the_run_token_was_replaced(): void
    {
        Http::fake(['*' => Http::response('ok')]);
        $scan = Scan::factory()->for($this->httpTarget())->create();

        (new RunScanJob($scan->id, 'outdated-token'))->handle(...$this->dependencies());

        $this->assertSame(ScanStatus::Queued, $scan->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_waits_while_all_scan_slots_are_taken(): void
    {
        config(['scanner.limits.concurrent_scans' => 1]);
        Queue::fake([RunScanJob::class]);
        Scan::factory()->running()->create();
        $scan = Scan::factory()->create();

        $this->runJob($scan);

        $this->assertSame(ScanStatus::Queued, $scan->refresh()->status);
        Queue::assertPushed(RunScanJob::class, fn (RunScanJob $job): bool => $job->scanId === $scan->id && $job->delay === 15);
    }

    public function test_waits_while_the_same_host_is_being_scanned(): void
    {
        config(['scanner.limits.concurrent_scans' => 5]);
        Queue::fake([RunScanJob::class]);
        Scan::factory()->for($this->httpTarget())->running()->create();
        $scan = Scan::factory()->for($this->httpTarget())->create();

        $this->runJob($scan);

        $this->assertSame(ScanStatus::Queued, $scan->refresh()->status);
        Queue::assertPushedTimes(RunScanJob::class, 1);
    }

    public function test_fails_without_requests_when_the_authorization_lapsed_before_the_start(): void
    {
        Http::fake(['*' => Http::response('ok')]);
        $target = $this->httpTarget();
        $scan = Scan::factory()->for($target)->create(['mode' => ScanMode::Full]);
        $target->forceFill(['verified_at' => now()->subDays(91)])->save();

        $this->runJob($scan);

        $this->assertSame(ScanStatus::Failed, $scan->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_closes_a_scan_the_operator_stopped(): void
    {
        $scan = Scan::factory()->create(['status' => ScanStatus::Stopping]);

        $this->runJob($scan);

        $this->assertSame(ScanStatus::Stopped, $scan->refresh()->status);
        $this->assertNotNull($scan->finished_at);
    }

    private function httpTarget(): Target
    {
        return Target::factory()->verified()->create(['base_url' => 'http://app.example.com/']);
    }

    private function runJob(Scan $scan): void
    {
        (new RunScanJob($scan->id, $scan->run_token))->handle(...$this->dependencies());
    }

    /**
     * @return list<object>
     */
    private function dependencies(): array
    {
        return [$this->app->make(ScanEngine::class), $this->app->make(ScanSlots::class)];
    }
}
