<x-layout title="Dashboard">
    <x-slot:actions>
        <a href="{{ route('targets.create') }}" class="btn-primary">Tambah target</a>
    </x-slot:actions>

    <dl class="grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-line bg-line lg:grid-cols-4">
        <div class="bg-panel p-4">
            <dt class="text-sm text-muted">Skor keamanan rata-rata</dt>
            <dd class="mt-1 text-3xl font-semibold">{{ $averageScore ?? '–' }}</dd>
        </div>
        <div class="bg-panel p-4">
            <dt class="text-sm text-muted">Temuan belum selesai</dt>
            <dd class="mt-1 text-3xl font-semibold">{{ $severityCounts->sum() }}</dd>
        </div>
        <div class="bg-panel p-4">
            <dt class="text-sm text-muted">Scan aktif</dt>
            <dd class="mt-1 text-3xl font-semibold">{{ $activeScanCount }}</dd>
        </div>
        <div class="bg-panel p-4">
            <dt class="text-sm text-muted">Target</dt>
            <dd class="mt-1 text-3xl font-semibold">{{ $targetCount }}</dd>
        </div>
    </dl>

    <div class="grid gap-6 lg:grid-cols-[20rem_minmax(0,1fr)]">
        <x-panel title="Temuan per severity">
            @php $largestCount = max($severityCounts->max(), 1); @endphp
            <ul class="flex flex-col gap-3">
                @foreach (App\Enums\Severity::cases() as $severity)
                    <li>
                        <a href="{{ route('findings.index', ['severity' => $severity->value]) }}" class="grid grid-cols-[5.5rem_minmax(0,1fr)_2.5rem] items-center gap-2 hover:text-accent">
                            <x-severity :level="$severity" />
                            <progress class="severity-bar severity-{{ $severity->value }} h-3 w-full" max="{{ $largestCount }}" value="{{ $severityCounts[$severity->value] }}" aria-hidden="true"></progress>
                            <span class="text-right text-sm tabular-nums">{{ $severityCounts[$severity->value] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </x-panel>

        <x-panel title="Perlu ditangani lebih dulu" flush>
            @if ($urgentFindings->isEmpty())
                <x-empty>Tidak ada temuan Critical atau High yang terbuka.</x-empty>
            @else
                <x-finding-table :findings="$urgentFindings" show-target />
            @endif
        </x-panel>
    </div>

    <x-panel title="Scan terbaru" flush>
        @if ($recentScans->isEmpty())
            <x-empty>Belum ada scan. Tambahkan target, verifikasi kepemilikannya, lalu mulai scan pasif.</x-empty>
        @else
            <x-scan-table :scans="$recentScans" />
        @endif
    </x-panel>
</x-layout>
