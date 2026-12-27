<x-layout title="Target">
    <x-slot:actions>
        <a href="{{ route('targets.create') }}" class="btn-primary">Tambah target</a>
    </x-slot:actions>

    <x-panel flush>
        @if ($targets->isEmpty())
            <x-empty>Belum ada target. Tambahkan aplikasi web yang Anda miliki atau yang izin pengujiannya Anda pegang.</x-empty>
        @else
            <table class="table-stack w-full min-w-[40rem] text-sm">
                <thead class="border-b border-line">
                    <tr>
                        <th class="th">Nama</th>
                        <th class="th">Izin</th>
                        <th class="th text-right">Jumlah scan</th>
                        <th class="th">Scan terakhir</th>
                        <th class="th">Skor</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($targets as $target)
                        <tr class="hover:bg-raised">
                            <td class="td stack-lead">
                                <a href="{{ route('targets.show', $target) }}" class="stack-link font-medium hover:text-accent">{{ $target->name }}</a>
                                <p class="text-xs break-all text-muted">{{ $target->base_url }}</p>
                            </td>
                            <td class="td"><x-authorization :target="$target" /></td>
                            <td class="td stack-hidden text-right tabular-nums">{{ $target->scans_count }}</td>
                            <td class="td" data-label="Scan terakhir">
                                @if ($target->latestScan)
                                    <a href="{{ route('scans.show', $target->latestScan) }}"><x-scan-status :status="$target->latestScan->status" /></a>
                                @else
                                    <span class="text-muted">Belum pernah</span>
                                @endif
                            </td>
                            <td class="td stack-aside"><x-score :value="$target->latestScan?->security_score" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-panel>
    {{ $targets->links('components.pagination') }}
</x-layout>
