<?php

namespace App\Services\Scanner\Support;

use App\Enums\FindingStatus;
use App\Models\Finding;
use App\Models\Scan;
use Illuminate\Support\Collection;

class SecurityScorer
{
    /**
     * Score from 0 (worst) to 100. Repeats of one rule add 10% each, up to double its penalty.
     * Accepted risks and verified fixes do not count.
     */
    public function score(Scan $scan): int
    {
        return $this->fromPenalties($scan->findings()
            ->whereNotIn('status', [FindingStatus::AcceptedRisk, FindingStatus::Fixed])
            ->get(['id', 'rule_code', 'severity', 'confidence'])
            ->groupBy('rule_code')
            ->map(fn (Collection $findings): Collection => $findings->map(
                fn (Finding $finding): float => $finding->severity->penalty() * $finding->confidence->weight(),
            )));
    }

    /**
     * Score issues that are not stored as findings.
     *
     * @param  list<Issue>  $issues
     */
    public function scoreIssues(array $issues): int
    {
        return $this->fromPenalties(collect($issues)
            ->groupBy(fn (Issue $issue): string => $issue->ruleCode)
            ->map(fn (Collection $group): Collection => $group->map(
                fn (Issue $issue): float => $issue->rule()->severity->penalty() * ($issue->confidence ?? $issue->rule()->confidence)->weight(),
            )));
    }

    /**
     * @param  Collection<string, Collection<int, float>>  $penaltiesByRule
     */
    private function fromPenalties(Collection $penaltiesByRule): int
    {
        $penalty = $penaltiesByRule->sum(fn (Collection $penalties): float => $penalties->max() * min(1 + 0.1 * ($penalties->count() - 1), 2));

        return (int) max(0, round(100 - $penalty));
    }
}
