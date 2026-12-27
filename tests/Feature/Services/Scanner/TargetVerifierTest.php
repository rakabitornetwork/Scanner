<?php

namespace Tests\Feature\Services\Scanner;

use App\Models\Target;
use App\Services\Scanner\Http\HostResolver;
use App\Services\Scanner\TargetVerifier;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Fakes\FakeHostResolver;
use Tests\TestCase;

class TargetVerifierTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string FILE = 'https://app.example.com/.well-known/webvulnscanner-verification.txt';

    public function test_accepts_dns_txt_record(): void
    {
        $target = $this->target();
        $this->app->instance(HostResolver::class, new FakeHostResolver(txtRecords: [
            '_webvulnscanner.app.example.com' => ['webvulnscanner-verification='.$target->verification_token],
        ]));

        $this->assertTrue($this->app->make(TargetVerifier::class)->verify($target));
        $this->assertSame('dns', $target->refresh()->verification_method);
        $this->assertTrue($target->isAuthorizedForScanning());
    }

    public function test_accepts_file_and_sends_no_credentials_to_the_unverified_host(): void
    {
        $target = $this->target(['auth_encrypted' => ['cookie' => 'sid=secret'], 'scope_regex' => '/app/']);
        Http::fake([self::FILE => Http::response("webvulnscanner-verification={$target->verification_token}\n")]);

        $this->assertTrue($this->app->make(TargetVerifier::class)->verify($target));
        Http::assertSent(fn (Request $request): bool => ! $request->hasHeader('Cookie'));
    }

    public function test_rejects_page_that_merely_contains_the_token(): void
    {
        $target = $this->target();
        Http::fake([self::FILE => Http::response("<p>404: webvulnscanner-verification={$target->verification_token}</p>")]);

        $this->assertFalse($this->app->make(TargetVerifier::class)->verify($target));
        $this->assertNull($target->refresh()->verified_at);
    }

    public function test_rejects_redirected_file(): void
    {
        Http::fake([self::FILE => Http::response('', 302, ['Location' => 'https://attacker.example.org/token.txt'])]);

        $this->assertFalse($this->app->make(TargetVerifier::class)->verify($this->target()));
        Http::assertSentCount(1);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function target(array $attributes = []): Target
    {
        return Target::factory()->create(['base_url' => 'https://app.example.com/', ...$attributes]);
    }
}
