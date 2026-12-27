<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use App\Services\Scanner\Http\HostResolver;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fakes\FakeHostResolver;
use Tests\TestCase;

class TargetControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{array<string, string>, string, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'scope pattern' => [['scope_regex' => '/shop/('], 'scope_regex', 'bukan ekspresi reguler'],
            'header line' => [['auth_headers' => 'tanpa titik dua'], 'auth_headers', 'satu header per baris'],
            'host header' => [['auth_headers' => 'Host: internal'], 'auth_headers', 'tidak diizinkan'],
            'cookie with line break' => [['auth_cookie' => "a=b\r\nX: y"], 'auth_cookie', 'tidak valid'],
            'scheme' => [['base_url' => 'ftp://app.example.com/'], 'base_url', 'http atau https'],
            'start URL on another host' => [['start_urls' => "/portal\nhttps://elsewhere.example.org/"], 'start_urls', 'elsewhere.example.org'],
            'start URL outside the scope pattern' => [['scope_regex' => '/app/', 'start_urls' => '/portal'], 'start_urls', '/portal'],
            'start URL that logs out' => [['start_urls' => '/logout'], 'start_urls', 'logout'],
            'lab profile while lab mode is off' => [['lab_mode' => '1'], 'lab_mode', 'halaman Pengaturan'],
        ];
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('targets.index'))->assertRedirect(route('login'));
        $this->post(route('targets.store'), [])->assertRedirect(route('login'));
    }

    public function test_creates_unverified_target_with_encrypted_credentials(): void
    {
        $response = $this->actingAs(User::factory()->create())->post(route('targets.store'), $this->input([
            'auth_cookie' => 'sid=plain-secret',
            'auth_headers' => 'X-Api-Key: header-secret',
        ]));

        $target = Target::sole();
        $response->assertRedirect(route('targets.show', $target));
        $this->assertFalse($target->isAuthorizedForScanning());
        $this->assertSame(['cookie' => 'sid=plain-secret', 'headers' => ['X-Api-Key' => 'header-secret']], $target->auth_encrypted);
        $this->assertStringNotContainsString('secret', (string) DB::table('targets')->value('auth_encrypted'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'target.created', 'target_id' => $target->id]);
    }

    public function test_stores_start_urls_and_shows_them_in_the_form(): void
    {
        $this->actingAs(User::factory()->create())->post(route('targets.store'), $this->input([
            'start_urls' => "/portal\r\n\r\n /vpn?id=1 \r\n/portal",
        ]))->assertValid();

        $target = Target::sole();
        $this->assertSame(['/portal', '/vpn?id=1'], $target->start_urls);
        $this->get(route('targets.edit', $target))->assertOk()->assertSee("/portal\n/vpn?id=1</textarea>", false);
    }

    /**
     * @param  array<string, string>  $input
     */
    #[DataProvider('invalidInput')]
    public function test_rejects_invalid_input(array $input, string $field, string $message): void
    {
        $response = $this->actingAs(User::factory()->create())->post(route('targets.store'), $this->input($input));

        $response->assertInvalid([$field => $message]);
        $this->assertDatabaseEmpty('targets');
    }

    public function test_rejects_target_that_resolves_to_a_private_address(): void
    {
        $this->app->instance(HostResolver::class, new FakeHostResolver(['app.example.com' => ['10.0.0.8']]));

        $response = $this->actingAs(User::factory()->create())->post(route('targets.store'), $this->input());

        $response->assertInvalid(['base_url' => 'loopback/privat']);
    }

    public function test_lab_target_on_loopback_is_accepted_and_ready_when_lab_mode_is_on(): void
    {
        config(['scanner.lab_mode' => true]);

        $this->actingAs(User::factory()->create())
            ->post(route('targets.store'), $this->input(['base_url' => 'http://127.0.0.1:8080', 'lab_mode' => '1']))
            ->assertValid();

        $this->assertTrue(Target::sole()->isAuthorizedForScanning());
    }

    public function test_changing_the_host_revokes_verification_and_drops_credentials(): void
    {
        $target = Target::factory()->verified()->create(['base_url' => 'https://app.example.com/', 'auth_encrypted' => ['cookie' => 'sid=1']]);

        $this->actingAs(User::factory()->create())
            ->put(route('targets.update', $target), $this->input(['base_url' => 'https://other.example.com/']))
            ->assertRedirect(route('targets.show', $target));

        $this->assertNull($target->refresh()->verified_at);
        $this->assertNull($target->auth_encrypted);
    }

    public function test_renaming_keeps_verification_and_credentials(): void
    {
        $target = Target::factory()->verified()->create(['base_url' => 'https://app.example.com/', 'auth_encrypted' => ['cookie' => 'sid=1']]);

        $this->actingAs(User::factory()->create())->put(route('targets.update', $target), $this->input(['name' => 'Baru']));

        $this->assertTrue($target->refresh()->isOwnershipVerified());
        $this->assertSame(['cookie' => 'sid=1'], $target->auth_encrypted);
    }

    public function test_target_with_active_scan_cannot_be_deleted(): void
    {
        $target = Scan::factory()->running()->create()->target;

        $this->actingAs(User::factory()->create())->delete(route('targets.destroy', $target))->assertSessionHas('error');

        $this->assertModelExists($target);
    }

    public function test_deleting_a_target_keeps_its_audit_trail(): void
    {
        $target = Target::factory()->create(['name' => 'Toko Lama']);

        $this->actingAs(User::factory()->create())->delete(route('targets.destroy', $target))->assertRedirect(route('targets.index'));

        $this->assertModelMissing($target);
        $this->get(route('audit-logs.index'))->assertOk()->assertSee('target.deleted')->assertSee('Toko Lama');
    }

    public function test_pages_never_show_stored_credentials(): void
    {
        $target = Target::factory()->create(['auth_encrypted' => ['cookie' => 'sid=plain-secret']]);
        $this->actingAs(User::factory()->create());

        $this->get(route('targets.show', $target))->assertOk()->assertDontSee('plain-secret')->assertSee($target->verification_token);
        $this->get(route('targets.edit', $target))->assertOk()->assertDontSee('plain-secret');
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function input(array $overrides = []): array
    {
        return ['name' => 'Toko', 'base_url' => 'https://app.example.com', ...$overrides];
    }
}
