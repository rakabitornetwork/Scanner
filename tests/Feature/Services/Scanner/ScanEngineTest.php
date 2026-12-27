<?php

namespace Tests\Feature\Services\Scanner;

use App\Enums\FindingStatus;
use App\Enums\ScanMode;
use App\Enums\ScanPhase;
use App\Enums\ScanStatus;
use App\Models\Finding;
use App\Models\Scan;
use App\Models\Target;
use App\Services\Scanner\Http\HostResolver;
use App\Services\Scanner\LabMode;
use App\Services\Scanner\ScanEngine;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Tests\Fakes\FakeHostResolver;
use Tests\TestCase;

class ScanEngineTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string BASE = 'http://shop.example.com';

    public function test_passive_scan_records_deduplicated_findings_and_a_score(): void
    {
        $this->fakeVulnerableShop();
        $scan = $this->scan(ScanMode::Passive);

        $this->app->make(ScanEngine::class)->runSlice($scan);

        $this->assertSame(ScanStatus::Completed, $scan->refresh()->status);
        $this->assertSame(100, $scan->progress);
        $this->assertLessThan(100, $scan->security_score);
        $cspFinding = $scan->findings()->where('rule_code', 'HDR_CSP_MISSING')->sole();
        $this->assertGreaterThan(1, $cspFinding->occurrences);
        $this->assertDatabaseHas('findings', ['scan_id' => $scan->id, 'rule_code' => 'TRANSPORT_NO_HTTPS']);
    }

    public function test_passive_scan_sends_no_payloads_and_no_sensitive_path_requests(): void
    {
        $this->fakeVulnerableShop();

        $this->app->make(ScanEngine::class)->runSlice($this->scan(ScanMode::Passive));

        Http::assertNotSent(fn (Request $request): bool => str_contains(rawurldecode($request->url()), "'")
            || str_contains($request->url(), 'wvs')
            || str_contains($request->url(), '.env'));
    }

    public function test_full_scan_finds_the_planted_vulnerabilities(): void
    {
        $this->fakeVulnerableShop();
        $scan = $this->scan(ScanMode::Full);

        $this->app->make(ScanEngine::class)->runSlice($scan);

        $activeRules = $scan->findings()->whereIn('rule_code', ['XSS_REFLECTED', 'SQLI_ERROR', 'OPEN_REDIRECT', 'PATH_TRAVERSAL', 'EXPOSED_ENV'])
            ->orderBy('rule_code')->pluck('parameter', 'rule_code')->all();
        $this->assertSame([
            'EXPOSED_ENV' => null,
            'OPEN_REDIRECT' => 'next',
            'PATH_TRAVERSAL' => 'file',
            'SQLI_ERROR' => 'id',
            'XSS_REFLECTED' => 'q',
        ], $activeRules);
    }

    public function test_stores_neither_exposed_secrets_nor_file_contents(): void
    {
        $this->fakeVulnerableShop();
        $scan = $this->scan(ScanMode::Active);

        $this->app->make(ScanEngine::class)->runSlice($scan);

        $evidence = $scan->findings()->get()->map(fn (Finding $finding): string => json_encode($finding->evidence_sanitized))->implode("\n");
        $this->assertStringContainsString('DB_PASSWORD', $evidence);
        $this->assertStringNotContainsString('hunter2', $evidence);
        $this->assertStringNotContainsString('root:x:0:0', $evidence);
    }

    public function test_never_requests_dangerous_or_foreign_links(): void
    {
        $this->fakeVulnerableShop();

        $this->app->make(ScanEngine::class)->runSlice($this->scan(ScanMode::Full));

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'logout')
            || ! str_starts_with($request->url(), self::BASE)
            || $request->method() !== 'GET');
    }

    public function test_hardened_site_produces_no_active_findings(): void
    {
        Http::fake(fn (Request $request) => parse_url($request->url(), PHP_URL_PATH) === '/'
            ? Http::response('<p>'.e(urldecode((string) parse_url($request->url(), PHP_URL_QUERY))).'</p><a href="/?q=hello&url=x">s</a>', 200, ['Content-Type' => 'text/html'])
            : Http::response('Not found', 404, ['Content-Type' => 'text/html']));
        $scan = $this->scan(ScanMode::Active);

        $this->app->make(ScanEngine::class)->runSlice($scan);

        $this->assertSame(ScanStatus::Completed, $scan->refresh()->status);
        $this->assertSame([], $scan->findings()->pluck('rule_code')->all());
        $this->assertSame(100, $scan->security_score);
    }

    public function test_continues_in_the_next_slice_when_time_runs_out(): void
    {
        config(['scanner.limits.slice_seconds' => 0]);
        $this->fakeVulnerableShop();
        $scan = $this->scan(ScanMode::Passive);

        $needsAnotherSlice = $this->app->make(ScanEngine::class)->runSlice($scan);

        $this->assertTrue($needsAnotherSlice);
        $this->assertSame(ScanStatus::Running, $scan->refresh()->status);
    }

    public function test_stops_at_the_next_request_after_the_operator_paused_the_scan(): void
    {
        $scan = $this->scan(ScanMode::Passive);
        Http::fake(function () use ($scan) {
            Scan::whereKey($scan->id)->update(['status' => ScanStatus::Paused, 'run_token' => 'replaced']);

            return Http::response('<a href="/next">next</a>', 200, ['Content-Type' => 'text/html']);
        });

        $needsAnotherSlice = $this->app->make(ScanEngine::class)->runSlice($scan);

        $this->assertFalse($needsAnotherSlice);
        $this->assertSame(ScanStatus::Paused, $scan->refresh()->status);
        Http::assertSentCount(1);
    }

    public function test_circuit_breaker_pauses_the_scan_when_the_target_goes_down(): void
    {
        config(['scanner.http.circuit_breaker_threshold' => 3]);
        $links = implode('', array_map(fn (int $number): string => "<a href=\"/page-{$number}\">x</a>", range(1, 10)));
        Http::fake(fn (Request $request) => $request->url() === self::BASE.'/'
            ? Http::response($links, 200, ['Content-Type' => 'text/html'])
            : Http::response('', 503));
        $scan = $this->scan(ScanMode::Passive);

        $this->app->make(ScanEngine::class)->runSlice($scan);

        $this->assertSame(ScanStatus::Paused, $scan->refresh()->status);
        $this->assertStringContainsString('berhenti merespons', (string) $scan->notice);
        $this->assertSame(0, $scan->consecutive_failures);
    }

    public function test_fails_when_the_base_url_cannot_be_reached(): void
    {
        Http::fake(['*' => Http::failedConnection('Connection refused')]);
        $scan = $this->scan(ScanMode::Passive);

        $this->app->make(ScanEngine::class)->runSlice($scan);

        $this->assertSame(ScanStatus::Failed, $scan->refresh()->status);
        $this->assertNull($scan->security_score);
    }

    public function test_request_limit_ends_the_scan_with_partial_results(): void
    {
        config(['scanner.limits.max_requests' => 4]);
        $this->fakeVulnerableShop();
        $scan = $this->scan(ScanMode::Full);

        $this->app->make(ScanEngine::class)->runSlice($scan);

        $this->assertSame(ScanStatus::Stopped, $scan->refresh()->status);
        $this->assertNull($scan->security_score);
        Http::assertSentCount(4);
    }

    public function test_completed_scan_marks_vanished_findings_as_fixed_and_keeps_accepted_risks(): void
    {
        $this->fakeVulnerableShop();
        $first = $this->scan(ScanMode::Passive);
        $this->app->make(ScanEngine::class)->runSlice($first);
        $accepted = $first->findings()->where('rule_code', 'HDR_XFO_MISSING')->sole();
        $accepted->update(['status' => FindingStatus::AcceptedRisk, 'status_note' => 'Halaman publik']);
        $this->app['config']->set('test.csp', "default-src 'self'");
        $second = $this->scan(ScanMode::Passive, $first->target);

        $this->app->make(ScanEngine::class)->runSlice($second);

        $this->assertSame(FindingStatus::Fixed, $first->findings()->where('rule_code', 'HDR_CSP_MISSING')->sole()->status);
        $carriedOver = $second->findings()->where('rule_code', 'HDR_XFO_MISSING')->sole();
        $this->assertSame(FindingStatus::AcceptedRisk, $carriedOver->status);
        $this->assertSame('Halaman publik', $carriedOver->status_note);
    }

    public function test_disabling_lab_mode_ends_a_running_lab_scan_before_the_next_request(): void
    {
        $this->app->instance(HostResolver::class, new FakeHostResolver(['shop.example.com' => ['127.0.0.1']]));
        $labMode = $this->app->make(LabMode::class);
        $labMode->set(true);
        Http::fake(function () use ($labMode) {
            $labMode->set(false);

            return Http::response('<a href="/next">next</a>', 200, ['Content-Type' => 'text/html']);
        });
        $scan = $this->scan(ScanMode::Active, Target::factory()->lab()->create(['base_url' => self::BASE.'/']));

        $this->app->make(ScanEngine::class)->runSlice($scan);

        $this->assertSame(ScanStatus::Failed, $scan->refresh()->status);
        Http::assertSentCount(1);
    }

    public function test_finds_links_that_only_exist_after_javascript_ran(): void
    {
        config(['scanner.headless.binary' => 'chrome']);
        $this->fakeSinglePageApp();
        Process::fake(['*' => Process::result('<div id="app"><a href="/portal">p</a><a href="/logout">x</a><a href="https://elsewhere.example.org/">e</a></div>')]);
        $scan = $this->scan(ScanMode::Passive);

        $this->app->make(ScanEngine::class)->runSlice($scan);

        $this->assertSame([self::BASE.'/', self::BASE.'/portal'], $scan->endpoints()->orderBy('id')->pluck('url')->all());
        $this->assertSame(200, $scan->endpoints()->where('url', self::BASE.'/portal')->sole()->status_code);
        $this->assertNull($scan->refresh()->notice);
        Process::assertRan(fn (PendingProcess $process): bool => collect($process->command)->contains(
            fn (string $argument): bool => preg_match('/^--host-resolver-rules=MAP shop\.example\.com [\d.]+:80, MAP \* ~NOTFOUND$/', $argument) === 1,
        ) && ! in_array('--ignore-certificate-errors', $process->command, true));
    }

    public function test_warns_when_a_javascript_page_cannot_be_rendered(): void
    {
        $this->fakeSinglePageApp();
        $scan = $this->scan(ScanMode::Passive);

        $this->app->make(ScanEngine::class)->runSlice($scan);

        $this->assertSame(ScanStatus::Completed, $scan->refresh()->status);
        $this->assertStringContainsString('SCANNER_HEADLESS_BINARY', (string) $scan->notice);
    }

    public function test_does_not_render_pages_that_already_contain_links(): void
    {
        config(['scanner.headless.binary' => 'chrome']);
        Process::fake();
        Http::fake(['*' => Http::response('<script src="/app.js"></script><a href="/about">a</a>', 200, ['Content-Type' => 'text/html'])]);

        $this->app->make(ScanEngine::class)->runSlice($this->scan(ScanMode::Passive));

        Process::assertNothingRan();
    }

    public function test_crawls_the_start_urls_of_the_target(): void
    {
        $this->fakeVulnerableShop();
        $target = Target::factory()->verified()->create(['base_url' => self::BASE.'/', 'start_urls' => ['/portal', self::BASE.'/hidden?id=1', 'https://elsewhere.example.org/']]);
        $scan = $this->scan(ScanMode::Passive, $target);

        $this->app->make(ScanEngine::class)->runSlice($scan);

        $this->assertSame([self::BASE.'/portal', self::BASE.'/hidden?id=1'], $scan->endpoints()->where('source', 'start')->whereNotNull('crawled_at')->orderBy('id')->pluck('url')->all());
    }

    private function fakeSinglePageApp(): void
    {
        Http::fake(['*' => Http::response('<div id="app"></div><script type="module" src="/app.js"></script>', 200, ['Content-Type' => 'text/html'])]);
    }

    private function scan(ScanMode $mode, ?Target $target = null): Scan
    {
        $target ??= Target::factory()->verified()->create(['base_url' => self::BASE.'/']);

        return Scan::factory()->for($target)->running()->create(['mode' => $mode, 'phase' => ScanPhase::Preflight]);
    }

    /**
     * A small shop with one planted instance of each vulnerability class.
     */
    private function fakeVulnerableShop(): void
    {
        Http::fake(function (Request $request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $html = array_filter(['Content-Type' => 'text/html', 'Content-Security-Policy' => config('test.csp')]);

            return match (parse_url($request->url(), PHP_URL_PATH)) {
                '/' => Http::response('<a href="/search?q=shoes">s</a><a href="/product?id=1">p</a><a href="/go?next=/">g</a>'
                    .'<a href="/doc?file=terms.txt">d</a><a href="/logout">out</a><a href="https://elsewhere.example.org/">e</a>'
                    .'<form method="post" action="/comment"><input name="text"></form>', 200, $html),
                '/search' => Http::response("<h1>Hasil {$query['q']}</h1>", 200, $html),
                '/product' => Http::response(substr_count($query['id'], "'") % 2 === 1 ? 'You have an error in your SQL syntax' : 'Produk', 200, $html),
                '/go' => Http::response('', 302, ['Location' => $query['next']]),
                '/doc' => Http::response(str_contains($query['file'], 'etc/passwd') ? "root:x:0:0:root:/root:/bin/bash\n" : 'Dokumen', 200, $html),
                '/.env' => Http::response("APP_KEY=base64:abc\nDB_PASSWORD=hunter2\n", 200, ['Content-Type' => 'text/plain']),
                default => Http::response('Not found', 404, $html),
            };
        });
    }
}
