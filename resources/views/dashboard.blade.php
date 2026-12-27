<x-layout title="Dashboard">
    <x-slot:actions>
        <a href="{{ route('targets.create') }}" class="btn-primary">Tambah target</a>
    </x-slot:actions>

    <div class="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <section class="grid items-center gap-8 rounded-xl border border-line bg-panel p-4 sm:grid-cols-2 sm:p-8">
            <div>
                <h2 class="mb-4 text-center text-sm text-muted">Skor keamanan rata-rata</h2>
                <x-score-gauge :value="$averageScore" empty-text="Skor muncul setelah scan pertama selesai." />
            </div>
            <x-score-scale :value="$averageScore" />
        </section>
        <dl class="grid grid-cols-3 gap-px overflow-hidden rounded-xl border border-line bg-line lg:grid-cols-1">
            @foreach (['Temuan terbuka' => $severityCounts->sum(), 'Scan aktif' => $activeScanCount, 'Target' => $targetCount] as $label => $count)
                <div class="flex flex-col justify-between bg-panel p-4 lg:justify-center lg:px-6">
                    <dt class="text-sm text-muted">{{ $label }}</dt>
                    <dd class="mt-1 text-3xl font-semibold tabular-nums">{{ $count }}</dd>
                </div>
            @endforeach
        </dl>
    </div>

    <div class="grid gap-6 items-start lg:grid-cols-[16rem_minmax(0,1fr)]">
        <x-panel title="Temuan per severity">
            @php $largestCount = max($severityCounts->max(), 1); @endphp
            <ul class="flex flex-col md:gap-3">
                @foreach (App\Enums\Severity::cases() as $severity)
                    <li>
                        <a href="{{ route('findings.index', ['severity' => $severity->value]) }}" class="grid grid-cols-[5.5rem_minmax(0,1fr)_2.5rem] items-center gap-2 py-1.5 hover:text-accent md:py-0">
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
