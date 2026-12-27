@props(['findings', 'showTarget' => false])
<table class="table-stack w-full min-w-[46rem] text-sm">
    <thead class="border-b border-line">
        <tr>
            <th class="th">Severity</th>
            <th class="th">Temuan</th>
            @if ($showTarget)
                <th class="th">Target</th>
            @endif
            <th class="th">Parameter</th>
            <th class="th">Confidence</th>
            <th class="th text-right">Risiko</th>
            <th class="th">Status</th>
        </tr>
    </thead>
    <tbody class="divide-y divide-line">
        @foreach ($findings as $finding)
            <tr class="hover:bg-raised">
                <td class="td stack-lead"><x-severity :level="$finding->severity" /></td>
                <td class="td stack-wide max-w-md">
                    <a href="{{ route('findings.show', $finding) }}" class="stack-link font-medium hover:text-accent">{{ $finding->title }}</a>
                    <p class="mt-0.5 text-xs break-all text-muted">{{ $finding->endpoint->method }} {{ $finding->endpoint->display_url }}@if ($finding->occurrences > 1) · {{ $finding->occurrences }} halaman @endif</p>
                </td>
                @if ($showTarget)
                    <td class="td" data-label="Target"><a href="{{ route('targets.show', $finding->scan->target) }}" class="hover:text-accent">{{ $finding->scan->target->name }}</a></td>
                @endif
                <td class="td stack-hidden font-mono text-xs break-all">{{ $finding->parameter ?? '–' }}</td>
                <td class="td stack-hidden">{{ $finding->confidence->label() }}</td>
                <td class="td text-right tabular-nums" data-label="Risiko">{{ number_format($finding->risk_score, 1) }}</td>
                <td class="td stack-aside whitespace-nowrap">{{ $finding->status->label() }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
