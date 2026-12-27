<?php

namespace Tests\Feature\Http\Controllers\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class SessionControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_valid_credentials_log_the_operator_in_and_are_audited(): void
    {
        $user = User::factory()->create(['password' => 'Rahasia-12345']);

        $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'Rahasia-12345']);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('audit_logs', ['action' => 'login.success', 'user_email' => $user->email]);
    }

    public function test_wrong_password_is_rejected_and_audited(): void
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'salah']);

        $response->assertInvalid(['email' => 'Email atau kata sandi tidak cocok.']);
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'login.failed', 'user_email' => $user->email]);
    }

    public function test_login_is_throttled_after_five_attempts(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->post(route('login.store'), ['email' => 'a@example.com', 'password' => 'x']);
        }

        $this->post(route('login.store'), ['email' => 'a@example.com', 'password' => 'x'])->assertTooManyRequests();
    }

    public function test_temporary_password_has_to_be_changed_before_anything_else(): void
    {
        $user = User::factory()->create(['must_change_password' => true, 'password' => 'Sementara-123']);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('password.edit'));
        $response = $this->actingAs($user)->put(route('password.update'), [
            'current_password' => 'Sementara-123',
            'password' => 'Baru-Sekali-456',
            'password_confirmation' => 'Baru-Sekali-456',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertFalse($user->refresh()->must_change_password);
    }

    public function test_weak_new_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => 'Sementara-123']);

        $response = $this->actingAs($user)->put(route('password.update'), [
            'current_password' => 'Sementara-123',
            'password' => 'pendek',
            'password_confirmation' => 'pendek',
        ]);

        $response->assertInvalid(['password' => 'minimal 12 karakter']);
    }

    public function test_pages_carry_security_headers(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk()->assertHeader('X-Frame-Options', 'DENY');
        $this->assertStringContainsString("frame-ancestors 'none'", (string) $response->headers->get('Content-Security-Policy'));
    }
}
