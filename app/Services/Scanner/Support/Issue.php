<?php

namespace App\Services\Scanner\Support;

use App\Enums\Confidence;
use App\Services\Scanner\Http\HttpExchange;

/**
 * A detection before it is deduplicated, sanitized and stored as a finding.
 */
final readonly class Issue
{
    /**
     * @param  string  $proof  Why the rule fired, readable by an operator
     * @param  string|null  $needle  Text in the response body to show as excerpt
     */
    public function __construct(
        public string $ruleCode,
        public ?HttpExchange $exchange,
        public string $proof,
        public ?string $parameter = null,
        public ?string $needle = null,
        public ?Confidence $confidence = null,
        public bool $includeBody = true,
    ) {}

    public function rule(): RuleDefinition
    {
        return RuleCatalog::get($this->ruleCode);
    }
}
