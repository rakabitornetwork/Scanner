<?php

namespace App\Services\Scanner\Support;

use App\Enums\Confidence;
use App\Enums\FindingStatus;
use App\Models\Endpoint;
use App\Models\Finding;
use App\Models\Scan;
use Illuminate\Support\Facades\DB;

/**
 * Stores issues as findings, merging repeats of the same rule, endpoint and parameter.
 */
class FindingRecorder
{
    public function record(Scan $scan, Endpoint $endpoint, Issue $issue): Finding
    {
        $rule = $issue->rule();
        $confidence = $issue->confidence ?? $rule->confidence;
        $fingerprint = $this->fingerprint($scan->target_id, $endpoint, $issue);

        return DB::transaction(function () use ($scan, $endpoint, $issue, $rule, $confidence, $fingerprint): Finding {
            $existing = $scan->findings()->firstWhere('fingerprint_hash', $fingerprint);

            if ($existing !== null) {
                return $this->merge($existing, $endpoint, $rule, $confidence);
            }

            $previous = Finding::query()
                ->where('fingerprint_hash', $fingerprint)
                ->where('scan_id', '!=', $scan->id)
                ->latest('id')
                ->first();
            $keepsStatus = in_array($previous?->status, [FindingStatus::InProgress, FindingStatus::AcceptedRisk], true);

            return $scan->findings()->create([
                'endpoint_id' => $endpoint->id,
                'rule_code' => $rule->code,
                'title' => $rule->title,
                'severity' => $rule->severity,
                'confidence' => $confidence,
                'risk_score' => $rule->riskScore($confidence),
                'cwe' => $rule->cwe,
                'owasp' => $rule->owasp,
                'parameter' => $issue->parameter,
                'evidence_sanitized' => EvidenceSanitizer::forCredentials($scan->target->auth_encrypted ?? [])->evidence($issue),
                'remediation_md' => $rule->remediationMarkdown(),
                'status' => $keepsStatus ? $previous->status : FindingStatus::Open,
                'status_note' => $keepsStatus ? $previous->status_note : null,
                'fingerprint_hash' => $fingerprint,
            ]);
        });
    }

    /**
     * Identity of an issue within a target: endpoint + parameter + rule code. Site-wide rules ignore the endpoint.
     */
    public function fingerprint(int $targetId, Endpoint $endpoint, Issue $issue): string
    {
        $location = $issue->rule()->siteWide ? '*' : $endpoint->method.' '.UrlKey::path($endpoint->url);

        return hash('sha256', implode('|', [$targetId, $location, $issue->parameter ?? '', $issue->ruleCode]));
    }

    private function merge(Finding $finding, Endpoint $endpoint, RuleDefinition $rule, Confidence $confidence): Finding
    {
        if ($finding->endpoint_id !== $endpoint->id) {
            $finding->occurrences++;
        }

        if ($confidence->weight() > $finding->confidence->weight()) {
            $finding->confidence = $confidence;
            $finding->risk_score = $rule->riskScore($confidence);
        }

        $finding->save();

        return $finding;
    }
}
