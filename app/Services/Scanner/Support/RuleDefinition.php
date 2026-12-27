<?php

namespace App\Services\Scanner\Support;

use App\Enums\Confidence;
use App\Enums\RuleKind;
use App\Enums\Severity;
use Illuminate\Support\Facades\File;

final readonly class RuleDefinition
{
    public function __construct(
        public string $code,
        public string $title,
        public Severity $severity,
        public Confidence $confidence,
        public string $cwe,
        public string $owasp,
        public RuleKind $kind,
        public string $remediation,
        public bool $siteWide = false,
    ) {}

    public function remediationMarkdown(): string
    {
        return File::get(resource_path("remediation/{$this->remediation}.md"));
    }

    public function riskScore(Confidence $confidence): float
    {
        return round($this->severity->baseScore() * $confidence->weight(), 1);
    }
}
