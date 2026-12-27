@props(['scans', 'showTarget' => true])
<table class="table-stack w-full min-w-[40rem] text-sm">
    <thead class="border-b border-line">
        <tr>
            <th class="th">Scan</th>
            @if ($showTarget)
                <th class="th">Target</th>
            @endif
            <th class="th">Mode</th>
            <th class="th">Status</th>
            <th class="th text-right">Temuan</th>
            <th class="th">Skor</th>
            <th class="th">Dibuat</th>
        </tr>
    </thead>
    <tbody class="divide-y divide-line">
        @foreach ($scans as $scan)
            <tr class="hover:bg-raised">
                <td class="td stack-lead"><a href="{{ route('scans.show', $scan) }}" class="stack-link font-medium hover:text-accent"><span class="md:hidden">Scan </span>#{{ $scan->id }}</a></td>
                @if ($showTarget)
                    <td class="td stack-wide"><a href="{{ route('targets.show', $scan->target) }}" class="hover:text-accent">{{ $scan->target->name }}</a></td>
                @endif
                <td class="td">{{ $scan->mode->label() }}</td>
                <td class="td"><x-scan-status :status="$scan->status" /></td>
                <td class="td text-right tabular-nums" data-label="Temuan">{{ $scan->findings_count }}</td>
                <td class="td stack-aside"><x-score :value="$scan->security_score" /></td>
                <td class="td whitespace-nowrap text-muted">{{ $scan->created_at->format('d/m/Y H:i') }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
