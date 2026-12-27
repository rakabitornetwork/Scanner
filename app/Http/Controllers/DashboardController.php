<?php

namespace App\Http\Controllers;

use App\Enums\ScanStatus;
use App\Enums\Severity;
use App\Models\Finding;
use App\Models\Scan;
use App\Models\Target;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $severityCounts = Finding::query()->latestKnown()->unresolved()->toBase()
            ->selectRaw('severity, count(*) as total')->groupBy('severity')->pluck('total', 'severity');

        $latestScores = Target::query()
            ->whereHas('scans', fn ($scans) => $scans->whereNotNull('security_score'))
            ->with(['scans' => fn ($scans) => $scans->whereNotNull('security_score')->latest('id')->limit(1)])
            ->get()
            ->map(fn (Target $target) => $target->scans->first()->security_score);

        return view('dashboard', [
            'severityCounts' => collect(Severity::cases())->mapWithKeys(
                fn (Severity $severity): array => [$severity->value => (int) ($severityCounts[$severity->value] ?? 0)],
            ),
            'targetCount' => Target::count(),
            'activeScanCount' => Scan::whereIn('status', [ScanStatus::Queued, ScanStatus::Running, ScanStatus::Paused])->count(),
            'averageScore' => $latestScores->isEmpty() ? null : (int) round($latestScores->average()),
            'recentScans' => Scan::with('target')->withCount('findings')->latest('id')->limit(8)->get(),
            'urgentFindings' => Finding::query()->latestKnown()->unresolved()
                ->whereIn('severity', [Severity::Critical, Severity::High])
                ->with('endpoint', 'scan.target')->mostSevereFirst()->limit(6)->get(),
        ]);
    }
}
