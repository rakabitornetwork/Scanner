<?php

namespace App\Http\Controllers;

use App\Enums\ScanAction;
use App\Models\Scan;
use App\Services\AuditLogger;
use App\Services\Scanner\ScanLifecycle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ScanStateController extends Controller
{
    public function show(Scan $scan): JsonResponse
    {
        return response()->json([
            'status' => $scan->status->value,
            'status_label' => $scan->status->label(),
            'phase_label' => $scan->phase->label(),
            'progress' => $scan->progress,
            'requests' => $scan->requests_count,
            'findings' => $scan->findings()->count(),
            'endpoints' => $scan->endpoints()->count(),
            'finished' => $scan->status->isFinished(),
        ]);
    }

    public function update(Request $request, Scan $scan, ScanLifecycle $lifecycle, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate(['action' => ['required', Rule::enum(ScanAction::class)]]);
        $action = ScanAction::from($validated['action']);

        if (! $lifecycle->apply($scan, $action)) {
            return back()->with('error', "Tindakan \"{$action->label()}\" tidak berlaku untuk scan berstatus {$scan->status->label()}.");
        }

        $auditLogger->record("scan.{$action->value}", $scan->target, ['scan_id' => $scan->id]);

        return back()->with('success', "Tindakan \"{$action->label()}\" diterapkan.");
    }
}
