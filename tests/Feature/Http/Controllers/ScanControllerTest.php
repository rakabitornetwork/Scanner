<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\ScanStatus;
use App\Jobs\RunScanJob;
use App\Models\Endpoint;
use App\Models\Finding;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScanControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{string, ScanStatus, ScanStatus, int}>
     */
    public static function allowedActions(): array
    {
        return [
            'pause running' => ['pause', ScanStatus::Running, ScanStatus::Paused, 0],
            'resume paused' => ['resume', ScanStatus::Paused, ScanStatus::Queued, 1],
            'stop running' => ['stop', ScanStatus::Running, ScanStatus::Stopping, 1],
            'stop paused' => ['stop', ScanStatus::Paused, ScanStatus::Stopping, 1],
            'abort running' => ['abort', ScanStatus::Running, ScanStatus::Aborted, 0],
        ];
    }

    public function test_starts_scan_with_recorded_consent(): void
    {
        Queue::fake([RunScanJob::class]);
        $user = User::factory()->create();
        $target = Target::factory()->verified()->create();

        $response = $this->actingAs($user)->post(route('targets.scans.store', $target), ['mode' => 'full', 'authorization_confirmed' => '1']);

        $scan = Scan::sole();
        $response->assertRedirect(route('scans.show', $scan));
        $this->assertSame($user->email, $scan->consent_by);
        $this->assertSame('127.0.0.1', $scan->consent_ip);
        $this->assertDatabaseHas('audit_logs', ['action' => 'scan.started', 'target_id' => $target->id, 'user_email' => $user->email]);
        Queue::assertPushed(RunScanJob::class, fn (RunScanJob $job): bool => $job->scanId === $scan->id && $job->runToken === $scan->run_token);
    }

    public function test_refuses_scan_without_confirmed_written_authorization(): void
    {
        $target = Target::factory()->verified()->create();

        $response = $this->actingAs(User::factory()->create())->post(route('targets.scans.store', $target), ['mode' => 'passive']);

        $response->assertInvalid(['authorization_confirmed' => 'izin tertulis']);
        $this->assertDatabaseEmpty('scans');
    }

    public function test_refuses_scan_of_unverified_target(): void
    {
        $target = Target::factory()->create();

        $response = $this->actingAs(User::factory()->create())
            ->post(route('targets.scans.store', $target), ['mode' => 'passive', 'authorization_confirmed' => '1']);

        $response->assertInvalid(['target' => 'belum diverifikasi']);
        $this->assertDatabaseEmpty('scans');
    }

    public function test_refuses_scan_of_lab_target_while_lab_mode_is_off(): void
    {
        $target = Target::factory()->lab()->verified()->create();

        $this->actingAs(User::factory()->create())
            ->post(route('targets.scans.store', $target), ['mode' => 'passive', 'authorization_confirmed' => '1'])
            ->assertInvalid('target');
    }

    public function test_scheduled_scan_is_queued_with_a_delay(): void
    {
        Queue::fake([RunScanJob::class]);
        $this->freezeSecond();
        $target = Target::factory()->verified()->create();

        $this->actingAs(User::factory()->create())->post(route('targets.scans.store', $target), [
            'mode' => 'active', 'authorization_confirmed' => '1', 'scheduled_at' => now()->addHours(3)->format('Y-m-d\TH:i:s'),
        ])->assertValid();

        Queue::assertPushed(RunScanJob::class, fn (RunScanJob $job): bool => $job->delay->equalTo(now()->addHours(3)));
    }

    #[DataProvider('allowedActions')]
    public function test_operator_action_changes_status_and_replaces_the_run_token(string $action, ScanStatus $from, ScanStatus $to, int $dispatchedJobs): void
    {
        Queue::fake([RunScanJob::class]);
        $scan = Scan::factory()->create(['status' => $from]);

        $this->actingAs(User::factory()->create())->put(route('scans.state.update', $scan), ['action' => $action])->assertSessionHas('success');

        $this->assertSame($to, $scan->fresh()->status);
        $this->assertNotSame($scan->run_token, $scan->fresh()->run_token);
        Queue::assertPushedTimes(RunScanJob::class, $dispatchedJobs);
    }

    public function test_finished_scan_cannot_be_resumed(): void
    {
        $scan = Scan::factory()->completed()->create();

        $this->actingAs(User::factory()->create())->put(route('scans.state.update', $scan), ['action' => 'resume'])->assertSessionHas('error');

        $this->assertSame(ScanStatus::Completed, $scan->fresh()->status);
    }

    public function test_every_tab_renders_with_escaped_content_from_the_scanned_site(): void
    {
        $target = Target::factory()->verified()->create();
        $baseline = Scan::factory()->for($target)->completed()->create();
        $scan = Scan::factory()->for($target)->completed()->create();
        $endpoint = Endpoint::factory()->for($scan)->create(['url' => 'https://app.example.com/<script>alert(1)</script>']);
        Finding::factory()->for($endpoint)->create(['parameter' => '<img src=x>']);
        $this->actingAs(User::factory()->create());

        foreach (['findings', 'endpoints', 'diff'] as $tab) {
            $this->get(route('scans.show', ['scan' => $scan, 'tab' => $tab, 'baseline' => $baseline->id]))
                ->assertOk()
                ->assertDontSee('<script>alert(1)</script>', false)
                ->assertDontSee('<img src=x>', false);
        }
    }

    public function test_state_endpoint_returns_progress(): void
    {
        $scan = Scan::factory()->running()->create(['progress' => 42]);

        $this->actingAs(User::factory()->create())->getJson(route('scans.state.show', $scan))
            ->assertOk()->assertJson(['status' => 'running', 'progress' => 42, 'finished' => false]);
    }

    public function test_overview_pages_render(): void
    {
        $finding = Finding::factory()->create();
        $finding->scan->update(['status' => ScanStatus::Completed, 'security_score' => 71]);
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard'))->assertOk()->assertSee('71')->assertSee($finding->title);
        $this->get(route('scans.index', ['status' => 'completed']))->assertOk()->assertSee('#'.$finding->scan_id);
        $this->get(route('targets.index'))->assertOk()->assertSee($finding->scan->target->name);
    }
}
