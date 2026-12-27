<x-layout title="Audit log">
    <x-panel flush>
        @if ($auditLogs->isEmpty())
            <x-empty>Belum ada aktivitas.</x-empty>
        @else
            <table class="table-stack w-full min-w-[48rem] text-sm">
                <thead class="border-b border-line">
                    <tr><th class="th">Waktu</th><th class="th">Operator</th><th class="th">Tindakan</th><th class="th">Target</th><th class="th">Rincian</th><th class="th">Alamat IP</th></tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($auditLogs as $entry)
                        <tr>
                            <td class="td stack-aside whitespace-nowrap tabular-nums max-md:text-xs max-md:text-muted">{{ $entry->created_at->format('d/m/Y H:i:s') }}</td>
                            <td class="td break-all">{{ $entry->user_email ?? '–' }}</td>
                            <td class="td stack-lead font-mono text-xs max-md:text-sm">{{ $entry->action }}</td>
                            <td class="td" data-label="Target">{{ $entry->target?->name ?? $entry->details['target'] ?? '–' }}</td>
                            <td class="td stack-last max-w-sm font-mono text-xs break-all text-muted">{{ json_encode(Arr::except($entry->details ?? [], 'target') ?: new stdClass, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</td>
                            <td class="td font-mono text-xs" data-label="IP">{{ $entry->ip_address ?? '–' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-panel>
    {{ $auditLogs->links('components.pagination') }}
</x-layout>
