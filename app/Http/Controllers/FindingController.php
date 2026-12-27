<?php

namespace App\Http\Controllers;

use App\Enums\Confidence;
use App\Enums\FindingStatus;
use App\Enums\Severity;
use App\Models\Finding;
use App\Models\Target;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FindingController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'severity' => ['nullable', Rule::enum(Severity::class)],
            'confidence' => ['nullable', Rule::enum(Confidence::class)],
            'status' => ['nullable', Rule::enum(FindingStatus::class)],
            'target' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $findings = Finding::query()->latestKnown()->with('endpoint', 'scan.target')
            ->when($filters['severity'] ?? null, fn ($query, string $severity) => $query->where('severity', $severity))
            ->when($filters['confidence'] ?? null, fn ($query, string $confidence) => $query->where('confidence', $confidence))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['target'] ?? null, fn ($query, string $target) => $query->whereRelation('scan', 'target_id', $target))
            ->when($filters['q'] ?? null, fn ($query, string $search) => $query->whereAny(['title', 'rule_code', 'parameter', 'cwe'], 'like', "%{$search}%"))
            ->mostSevereFirst()->paginate(25)->withQueryString();

        return view('findings.index', [
            'findings' => $findings,
            'filters' => $filters,
            'targets' => Target::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(Finding $finding): View
    {
        return view('findings.show', ['finding' => $finding->load('scan.target', 'endpoint')]);
    }

    public function update(Request $request, Finding $finding, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::enum(FindingStatus::class)->only(FindingStatus::manual())],
            'status_note' => ['nullable', 'string', 'max:1000', 'required_if:status,accepted_risk'],
        ], [
            'status_note.required_if' => 'Tuliskan alasan mengapa risiko ini diterima.',
        ]);

        $previousStatus = $finding->status;
        $finding->update([...$validated, 'verified_fixed_at' => null]);

        $auditLogger->record('finding.status_changed', $finding->scan->target, [
            'finding_id' => $finding->id,
            'from' => $previousStatus->value,
            'to' => $finding->status->value,
        ]);

        return back()->with('success', 'Status temuan diperbarui.');
    }
}
