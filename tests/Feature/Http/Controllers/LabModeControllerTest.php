<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Target;
use App\Models\User;
use App\Services\Scanner\LabMode;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class LabModeControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guests_cannot_change_lab_mode(): void
    {
        $this->put(route('lab-mode.update'), ['enabled' => '1'])->assertRedirect(route('login'));

        $this->assertDatabaseEmpty('settings');
    }

    public function test_enabling_with_the_password_authorizes_lab_targets_and_is_audited(): void
    {
        $user = User::factory()->create(['password' => 'Rahasia-12345']);
        $target = Target::factory()->lab()->create();

        $response = $this->actingAs($user)->put(route('lab-mode.update'), ['enabled' => '1', 'current_password' => 'Rahasia-12345']);

        $response->assertRedirect(route('lab-mode.edit'));
        $this->assertTrue($target->isAuthorizedForScanning());
        $this->assertDatabaseHas('audit_logs', ['action' => 'lab_mode.enabled', 'user_email' => $user->email]);
    }

    public function test_enabling_is_refused_without_the_correct_password(): void
    {
        $this->actingAs(User::factory()->create());

        $this->put(route('lab-mode.update'), ['enabled' => '1'])->assertInvalid(['current_password' => 'wajib diisi']);
        $this->put(route('lab-mode.update'), ['enabled' => '1', 'current_password' => 'salah'])->assertInvalid(['current_password' => 'salah']);

        $this->assertFalse($this->app->make(LabMode::class)->isEnabled());
    }

    public function test_disabling_needs_no_password_and_overrides_the_environment(): void
    {
        config(['scanner.lab_mode' => true]);
        $target = Target::factory()->lab()->create();

        $this->actingAs(User::factory()->create())->put(route('lab-mode.update'), ['enabled' => '0'])->assertValid();

        $this->assertFalse($target->isAuthorizedForScanning());
        $this->assertDatabaseHas('audit_logs', ['action' => 'lab_mode.disabled']);
    }

    public function test_target_form_offers_the_lab_profile_only_while_lab_mode_is_on(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('targets.create'))->assertOk()->assertDontSee('name="lab_mode"', false)->assertSee(route('lab-mode.edit'));
        $this->app->make(LabMode::class)->set(true);
        $this->get(route('targets.create'))->assertOk()->assertSee('name="lab_mode"', false);
        $this->get(route('lab-mode.edit'))->assertOk()->assertSee('Nonaktifkan mode lab');
    }
}
