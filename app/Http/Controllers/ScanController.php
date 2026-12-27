<?php

namespace App\Http\Controllers;

use App\Enums\ScanMode;
use App\Enums\ScanStatus;
use App\Enums\Severity;
use App\Http\Requests\StoreScanRequest;
use App\Models\Scan;
use App\Models\Target;
use App\Services\AuditLogger;
use App\Services\Scanner\ScanLifecycle;
use App\Services\Scanner\Support\ScanDiffer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ScanController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(ScanStatus::class)],
            'mode' => ['nullable', Rule::enum(ScanMode::class)],
        ]);

        return view('scans.index', [
            'scans' => Scan::with('target')->withCount('findings')
                ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
                ->when($filters['mode'] ?? null, fn ($query, string $mode) => $query->where('mode', $mode))
                ->latest('id')->paginate(20)->withQueryString(),
            'filters' => $filters,
        ]);
    }

    public function store(StoreScanRequest $request, Target $target, ScanLifecycle $lifecycle, AuditLogger $auditLogger): RedirectResponse
    {
        $scheduledAt = $request->validated('scheduled_at');

        $scan = $lifecycle->start(
            $target,
            ScanMode::from($request->validated('mode')),
            $request->user()->email,
            $request->ip(),
            $scheduledAt ? Date::parse($scheduledAt) : null,
        );

        $auditLogger->record('scan.started', $target, [
            'scan_id' => $scan->id,
            'mode' => $scan->mode->value,
            'written_authorization_confirmed' => true,
            'scheduled_at' => $scan->scheduled_at?->toDateTimeString(),
        ]);

        return redirect()->route('scans.show', $scan)->with('success', $scheduledAt ? 'Scan dijadwalkan.' : 'Scan masuk antrean.');
    }

    public function show(Request $request, Scan $scan, ScanDiffer $differ): View
    {
        $filters = $request->validate([
            'tab' => ['nullable', Rule::in(['findings', 'endpoints', 'diff'])],
            'severity' => ['nullable', Rule::enum(Severity::class)],
            'baseline' => ['nullable', 'integer'],
        ]);

        $tab = $filters['tab'] ?? 'findings';
        $earlierScans = $scan->target->scans()->where('id', '<', $scan->id)
            ->whereIn('status', [ScanStatus::Completed, ScanStatus::Stopped])->latest('id')->limit(30)->get();
        $baseline = isset($filters['baseline']) ? $earlierScans->firstWhere('id', (int) $filters['baseline']) : null;

        return view('scans.show', [
            'scan' => $scan,
            'tab' => $tab,
            'severity' => $filters['severity'] ?? null,
            'severityCounts' => $scan->findings()->toBase()->selectRaw('severity, count(*) as total')->groupBy('severity')->pluck('total', 'severity'),
            'endpointCount' => $scan->endpoints()->count(),
            'findings' => $tab !== 'findings' ? null : $scan->findings()->with('endpoint')
                ->when($filters['severity'] ?? null, fn ($query, string $severity) => $query->where('severity', $severity))
                ->mostSevereFirst()->paginate(25)->withQueryString(),
            'endpoints' => $tab !== 'endpoints' ? null : $scan->endpoints()->withCount('findings')->orderBy('id')->paginate(50)->withQueryString(),
            'diff' => $tab !== 'diff' ? null : $differ->compare($scan, $baseline),
            'earlierScans' => $earlierScans,
        ]);
    }
}
