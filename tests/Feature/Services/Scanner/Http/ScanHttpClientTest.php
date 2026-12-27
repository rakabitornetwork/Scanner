<?php

namespace Tests\Feature\Services\Scanner\Http;

use App\Exceptions\Scanner\BlockedAddressException;
use App\Exceptions\Scanner\OutOfScopeException;
use App\Exceptions\Scanner\RequestFailedException;
use App\Models\Target;
use App\Services\Scanner\Http\HostResolver;
use App\Services\Scanner\Http\ScanHttpClient;
use App\Services\Scanner\Http\ScanHttpClientFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Fakes\FakeHostResolver;
use Tests\TestCase;

class ScanHttpClientTest extends TestCase
{
    public function test_never_contacts_a_url_outside_the_scope(): void
    {
        Http::fake(['*' => Http::response('ok')]);

        $this->assertThrows(fn () => $this->client()->get('https://other.example.com/'), OutOfScopeException::class);

        Http::assertNothingSent();
    }

    public function test_never_contacts_a_host_that_resolves_to_a_private_address(): void
    {
        Http::fake(['*' => Http::response('ok')]);
        $this->app->instance(HostResolver::class, new FakeHostResolver(['app.example.com' => ['169.254.169.254']]));

        $this->assertThrows(fn () => $this->client()->get('https://app.example.com/'), BlockedAddressException::class);

        Http::assertNothingSent();
    }

    public function test_returns_redirect_without_following_it(): void
    {
        Http::fake(['https://app.example.com/' => Http::response('', 302, ['Location' => 'http://169.254.169.254/'])]);

        $exchange = $this->client()->get('https://app.example.com/');

        $this->assertTrue($exchange->isRedirect());
        Http::assertSentCount(1);
    }

    public function test_sends_credentials_over_https_but_not_over_http(): void
    {
        Http::fake(['*' => Http::response('ok')]);
        $client = $this->client(['auth_encrypted' => ['cookie' => 'sid=1', 'bearer' => 'tok', 'headers' => ['X-Key' => 'k']]]);

        $client->get('https://app.example.com/a');
        $client->get('http://app.example.com/b');

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://app.example.com/a'
            && $request->hasHeader('Cookie', 'sid=1') && $request->hasHeader('Authorization', 'Bearer tok') && $request->hasHeader('X-Key', 'k'));
        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://app.example.com/b'
            && ! $request->hasHeader('Cookie') && ! $request->hasHeader('Authorization') && ! $request->hasHeader('X-Key'));
    }

    public function test_withholds_credentials_when_the_certificate_is_not_trusted(): void
    {
        Http::fake(['*' => Http::response('ok')]);
        $client = $this->client(['auth_encrypted' => ['cookie' => 'sid=1']]);
        $client->distrustTls();

        $client->get('https://app.example.com/');

        Http::assertSent(fn (Request $request): bool => ! $request->hasHeader('Cookie'));
    }

    public function test_spaces_out_requests_to_the_same_host(): void
    {
        config(['scanner.http.requests_per_second' => 2]);
        Http::fake(['*' => Http::response('ok')]);
        $client = $this->client();

        $client->get('https://app.example.com/1');
        $client->get('https://app.example.com/2');

        Sleep::assertSleptTimes(1);
    }

    public function test_reports_connection_problem_as_failed_request(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        $this->expectException(RequestFailedException::class);

        $this->client()->get('https://app.example.com/');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function client(array $attributes = []): ScanHttpClient
    {
        return $this->app->make(ScanHttpClientFactory::class)
            ->make(Target::factory()->make(['base_url' => 'https://app.example.com/', ...$attributes]));
    }
}
