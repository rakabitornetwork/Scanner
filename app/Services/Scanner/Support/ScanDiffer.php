<?php

namespace App\Services\Scanner\Support;

use App\Enums\FindingStatus;
use App\Enums\RuleKind;
use App\Enums\ScanMode;
use App\Enums\ScanStatus;
use App\Models\Finding;
use App\Models\Scan;
use Illuminate\Database\Eloquent\Collection;

class ScanDiffer
{
    /**
     * Compare a scan with an earlier one. Findings are only "resolved" when this scan
     * finished and really looked at the same rule and endpoint again.
     */
    public function compare(Scan $scan, ?Scan $baseline = null): ScanDiff
    {
        $baseline ??= $this->baselineFor($scan);
        $current = $scan->findings()->with('endpoint')->mostSevereFirst()->get();
        $previous = $baseline?->findings()->with('endpoint')->mostSevereFirst()->get() ?? new Collection;

        [$persisting, $new] = $current->partition(
            fn (Finding $finding): bool => $previous->contains('fingerprint_hash', $finding->fingerprint_hash),
        );
        $missing = $previous->whereNotIn('fingerprint_hash', $current->pluck('fingerprint_hash'));
        [$resolved, $untested] = $this->splitByCoverage($scan, $missing);

        return new ScanDiff($baseline, $new->values(), $persisting->values(), $resolved, $untested);
    }

    /**
     * Mark issues of earlier scans as fixed when this completed scan no longer finds them.
     */
    public function verifyFixes(Scan $scan): int
    {
        $openIssues = Finding::query()
            ->latestKnown()
            ->where('status', '!=', FindingStatus::Fixed)
            ->where('scan_id', '<', $scan->id)
            ->whereRelation('scan', 'target_id', $scan->target_id)
            ->with('endpoint')
            ->get();

        [$resolved] = $this->splitByCoverage($scan, $openIssues);

        return Finding::query()
            ->whereKey($resolved->modelKeys())
            ->update(['status' => FindingStatus::Fixed, 'verified_fixed_at' => now()]);
    }

    /**
     * Prefer the latest earlier scan that covered at least the same checks.
     */
    public function baselineFor(Scan $scan): ?Scan
    {
        $earlierScans = Scan::query()
            ->whereBelongsTo($scan->target)
            ->where('id', '<', $scan->id)
            ->whereIn('status', [ScanStatus::Completed, ScanStatus::Stopped])
            ->latest('id')
            ->get();

        return $earlierScans->first(fn (Scan $earlier): bool => $earlier->status === ScanStatus::Completed
            && in_array($earlier->mode, [$scan->mode, ScanMode::Full], true)) ?? $earlierScans->first();
    }

    /**
     * @param  Collection<int, Finding>  $findings
     * @return array{Collection<int, Finding>, Collection<int, Finding>}
     */
    private function splitByCoverage(Scan $scan, Collection $findings): array
    {
        $blockedStatuses = [401, 403, 406, 419, 429, 502, 503, 504];
        $testedKeys = $scan->endpoints()->whereNotNull('crawled_at')->whereNotNull('status_code')
            ->whereNotIn('status_code', $blockedStatuses)->pluck('params_hash')->flip();
        $probedKeys = $scan->endpoints()->whereNotNull('probed_at')->pluck('params_hash')->flip();

        $isConclusive = $scan->status === ScanStatus::Completed && $scan->endpoints()
            ->where('source', 'base')->whereNotIn('status_code', $blockedStatuses)->exists();

        [$covered, $uncovered] = $findings->partition(function (Finding $finding) use ($scan, $isConclusive, $testedKeys, $probedKeys): bool {
            $rule = RuleCatalog::get($finding->rule_code);

            if (! $isConclusive || ! $scan->mode->covers($rule->kind)) {
                return false;
            }

            return match ($rule->kind) {
                RuleKind::Exposure => true,
                RuleKind::Dom => false,
                RuleKind::Passive => $rule->siteWide || $testedKeys->has($finding->endpoint->params_hash),
                RuleKind::Probe => $probedKeys->has($finding->endpoint->params_hash),
            };
        });

        return [$covered->values(), $uncovered->values()];
    }
}
