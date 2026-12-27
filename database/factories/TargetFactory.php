<?php

namespace Database\Factories;

use App\Models\Target;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Target>
 */
class TargetFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'base_url' => 'https://'.fake()->unique()->domainWord().'.example.com/',
            'scope_regex' => null,
            'auth_encrypted' => null,
            'lab_mode' => false,
        ];
    }

    /**
     * Indicate that ownership of the target has been verified.
     */
    public function verified(): static
    {
        return $this->afterCreating(function (Target $target): void {
            $target->forceFill(['verified_at' => now(), 'verification_method' => 'dns'])->save();
        });
    }

    /**
     * Indicate that the target is a local lab application.
     */
    public function lab(): static
    {
        return $this->state(fn (array $attributes) => ['lab_mode' => true]);
    }
}
