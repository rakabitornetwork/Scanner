<x-guest-layout title="Cek Cepat" wide>
    <form method="POST" action="{{ route('quick-check.store') }}" class="grid items-start gap-3 sm:grid-cols-[minmax(0,1fr)_auto]">
        @csrf
        <x-field name="url" label="Alamat situs" hint="Hanya halaman depan yang dibaca, seperti pengunjung biasa. Tidak ada serangan yang dikirim.">
            <input id="url" name="url" value="{{ old('url', $url) }}" class="input py-3 text-base" inputmode="url" autocapitalize="none" spellcheck="false" maxlength="2048" placeholder="contoh.com" required>
        </x-field>
        <button class="btn-primary px-6 py-3 text-base sm:mt-6.5">Periksa</button>
    </form>

    @if ($result !== null && $result['error'] !== null)
        <x-notice tone="critical" role="status">{{ $result['url'] }}: {{ $result['error'] }}</x-notice>
    @elseif ($result !== null)
        <section class="rounded-xl border border-line bg-panel" aria-labelledby="result-heading">
            <div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 border-b border-line px-4 py-3">
                <h2 id="result-heading" class="min-w-0 font-semibold break-all">{{ $result['checked_url'] }}</h2>
                <p class="text-sm text-muted tabular-nums">{{ Illuminate\Support\Carbon::parse($result['checked_at'])->format('d/m/Y H:i') }}</p>
            </div>
            <div class="grid items-center gap-8 p-4 sm:grid-cols-2 sm:p-8">
                <div>
                    <h3 class="mb-4 text-center text-sm text-muted">Skor Cek Cepat</h3>
                    <x-score-gauge :value="$result['score']" empty-label="Tidak dinilai" />
                </div>
                <x-score-scale :value="$result['score']" />
            </div>
            <p class="border-t border-line px-4 py-4 text-sm text-muted">Skor ini hanya menilai halaman depan dan tidak sebanding dengan skor scan lengkap. Celah seperti SQL injection dan XSS tidak diuji, jadi hasil bersih bukan jaminan situs aman.</p>
        </section>

        @if ($result['notice'] !== null)
            <x-notice>{{ $result['notice'] }}</x-notice>
        @endif

        <x-panel title="Temuan ({{ count($result['findings']) }})" flush>
            @forelse ($result['findings'] as $finding)
                <details class="group border-b border-line last:border-b-0">
                    <summary class="grid cursor-pointer grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1.5 sm:grid-cols-[5.5rem_minmax(0,1fr)_auto] px-4 py-3.5 text-sm hover:bg-raised">
                        <x-severity :level="App\Enums\Severity::from($finding['severity'])" />
                        <span class="font-medium max-sm:order-last max-sm:col-span-2">{{ $finding['title'] }}</span>
                        <span class="text-muted group-open:hidden">Cara memperbaiki</span>
                        <span class="hidden text-muted group-open:inline">Tutup</span>
                    </summary>
                    <div class="px-4 pb-5">
                        <p class="text-sm break-words text-muted">{{ $finding['proof'] }}</p>
                        <div class="prose-remedy mt-3">{!! Str::markdown($finding['remediation_md'], ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}</div>
                    </div>
                </details>
            @empty
                <x-empty>Tidak ada masalah yang terlihat di halaman depan.</x-empty>
            @endforelse
        </x-panel>
    @elseif ($url !== null)
        <p class="text-sm text-muted">Hasil untuk {{ $url }} belum ada atau sudah kedaluwarsa. Klik Periksa untuk memeriksanya.</p>
    @endif

    <footer class="flex flex-wrap items-start justify-between gap-x-10 gap-y-3 border-t border-line pt-5">
        <p class="max-w-xl text-xs text-muted">Alamat situs dan alamat IP Anda dicatat untuk mencegah penyalahgunaan. Hasil disimpan sementara dan dapat dilihat siapa pun yang memeriksa situs yang sama.</p>
        @auth
            <a href="{{ route('dashboard') }}" class="text-sm text-accent underline">Kembali ke dashboard</a>
        @else
            <a href="{{ route('login') }}" class="text-sm text-accent underline">Masuk untuk scan lengkap</a>
        @endauth
    </footer>
</x-guest-layout>
