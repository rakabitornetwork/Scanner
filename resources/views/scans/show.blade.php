<x-layout :title="'Scan #'.$scan->id">
    <x-slot:subtitle>
        <a href="{{ route('targets.show', $scan->target) }}" class="hover:text-accent">{{ $scan->target->name }}</a> · {{ $scan->mode->label() }} · izin dinyatakan {{ $scan->consent_by }}, {{ $scan->consent_at->format('d/m/Y H:i') }}
    </x-slot:subtitle>
    <x-slot:actions>
        @foreach (App\Enums\ScanAction::cases() as $action)
            @if (in_array($scan->status, $action->allowedFrom(), true))
                <form method="POST" action="{{ route('scans.state.update', $scan) }}" x-data @if ($action === App\Enums\ScanAction::Abort) x-confirm="Batalkan scan ini? Scan berakhir tanpa skor dan tidak dapat dilanjutkan." @endif>
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="action" value="{{ $action->value }}">
                    <button class="{{ $action === App\Enums\ScanAction::Abort ? 'btn-danger' : 'btn' }}">{{ $action->label() }}</button>
                </form>
            @endif
        @endforeach
        <a href="{{ route('scans.report', $scan) }}" class="btn" target="_blank">Laporan cetak</a>
        <a href="{{ route('scans.report.json', $scan) }}" class="btn">JSON</a>
        <a href="{{ route('scans.report.csv', $scan) }}" class="btn">CSV</a>
    </x-slot:actions>

    @if ($scan->notice)
        <x-notice>{{ $scan->notice }}</x-notice>
    @endif

    <div class="grid items-center gap-8 rounded-xl border border-line bg-panel p-4 md:grid-cols-[15rem_minmax(0,1fr)] md:p-8" x-data="scanProgress({{ Js::from([
        'url' => route('scans.state.show', $scan),
        'status' => $scan->status->value,
        'phase' => $scan->phase->label(),
        'progress' => $scan->progress,
        'requests' => $scan->requests_count,
        'isPolling' => in_array($scan->status, [App\Enums\ScanStatus::Queued, App\Enums\ScanStatus::Running, App\Enums\ScanStatus::Stopping], true),
    ]) }})">
        <div>
            <h2 class="mb-4 text-center text-sm text-muted">Skor keamanan</h2>
            <x-score-gauge :value="$scan->security_score" :empty-text="$scan->status->isFinished() ? 'Scan berakhir tanpa skor.' : 'Skor muncul setelah scan selesai.'" />
        </div>
        <div class="min-w-0">
        <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
            <span class="flex items-center gap-3"><x-scan-status :status="$scan->status" />
                @unless ($scan->status->isFinished())
                    <span x-text="phase">{{ $scan->phase->label() }}</span>
                @endunless
            </span>
            <span class="text-muted tabular-nums"><span x-text="requests">{{ $scan->requests_count }}</span> request · <span x-text="progress">{{ $scan->progress }}</span>%</span>
        </div>
        <progress class="severity-bar progress-track mt-3 h-2 w-full" max="100" value="{{ $scan->progress }}" :value="progress" aria-label="Kemajuan scan"></progress>
        <dl class="mt-6 grid grid-cols-2 gap-4 text-sm lg:grid-cols-3">
            <div><dt class="text-muted">Mulai</dt><dd class="mt-1">{{ $scan->started_at?->format('d/m/Y H:i:s') ?? ($scan->scheduled_at ? 'Dijadwalkan '.$scan->scheduled_at->format('d/m/Y H:i') : 'Menunggu worker') }}</dd></div>
            <div><dt class="text-muted">Selesai</dt><dd class="mt-1">{{ $scan->finished_at?->format('d/m/Y H:i:s') ?? '–' }}</dd></div>
            <div><dt class="text-muted">Endpoint</dt><dd class="mt-1 tabular-nums">{{ $endpointCount }}</dd></div>
        </dl>
        </div>
    </div>

    <nav class="flex border-b md:gap-1 border-line text-sm" aria-label="Bagian scan">
        @foreach (['findings' => 'Temuan ('.$severityCounts->sum().')', 'endpoints' => 'Endpoint', 'diff' => 'Perbandingan'] as $key => $label)
            <a href="{{ route('scans.show', ['scan' => $scan, 'tab' => $key]) }}" @class(['-mb-px border-b-2 px-3 py-3 whitespace-nowrap md:px-4 md:py-2', 'border-accent font-medium' => $tab === $key, 'border-transparent text-muted hover:text-ink' => $tab !== $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($tab === 'findings')
        <div class="flex flex-wrap gap-2 text-sm">
            <a href="{{ route('scans.show', $scan) }}" @class(['btn', 'border-accent!' => ! $severity])>Semua</a>
            @foreach (App\Enums\Severity::cases() as $level)
                <a href="{{ route('scans.show', ['scan' => $scan, 'severity' => $level->value]) }}" @class(['btn gap-2', 'border-accent!' => $severity === $level->value])>
                    <x-severity :level="$level" /> <span class="tabular-nums text-muted">{{ $severityCounts[$level->value] ?? 0 }}</span>
                </a>
            @endforeach
        </div>
        <x-panel flush>
            @if ($findings->isEmpty())
                <x-empty>{{ $scan->status->isFinished() ? 'Tidak ada temuan untuk filter ini.' : 'Belum ada temuan. Halaman diperbarui otomatis selama scan berjalan.' }}</x-empty>
            @else
                <x-finding-table :findings="$findings" />
            @endif
        </x-panel>
        {{ $findings->links('components.pagination') }}
    @elseif ($tab === 'endpoints')
        <x-panel flush>
            @if ($endpoints->isEmpty())
                <x-empty>Belum ada endpoint yang ditemukan.</x-empty>
            @else
                <table class="table-stack w-full min-w-[44rem] text-sm">
                    <thead class="border-b border-line">
                        <tr><th class="th">Metode</th><th class="th">URL</th><th class="th">Parameter</th><th class="th">Status</th><th class="th">Teknologi</th><th class="th text-right">Temuan</th></tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($endpoints as $endpoint)
                            <tr>
                                <td class="td stack-aside font-mono text-xs">{{ $endpoint->method }}</td>
                                <td class="td stack-lead max-w-md text-xs break-all">{{ $endpoint->display_url }}</td>
                                <td class="td font-mono text-xs break-all" data-label="Parameter">{{ implode(', ', array_keys($endpoint->params ?? [])) ?: '–' }}</td>
                                <td class="td tabular-nums" data-label="Status">{{ $endpoint->status_code ?? 'Tidak diminta' }}</td>
                                <td class="td text-xs" data-label="Teknologi">{{ $endpoint->tech_fingerprint ?? '–' }}</td>
                                <td class="td text-right tabular-nums" data-label="Temuan">{{ $endpoint->findings_count }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-panel>
        {{ $endpoints->links('components.pagination') }}
    @elseif ($diff->baseline === null)
        <x-panel><x-empty>Ini scan pertama yang selesai untuk target ini, jadi belum ada pembanding.</x-empty></x-panel>
    @else
        <form method="GET" class="max-w-md" x-data @change="$el.submit()">
            <input type="hidden" name="tab" value="diff">
            <x-field name="baseline" label="Bandingkan dengan">
                <select id="baseline" name="baseline" class="input">
                    @foreach ($earlierScans as $earlier)
                        <option value="{{ $earlier->id }}" @selected($earlier->id === $diff->baseline->id)>#{{ $earlier->id }} · {{ $earlier->mode->label() }} · {{ $earlier->created_at->format('d/m/Y H:i') }}</option>
                    @endforeach
                </select>
            </x-field>
        </form>
        @foreach ([
            ['Temuan baru', $diff->new, 'Tidak ada temuan baru.'],
            ['Masih ada', $diff->persisting, 'Tidak ada temuan yang berlanjut.'],
            ['Teratasi', $diff->resolved, 'Tidak ada temuan yang terbukti teratasi.'],
            ['Tidak diuji ulang', $diff->untested, null],
        ] as [$heading, $group, $emptyText])
            @if ($group->isNotEmpty() || $emptyText)
                <x-panel :title="$heading.' ('.$group->count().')'" flush>
                    @if ($group->isEmpty())
                        <x-empty>{{ $emptyText }}</x-empty>
                    @else
                        <x-finding-table :findings="$group" />
                    @endif
                </x-panel>
            @endif
        @endforeach
        @if ($diff->untested->isNotEmpty())
            <p class="text-sm text-muted">“Tidak diuji ulang” berarti scan ini tidak menjalankan pemeriksaan yang sama atau tidak mencapai halamannya, sehingga perbaikan belum dapat disimpulkan.</p>
        @endif
    @endif
</x-layout>
