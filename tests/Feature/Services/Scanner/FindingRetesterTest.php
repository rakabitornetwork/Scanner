<?php

namespace Tests\Feature\Services\Scanner;

use App\Enums\FindingStatus;
use App\Enums\RetestStatus;
use App\Models\Endpoint;
use App\Models\Finding;
use App\Models\Scan;
use App\Models\Target;
use App\Services\Scanner\FindingRetester;
use App\Services\Scanner\Support\FindingRecorder;
use App\Services\Scanner\Support\Issue;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FindingRetesterTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_marks_finding_fixed_when_the_probe_no_longer_succeeds(): void
    {
        Http::fake(fn (Request $request) => Http::response(e(urldecode($request->url())), 200, ['Content-Type' => 'text/html']));
        $finding = $this->xssFinding();

        $result = $this->app->make(FindingRetester::class)->retest($finding);

        $this->assertSame(RetestStatus::Fixed, $result);
        $this->assertSame(FindingStatus::Fixed, $finding->refresh()->status);
        $this->assertNotNull($finding->verified_fixed_at);
    }

    public function test_reopens_fixed_finding_that_is_still_vulnerable(): void
    {
        Http::fake(fn (Request $request) => Http::response(urldecode($request->url()), 200, ['Content-Type' => 'text/html']));
        $finding = $this->xssFinding(['status' => FindingStatus::Fixed]);

        $result = $this->app->make(FindingRetester::class)->retest($finding);

        $this->assertSame(RetestStatus::StillVulnerable, $result);
        $this->assertSame(FindingStatus::Open, $finding->refresh()->status);
    }

    public function test_blocked_page_is_inconclusive_instead_of_fixed(): void
    {
        Http::fake(['*' => Http::response('Blocked', 403, ['Content-Type' => 'text/html'])]);
        $finding = $this->xssFinding();

        $result = $this->app->make(FindingRetester::class)->retest($finding);

        $this->assertSame(RetestStatus::Inconclusive, $result);
        $this->assertSame(FindingStatus::Open, $finding->refresh()->status);
    }

    public function test_connection_failure_is_inconclusive(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        $this->assertSame(RetestStatus::Inconclusive, $this->app->make(FindingRetester::class)->retest($this->xssFinding()));
    }

    public function test_sends_nothing_when_the_authorization_has_lapsed(): void
    {
        Http::fake(['*' => Http::response('ok')]);
        $finding = $this->xssFinding();
        $finding->scan->target->forceFill(['verified_at' => now()->subYear()])->save();

        $result = $this->app->make(FindingRetester::class)->retest($finding);

        $this->assertSame(RetestStatus::Inconclusive, $result);
        Http::assertNothingSent();
    }

    public function test_retests_passive_finding_by_its_fingerprint(): void
    {
        Http::fake(['*' => Http::response('<p>ok</p>', 200, ['Content-Type' => 'text/html', 'Content-Security-Policy' => "default-src 'self'"])]);
        $endpoint = $this->endpoint();
        $recorder = $this->app->make(FindingRecorder::class);
        $missingCsp = $recorder->record($endpoint->scan, $endpoint, new Issue('HDR_CSP_MISSING', null, 'x', 'content-security-policy'));
        $missingReferrer = $recorder->record($endpoint->scan, $endpoint, new Issue('HDR_REFERRER_POLICY_MISSING', null, 'x', 'referrer-policy'));
        $retester = $this->app->make(FindingRetester::class);

        $this->assertSame(RetestStatus::Fixed, $retester->retest($missingCsp));
        $this->assertSame(RetestStatus::StillVulnerable, $retester->retest($missingReferrer));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function xssFinding(array $attributes = []): Finding
    {
        return Finding::factory()->for($this->endpoint())->create($attributes);
    }

    private function endpoint(): Endpoint
    {
        $target = Target::factory()->verified()->create(['base_url' => 'http://app.example.com/']);

        return Endpoint::factory()->for(Scan::factory()->for($target)->completed())
            ->create(['url' => 'http://app.example.com/search?q=a', 'params' => ['q' => 'a']]);
    }
}
