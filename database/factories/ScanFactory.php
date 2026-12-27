<?php

namespace Database\Factories;

use App\Enums\ScanMode;
use App\Enums\ScanPhase;
use App\Enums\ScanStatus;
use App\Models\Scan;
use App\Models\Target;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Scan>
 */
class ScanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'target_id' => Target::factory()->verified(),
            'mode' => ScanMode::Passive,
            'status' => ScanStatus::Queued,
            'phase' => ScanPhase::Preflight,
            'run_token' => Str::random(40),
            'consent_by' => 'operator@example.com',
            'consent_ip' => '203.0.113.10',
            'consent_at' => now(),
        ];
    }

    /**
     * Indicate that the scan uses the full mode.
     */
    public function full(): static
    {
        return $this->state(fn (array $attributes) => ['mode' => ScanMode::Full]);
    }

    /**
     * Indicate that the scan is currently running.
     */
    public function running(): static
    {
        return $this->state(fn (array $attributes) => ['status' => ScanStatus::Running, 'started_at' => now()]);
    }

    /**
     * Indicate that the scan has been completed.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ScanStatus::Completed,
            'phase' => ScanPhase::Finalize,
            'progress' => 100,
            'security_score' => 80,
            'started_at' => now()->subMinutes(5),
            'finished_at' => now(),
        ]);
    }
}
