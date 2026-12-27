<?php

namespace Tests\Feature\Services\Scanner\Support;

use App\Enums\ScanMode;
use App\Models\Endpoint;
use App\Models\Finding;
use App\Models\Scan;
use App\Models\Target;
use App\Services\Scanner\Support\ScanDiffer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ScanDifferTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_sorts_findings_into_new_persisting_and_resolved(): void
    {
        $target = Target::factory()->verified()->create();
        [$baseline, $baselinePage] = $this->completedScan($target, ScanMode::Passive);
        [$scan, $scanPage] = $this->completedScan($target, ScanMode::Passive);
        $this->finding($baselinePage, 'shared');
        $this->finding($baselinePage, 'gone');
        $this->finding($scanPage, 'shared');
        $this->finding($scanPage, 'fresh');

        $diff = $this->app->make(ScanDiffer::class)->compare($scan);

        $this->assertTrue($diff->baseline->is($baseline));
        $this->assertSame(['fresh'], $diff->new->pluck('fingerprint_hash')->all());
        $this->assertSame(['shared'], $diff->persisting->pluck('fingerprint_hash')->all());
        $this->assertSame(['gone'], $diff->resolved->pluck('fingerprint_hash')->all());
    }

    public function test_passive_scan_does_not_resolve_findings_of_active_checks(): void
    {
        $target = Target::factory()->verified()->create();
        [, $baselinePage] = $this->completedScan($target, ScanMode::Full);
        [$scan] = $this->completedScan($target, ScanMode::Passive);
        Finding::factory()->for($baselinePage)->create(['fingerprint_hash' => 'xss']);

        $diff = $this->app->make(ScanDiffer::class)->compare($scan);

        $this->assertCount(0, $diff->resolved);
        $this->assertSame(['xss'], $diff->untested->pluck('fingerprint_hash')->all());
    }

    public function test_blocked_base_page_does_not_resolve_anything(): void
    {
        $target = Target::factory()->verified()->create();
        [, $baselinePage] = $this->completedScan($target, ScanMode::Passive);
        [$scan] = $this->completedScan($target, ScanMode::Passive, baseStatus: 403);
        $this->finding($baselinePage, 'gone');

        $diff = $this->app->make(ScanDiffer::class)->compare($scan);

        $this->assertCount(0, $diff->resolved);
        $this->assertCount(1, $diff->untested);
    }

    public function test_prefers_the_latest_baseline_with_the_same_coverage(): void
    {
        $target = Target::factory()->verified()->create();
        [$full] = $this->completedScan($target, ScanMode::Full);
        $this->completedScan($target, ScanMode::Passive);
        $this->completedScan(Target::factory()->verified()->create(), ScanMode::Full);
        [$scan] = $this->completedScan($target, ScanMode::Full);

        $this->assertTrue($this->app->make(ScanDiffer::class)->baselineFor($scan)->is($full));
    }

    /**
     * @return array{Scan, Endpoint}
     */
    private function completedScan(Target $target, ScanMode $mode, int $baseStatus = 200): array
    {
        $scan = Scan::factory()->for($target)->completed()->create(['mode' => $mode]);

        return [$scan, Endpoint::factory()->for($scan)->create(['source' => 'base', 'status_code' => $baseStatus])];
    }

    private function finding(Endpoint $endpoint, string $fingerprint): Finding
    {
        return Finding::factory()->for($endpoint)->missingCsp()->create(['fingerprint_hash' => $fingerprint]);
    }
}
