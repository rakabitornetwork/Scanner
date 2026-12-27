<?php

namespace App\Http\Controllers;

use App\Enums\RetestStatus;
use App\Jobs\RetestFindingJob;
use App\Models\Finding;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;

class FindingRetestController extends Controller
{
    public function store(Finding $finding, AuditLogger $auditLogger): RedirectResponse
    {
        if (! $finding->scan->target->isAuthorizedForScanning()) {
            return back()->with('error', 'Kepemilikan target harus terverifikasi sebelum re-test.');
        }

        if ($finding->retest_status === RetestStatus::Queued) {
            return back()->with('error', 'Re-test untuk temuan ini masih dalam antrean.');
        }

        $finding->update(['retest_status' => RetestStatus::Queued, 'retest_message' => null]);
        RetestFindingJob::dispatch($finding);
        $auditLogger->record('finding.retest', $finding->scan->target, ['finding_id' => $finding->id, 'rule' => $finding->rule_code]);

        return back()->with('success', 'Re-test masuk antrean.');
    }
}
