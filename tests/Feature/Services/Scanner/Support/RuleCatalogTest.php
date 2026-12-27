<?php

namespace Tests\Feature\Services\Scanner\Support;

use App\Services\Scanner\Support\RuleCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RuleCatalogTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function ruleCodes(): array
    {
        return array_map(fn (string $code): array => [$code], array_combine(array_keys(RuleCatalog::all()), array_keys(RuleCatalog::all())));
    }

    #[DataProvider('ruleCodes')]
    public function test_rule_has_classification_and_concrete_remediation(string $code): void
    {
        $rule = RuleCatalog::get($code);

        $this->assertMatchesRegularExpression('/^CWE-\d+$/', $rule->cwe);
        $this->assertMatchesRegularExpression('/^A(0[1-9]|10):2025 /', $rule->owasp);
        $this->assertStringContainsString('```', $rule->remediationMarkdown());
    }
}
