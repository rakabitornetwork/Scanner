<?php

namespace Database\Factories;

use App\Models\Endpoint;
use App\Models\Scan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Endpoint>
 */
class EndpointFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'scan_id' => Scan::factory(),
            'method' => 'GET',
            'url' => 'https://app.example.com/'.fake()->unique()->slug(2),
            'params_hash' => fake()->unique()->sha256(),
            'params' => [],
            'source' => 'link',
            'depth' => 0,
            'status_code' => 200,
            'crawled_at' => now(),
        ];
    }
}
