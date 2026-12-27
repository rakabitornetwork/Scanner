<?php

namespace App\Services;

use App\Models\Finding;
use App\Models\Scan;
use Illuminate\Database\Eloquent\Collection;

/**
 * Builds the exportable views of a scan. Contains sanitized evidence only.
 */
class ScanReport
{
    /**
     * @return Collection<int, Finding>
     */
    public function findings(Scan $scan): Collection
    {
        return $scan->findings()->with('endpoint')->mostSevereFirst()->get();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Scan $scan): array
    {
        return [
            'scan' => [
                'id' => $scan->id,
                'mode' => $scan->mode->value,
                'status' => $scan->status->value,
                'security_score' => $scan->security_score,
                'notice' => $scan->notice,
                'started_at' => $scan->started_at?->toIso8601String(),
                'finished_at' => $scan->finished_at?->toIso8601String(),
                'authorization_confirmed_by' => $scan->consent_by,
                'authorization_confirmed_at' => $scan->consent_at->toIso8601String(),
            ],
            'target' => ['name' => $scan->target->name, 'base_url' => $scan->target->base_url],
            'findings' => $this->findings($scan)->map(fn (Finding $finding): array => [
                'id' => $finding->id,
                'rule_code' => $finding->rule_code,
                'title' => $finding->title,
                'severity' => $finding->severity->value,
                'confidence' => $finding->confidence->value,
                'risk_score' => $finding->risk_score,
                'cwe' => $finding->cwe,
                'owasp' => $finding->owasp,
                'method' => $finding->endpoint->method,
                'url' => $finding->endpoint->display_url,
                'parameter' => $finding->parameter,
                'occurrences' => $finding->occurrences,
                'status' => $finding->status->value,
                'status_note' => $finding->status_note,
                'evidence' => $finding->evidence_sanitized,
                'remediation_md' => $finding->remediation_md,
                'fingerprint_hash' => $finding->fingerprint_hash,
            ])->all(),
        ];
    }

    /**
     * @return iterable<int, list<string>>
     */
    public function csvRows(Scan $scan): iterable
    {
        yield ['id', 'severity', 'risk_score', 'confidence', 'title', 'rule_code', 'cwe', 'owasp', 'method', 'url', 'parameter', 'occurrences', 'status', 'proof'];

        foreach ($this->findings($scan) as $finding) {
            yield array_map($this->escapeFormula(...), [
                (string) $finding->id,
                $finding->severity->value,
                (string) $finding->risk_score,
                $finding->confidence->value,
                $finding->title,
                $finding->rule_code,
                $finding->cwe,
                $finding->owasp,
                $finding->endpoint->method,
                $finding->endpoint->display_url,
                (string) $finding->parameter,
                (string) $finding->occurrences,
                $finding->status->value,
                $finding->evidence_sanitized['proof'] ?? '',
            ]);
        }
    }

    /**
     * Scanned sites control some values, so keep spreadsheets from running them as formulas.
     */
    private function escapeFormula(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
