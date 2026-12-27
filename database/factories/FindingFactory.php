<?php

namespace Database\Factories;

use App\Enums\Confidence;
use App\Enums\FindingStatus;
use App\Enums\Severity;
use App\Models\Endpoint;
use App\Models\Finding;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Finding>
 */
class FindingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'endpoint_id' => Endpoint::factory(),
            'scan_id' => fn (array $attributes) => Endpoint::query()->findOrFail($attributes['endpoint_id'])->scan_id,
            'rule_code' => 'XSS_REFLECTED',
            'title' => 'Reflected Cross-Site Scripting (XSS)',
            'severity' => Severity::High,
            'confidence' => Confidence::High,
            'risk_score' => 8.0,
            'cwe' => 'CWE-79',
            'owasp' => 'A05:2025 Injection',
            'parameter' => 'q',
            'evidence_sanitized' => ['request' => 'GET / HTTP/1.1', 'response' => 'HTTP 200', 'proof' => 'Canary dipantulkan'],
            'remediation_md' => 'Lakukan output encoding.',
            'status' => FindingStatus::Open,
            'fingerprint_hash' => fake()->unique()->sha256(),
        ];
    }

    /**
     * Indicate that the finding is a site-wide missing header, detected passively.
     */
    public function missingCsp(): static
    {
        return $this->state(fn (array $attributes) => [
            'rule_code' => 'HDR_CSP_MISSING',
            'title' => 'Header Content-Security-Policy tidak ada',
            'severity' => Severity::Low,
            'risk_score' => 3.0,
            'cwe' => 'CWE-693',
            'owasp' => 'A02:2025 Security Misconfiguration',
            'parameter' => 'content-security-policy',
        ]);
    }
}
