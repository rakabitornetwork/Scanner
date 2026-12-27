<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use App\Services\Scanner\Http\HostResolver;
use App\Services\Scanner\Passive\TlsInspector;
use App\Services\Scanner\Passive\TlsReport;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fakes\FakeHostResolver;
use Tests\TestCase;

class QuickCheckControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const array SECURE_HEADERS = [
        'Content-Type' => 'text/html',
        'Content-Security-Policy' => "default-src 'self'; frame-ancestors 'none'",
        'Strict-Transport-Security' => 'max-age=31536000',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'same-origin',
        'Permissions-Policy' => 'camera=()',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeTls();
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function refusedInput(): array
    {
        return [
            'empty' => ['', 'wajib diisi'],
            'array' => [['example.com'], ''],
            'other scheme' => ['ftp://example.com', 'tanpa port khusus'],
            'custom port' => ['https://example.com:8443', 'tanpa port khusus'],
            'credentials' => ['https://user:pass@example.com', 'tanpa port khusus'],
            'loopback' => ['http://127.0.0.1', 'tidak dapat diperiksa'],
            'cloud metadata' => ['http://169.254.169.254', 'tidak dapat diperiksa'],
            'name that resolves to a private address' => ['intranet.example.com', 'tidak dapat diperiksa'],
        ];
    }

    public function test_guest_checks_a_site_and_sees_findings_without_creating_a_target(): void
    {
        Http::fake([
            'https://example.com/' => Http::response('<p>Halo</p>', 200, ['Server' => 'nginx/1.18.0'] + self::SECURE_HEADERS),
            'http://example.com/' => $this->httpsRedirect(),
        ]);

        $response = $this->post(route('quick-check.store'), ['url' => 'Example.com']);

        $response->assertRedirect(route('quick-check.create', ['situs' => 'https://example.com/']));
        $this->followRedirects($response)
            ->assertOk()
            ->assertSee('Temuan (1)')
            ->assertSee('Versi perangkat lunak server terekspos')
            ->assertSeeInOrder(['Skor Cek Cepat', '97', '/100', 'Sangat baik']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'quick_check.run', 'user_email' => null, 'ip_address' => '127.0.0.1']);
        $this->assertSame(0, Target::count() + Scan::count());
    }

    public function test_drops_path_and_query_so_no_payload_reaches_the_site(): void
    {
        $this->fakeSecureSite();

        $this->post(route('quick-check.store'), ['url' => "https://example.com/item?id=1' OR 1=1--"]);

        Http::assertSentCount(2);
        Http::assertNotSent(fn (Request $request): bool => ! in_array($request->url(), ['https://example.com/', 'http://example.com/'], true)
            || $request->method() !== 'GET' || $request->hasHeader('Cookie'));
    }

    #[DataProvider('refusedInput')]
    public function test_refuses_input_without_contacting_anything(mixed $url, string $message): void
    {
        Http::fake();
        $this->app->instance(HostResolver::class, new FakeHostResolver(['intranet.example.com' => ['10.0.0.5']]));

        $this->post(route('quick-check.store'), ['url' => $url])->assertSessionHasErrors('url');

        $error = session('errors')->first('url');
        $this->assertStringContainsString($message, $error);
        $this->assertStringNotContainsString('10.0.0.5', $error);
        Http::assertNothingSent();
    }

    public function test_private_addresses_stay_blocked_while_lab_mode_is_on(): void
    {
        config(['scanner.lab_mode' => true]);
        Http::fake();

        $this->post(route('quick-check.store'), ['url' => 'http://192.168.1.1'])->assertSessionHasErrors('url');

        Http::assertNothingSent();
    }

    public function test_follows_redirect_to_www_but_not_to_another_site(): void
    {
        Http::fake([
            'https://example.com/' => Http::response('', 301, ['Location' => 'https://www.example.com/']),
            'https://www.example.com/' => Http::response('', 302, ['Location' => 'https://victim.example.org/?id=payload']),
            'http://www.example.com/' => $this->httpsRedirect(),
        ]);

        $this->followingRedirects()->post(route('quick-check.store'), ['url' => 'example.com'])
            ->assertSee('https://www.example.com/')
            ->assertSee('tidak diikuti')
            ->assertSee('Tidak dinilai');

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'victim'));
    }

    public function test_blocks_redirect_to_a_private_address(): void
    {
        $this->app->instance(HostResolver::class, new FakeHostResolver(['www.example.com' => ['127.0.0.1']]));
        Http::fake(['https://example.com/' => Http::response('', 301, ['Location' => 'https://www.example.com/'])]);

        $this->followingRedirects()->post(route('quick-check.store'), ['url' => 'example.com'])
            ->assertSee('Situs tidak dapat dihubungi')
            ->assertDontSee('127.0.0.1');

        Http::assertSentCount(1);
    }

    public function test_stops_after_three_redirects(): void
    {
        Http::fake([
            'https://example.com/*' => Http::response('', 302, ['Location' => '/lagi']),
            'http://example.com/' => $this->httpsRedirect(),
        ]);

        $this->post(route('quick-check.store'), ['url' => 'example.com'])->assertRedirect();

        Http::assertSentCount(5);
    }

    public function test_does_not_score_a_site_that_refuses_the_request(): void
    {
        Http::fake([
            'https://example.com/' => Http::response('Forbidden', 403),
            'http://example.com/' => $this->httpsRedirect(),
        ]);

        $this->followingRedirects()->post(route('quick-check.store'), ['url' => 'example.com'])
            ->assertSee('HTTP 403')
            ->assertSee('Tidak dinilai');
    }

    public function test_reports_tls_problems(): void
    {
        $this->fakeTls(new TlsReport('certificate verify failed', now()->addYear()->toImmutable(), null, ['TLS 1.0']));
        $this->fakeSecureSite();

        $this->followingRedirects()->post(route('quick-check.store'), ['url' => 'example.com'])
            ->assertSeeInOrder(['Sertifikat TLS tidak valid', 'Server menerima TLS 1.0/1.1']);
    }

    public function test_shows_a_friendly_error_when_the_site_is_unreachable(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28 at 93.184.215.14'));

        $this->followingRedirects()->post(route('quick-check.store'), ['url' => 'example.com'])
            ->assertSee('Situs tidak dapat dihubungi')
            ->assertDontSee('cURL error');
    }

    public function test_reuses_the_result_for_ten_minutes(): void
    {
        $this->freezeTime();
        $this->fakeSecureSite();

        $this->post(route('quick-check.store'), ['url' => 'example.com']);
        $this->post(route('quick-check.store'), ['url' => 'https://example.com/halaman']);
        Http::assertSentCount(2);

        $this->travel(601)->seconds();
        $this->post(route('quick-check.store'), ['url' => 'example.com']);
        Http::assertSentCount(4);
    }

    public function test_opening_a_result_link_never_contacts_the_site(): void
    {
        Http::fake();

        $this->get(route('quick-check.create', ['situs' => 'example.com']))->assertOk()->assertSee('belum ada atau sudah kedaluwarsa');
        $this->get('/cek-cepat?situs[]=example.com')->assertOk();

        Http::assertNothingSent();
    }

    public function test_escapes_content_controlled_by_the_checked_site(): void
    {
        Http::fake([
            'https://example.com/' => Http::response('', 200, ['Server' => '<script>alert(1)</script>/1.0'] + self::SECURE_HEADERS),
            'http://example.com/' => $this->httpsRedirect(),
        ]);

        $this->followingRedirects()->post(route('quick-check.store'), ['url' => 'example.com'])
            ->assertSee('<script>alert(1)</script>/1.0')
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_limits_checks_per_visitor(): void
    {
        config(['scanner.quick_check.per_minute' => 1]);
        $this->fakeSecureSite();

        $this->post(route('quick-check.store'), ['url' => 'example.com']);
        $this->post(route('quick-check.store'), ['url' => 'example.org'])->assertSessionHas('error', 'Batas pemeriksaan tercapai. Coba lagi nanti.');

        Http::assertSentCount(2);
    }

    public function test_limits_checks_of_all_visitors_together(): void
    {
        config(['scanner.quick_check.global_per_hour' => 1]);
        $this->fakeSecureSite();

        $this->post(route('quick-check.store'), ['url' => 'example.com']);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->post(route('quick-check.store'), ['url' => 'example.org'])
            ->assertSessionHas('error');

        Http::assertSentCount(2);
    }

    public function test_refuses_new_checks_while_all_slots_are_busy(): void
    {
        config(['scanner.quick_check.concurrent' => 1]);
        Http::fake();
        Cache::lock('scanner:quick-check:slot:1', 60)->get();

        $this->post(route('quick-check.store'), ['url' => 'example.com'])->assertSessionHas('error', 'Pemeriksaan sedang ramai. Coba lagi sebentar lagi.');

        Http::assertNothingSent();
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_records_the_visitor_address_from_a_trusted_proxy_only(): void
    {
        $this->fakeSecureSite();
        $headers = ['X-Forwarded-For' => '198.51.100.7'];

        $this->post(route('quick-check.store'), ['url' => 'example.com'], $headers);
        $this->assertDatabaseHas('audit_logs', ['ip_address' => '127.0.0.1']);

        Cache::flush();
        config(['trustedproxy.proxies' => '127.0.0.1']);
        $this->post(route('quick-check.store'), ['url' => 'example.com'], $headers);
        $this->assertDatabaseHas('audit_logs', ['ip_address' => '198.51.100.7']);
    }

    public function test_returns_404_and_hides_the_link_when_disabled(): void
    {
        config(['scanner.quick_check.enabled' => false]);

        $this->get(route('quick-check.create'))->assertNotFound();
        $this->post(route('quick-check.store'), ['url' => 'example.com'])->assertNotFound();
        $this->get(route('login'))->assertOk()->assertDontSee('Cek Cepat');
    }

    public function test_signed_in_users_are_sent_to_the_dashboard_and_see_no_link(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->create());

        $this->get(route('quick-check.create'))->assertRedirect(route('dashboard'));
        $this->post(route('quick-check.store'), ['url' => 'example.com'])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Cek Cepat');

        Http::assertNothingSent();
    }

    public function test_full_scans_still_require_verified_ownership(): void
    {
        $target = Target::factory()->create(['base_url' => 'https://example.com/', 'verified_at' => null]);

        $this->post(route('targets.scans.store', $target))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->post(route('targets.scans.store', $target), ['mode' => 'passive', 'consent' => '1']);

        $this->assertDatabaseCount('scans', 0);
    }

    private function fakeSecureSite(): void
    {
        Http::fake([
            'https://example.com/' => Http::response('<p>Halo</p>', 200, self::SECURE_HEADERS),
            'http://example.com/' => $this->httpsRedirect(),
        ]);
    }

    private function httpsRedirect(): mixed
    {
        return Http::response('', 301, ['Location' => 'https://example.com/']);
    }

    /**
     * The real inspector opens sockets, which Http::fake() cannot intercept.
     */
    private function fakeTls(?TlsReport $report = null): void
    {
        $this->mock(TlsInspector::class)->allows('inspect')->andReturn($report ?? new TlsReport(null, now()->addYear()->toImmutable(), 'CA', []));
    }
}
