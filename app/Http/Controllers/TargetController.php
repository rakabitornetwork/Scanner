<?php

namespace App\Http\Controllers;

use App\Enums\ScanStatus;
use App\Enums\ScoreGrade;
use App\Http\Requests\TargetRequest;
use App\Models\Scan;
use App\Models\Target;
use App\Services\AuditLogger;
use App\Services\Scanner\TargetVerifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class TargetController extends Controller
{
    public function __construct(private AuditLogger $auditLogger) {}

    public function index(): View
    {
        return view('targets.index', [
            'targets' => Target::with('latestScan')->withCount('scans')->orderBy('name')->orderBy('id')->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('targets.create', ['target' => new Target]);
    }

    public function store(TargetRequest $request): RedirectResponse
    {
        $target = Target::create($request->targetAttributes());
        $this->auditLogger->record('target.created', $target, ['base_url' => $target->base_url, 'lab_mode' => $target->lab_mode]);

        return redirect()->route('targets.show', $target)->with('success', 'Target ditambahkan.');
    }

    public function show(Target $target): View
    {
        $scoredScans = $target->scans()->whereNotNull('security_score')->latest('id')->limit(20)->get()->reverse()->values();

        return view('targets.show', [
            'target' => $target,
            'scans' => $target->scans()->withCount('findings')->latest('id')->paginate(10),
            'scoreHistory' => $scoredScans->map(fn (Scan $scan): array => [
                'label' => "#{$scan->id} · {$scan->mode->label()} · ".$scan->created_at->format('d/m/y'),
                'value' => $scan->security_score,
                'grade' => ScoreGrade::fromScore($scan->security_score)->value,
                'gradeLabel' => ScoreGrade::fromScore($scan->security_score)->label(),
            ]),
            'dnsName' => TargetVerifier::dnsRecordName($target),
            'fileUrl' => TargetVerifier::fileUrl($target),
            'verificationValue' => TargetVerifier::expectedValue($target),
        ]);
    }

    public function edit(Target $target): View
    {
        return view('targets.edit', ['target' => $target]);
    }

    public function update(TargetRequest $request, Target $target): RedirectResponse
    {
        if ($this->hasActiveScan($target)) {
            return back()->withInput($request->safe()->only(['name', 'base_url', 'scope_regex', 'start_urls']))
                ->with('error', 'Hentikan scan yang masih aktif sebelum mengubah target.');
        }

        $target->update($request->targetAttributes());
        $this->auditLogger->record('target.updated', $target, ['changed' => array_keys($target->getChanges())]);

        return redirect()->route('targets.show', $target)->with('success', 'Target diperbarui.');
    }

    public function destroy(Target $target): RedirectResponse
    {
        if ($this->hasActiveScan($target)) {
            return back()->with('error', 'Hentikan scan yang masih aktif sebelum menghapus target.');
        }

        $this->auditLogger->record('target.deleted', $target, ['base_url' => $target->base_url]);
        $target->delete();

        return redirect()->route('targets.index')->with('success', 'Target beserta seluruh hasil scan dihapus.');
    }

    private function hasActiveScan(Target $target): bool
    {
        return $target->scans()
            ->whereIn('status', [ScanStatus::Queued, ScanStatus::Running, ScanStatus::Paused, ScanStatus::Stopping])
            ->exists();
    }
}
