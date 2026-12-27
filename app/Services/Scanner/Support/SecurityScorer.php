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
        $penalty = $scan->findings()
            ->whereNotIn('status', [FindingStatus::AcceptedRisk, FindingStatus::Fixed])
            ->get(['id', 'rule_code', 'severity', 'confidence'])
            ->groupBy('rule_code')
            ->sum(function (Collection $findings): float {
                $worst = $findings->max(fn (Finding $finding): float => $finding->severity->penalty() * $finding->confidence->weight());

                return $worst * min(1 + 0.1 * ($findings->count() - 1), 2);
            });

        return (int) max(0, round(100 - $penalty));
    }
}
