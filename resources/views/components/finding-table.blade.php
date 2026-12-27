@props(['findings', 'showTarget' => false])
<table class="w-full min-w-[46rem] text-sm">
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
                <td class="td"><x-severity :level="$finding->severity" /></td>
                <td class="td max-w-md">
                    <a href="{{ route('findings.show', $finding) }}" class="font-medium hover:text-accent">{{ $finding->title }}</a>
                    <p class="mt-0.5 text-xs break-all text-muted">{{ $finding->endpoint->method }} {{ $finding->endpoint->display_url }}@if ($finding->occurrences > 1) · {{ $finding->occurrences }} halaman @endif</p>
                </td>
                @if ($showTarget)
                    <td class="td"><a href="{{ route('targets.show', $finding->scan->target) }}" class="hover:text-accent">{{ $finding->scan->target->name }}</a></td>
                @endif
                <td class="td font-mono text-xs break-all">{{ $finding->parameter ?? '–' }}</td>
                <td class="td">{{ $finding->confidence->label() }}</td>
                <td class="td text-right tabular-nums">{{ number_format($finding->risk_score, 1) }}</td>
                <td class="td whitespace-nowrap">{{ $finding->status->label() }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
