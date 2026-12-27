<?php

namespace Tests\Feature\Http\Controllers;

use App\Enums\FindingStatus;
use App\Enums\RetestStatus;
use App\Enums\Severity;
use App\Jobs\RetestFindingJob;
use App\Models\Endpoint;
use App\Models\Finding;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class FindingControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_filters_by_severity(): void
    {
        Finding::factory()->create(['title' => 'Temuan kritis', 'severity' => Severity::Critical]);
        Finding::factory()->create(['title' => 'Temuan rendah', 'severity' => Severity::Low]);

        $this->actingAs(User::factory()->create())->get(route('findings.index', ['severity' => 'critical']))
            ->assertOk()->assertSee('Temuan kritis')->assertDontSee('Temuan rendah');
    }

    public function test_lists_only_the_latest_record_of_a_recurring_issue(): void
    {
        Finding::factory()->create(['title' => 'Catatan lama', 'fingerprint_hash' => 'same']);
        Finding::factory()->create(['title' => 'Catatan baru', 'fingerprint_hash' => 'same']);

        $this->actingAs(User::factory()->create())->get(route('findings.index'))
            ->assertSee('Catatan baru')->assertDontSee('Catatan lama');
    }

    public function test_detail_shows_remediation_and_escapes_evidence(): void
    {
        $finding = Finding::factory()->create([
            'evidence_sanitized' => ['request' => 'GET /', 'response' => '<script>alert(1)</script>', 'proof' => 'p'],
            'remediation_md' => "### Langkah\n\n<script>alert(2)</script>",
        ]);

        $this->actingAs(User::factory()->create())->get(route('findings.show', $finding))
            ->assertOk()
            ->assertSee('<h3>Langkah</h3>', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<script>alert(2)</script>', false);
    }

    public function test_accepting_a_risk_requires_a_reason(): void
    {
        $finding = Finding::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->put(route('findings.update', $finding), ['status' => 'accepted_risk'])->assertInvalid(['status_note' => 'alasan']);
        $this->put(route('findings.update', $finding), ['status' => 'accepted_risk', 'status_note' => 'Hanya internal'])->assertValid();

        $this->assertSame(FindingStatus::AcceptedRisk, $finding->refresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'finding.status_changed']);
    }

    public function test_operator_cannot_declare_a_finding_fixed_by_hand(): void
    {
        $finding = Finding::factory()->create();

        $this->actingAs(User::factory()->create())->put(route('findings.update', $finding), ['status' => 'fixed'])->assertInvalid('status');

        $this->assertSame(FindingStatus::Open, $finding->refresh()->status);
    }

    public function test_retest_is_queued_once(): void
    {
        Queue::fake([RetestFindingJob::class]);
        $finding = Finding::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->post(route('findings.retest.store', $finding))->assertSessionHas('success');
        $this->post(route('findings.retest.store', $finding))->assertSessionHas('error');

        $this->assertSame(RetestStatus::Queued, $finding->refresh()->retest_status);
        Queue::assertPushedTimes(RetestFindingJob::class, 1);
    }

    public function test_exports_contain_the_finding_and_neutralize_spreadsheet_formulas(): void
    {
        $endpoint = Endpoint::factory()->create(['url' => 'https://app.example.com/?token=abc123secret']);
        $finding = Finding::factory()->for($endpoint)->create(['parameter' => '=HYPERLINK("http://evil")']);
        $this->actingAs(User::factory()->create());

        $csv = $this->get(route('scans.report.csv', $finding->scan_id))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('abc123secret', $csv);

        $this->get(route('scans.report.json', $finding->scan_id))->assertOk()
            ->assertJsonPath('findings.0.rule_code', 'XSS_REFLECTED')->assertDontSee('abc123secret');
        $this->get(route('scans.report', $finding->scan_id))->assertOk()->assertSee($finding->title)->assertDontSee('abc123secret');
        $this->assertDatabaseCount('audit_logs', 3);
    }
}
