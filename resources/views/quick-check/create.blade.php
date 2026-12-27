<x-guest-layout title="Cek Cepat" wide>
    <form method="POST" action="{{ route('quick-check.store') }}" class="flex flex-col gap-4 rounded-lg border border-line bg-panel p-5">
        @csrf
        <x-field name="url" label="Alamat situs" hint="Hanya halaman depan yang dibaca, seperti pengunjung biasa. Tidak ada serangan yang dikirim.">
            <input id="url" name="url" value="{{ old('url', $url) }}" class="input" inputmode="url" autocapitalize="none" spellcheck="false" maxlength="2048" placeholder="contoh.com" required>
        </x-field>
        <button class="btn-primary">Periksa</button>
    </form>

    @if ($result !== null && $result['error'] !== null)
        <div role="status" class="rounded-md border-l-4 border-critical bg-panel px-4 py-3 text-sm break-words">{{ $result['url'] }}: {{ $result['error'] }}</div>
    @elseif ($result !== null)
        <x-panel title="Hasil">
            <div class="flex flex-col gap-4 text-sm">
                <dl class="grid gap-x-6 gap-y-2 sm:grid-cols-[10rem_minmax(0,1fr)]">
                    <dt class="text-muted">Halaman diperiksa</dt>
                    <dd class="break-all">{{ $result['checked_url'] }}</dd>
                    <dt class="text-muted">Waktu</dt>
                    <dd class="tabular-nums">{{ Illuminate\Support\Carbon::parse($result['checked_at'])->format('d/m/Y H:i') }}</dd>
                    <dt class="text-muted">Skor Cek Cepat</dt>
                    <dd>
                        @if ($result['score'] === null)
                            <span class="text-muted">Tidak dinilai</span>
                        @else
                            <x-score :value="$result['score']" />
                        @endif
                    </dd>
                </dl>
                @if ($result['notice'] !== null)
                    <p class="rounded-md border-l-4 border-medium bg-raised px-4 py-3 break-words">{{ $result['notice'] }}</p>
                @endif
                <p class="text-muted">Skor ini hanya menilai halaman depan dan tidak sebanding dengan skor scan lengkap. Celah seperti SQL injection dan XSS tidak diuji, jadi hasil bersih bukan jaminan situs aman.</p>
            </div>
        </x-panel>

        <x-panel title="Temuan ({{ count($result['findings']) }})" flush>
            @forelse ($result['findings'] as $finding)
                <details class="border-b border-line px-4 py-3 last:border-b-0">
                    <summary class="cursor-pointer text-sm">
                        <x-severity :level="App\Enums\Severity::from($finding['severity'])" class="mr-2" />{{ $finding['title'] }}
                    </summary>
                    <p class="mt-3 text-sm break-words text-muted">{{ $finding['proof'] }}</p>
                    <div class="prose-remedy mt-3">{!! Str::markdown($finding['remediation_md'], ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}</div>
                </details>
            @empty
                <x-empty>Tidak ada masalah yang terlihat di halaman depan.</x-empty>
            @endforelse
        </x-panel>
    @elseif ($url !== null)
        <p class="text-sm text-muted">Hasil untuk {{ $url }} belum ada atau sudah kedaluwarsa. Klik Periksa untuk memeriksanya.</p>
    @endif

    <p class="text-xs text-muted">Alamat situs dan alamat IP Anda dicatat untuk mencegah penyalahgunaan. Hasil disimpan sementara dan dapat dilihat siapa pun yang memeriksa situs yang sama.</p>
    <p class="text-sm">
        @auth
            <a href="{{ route('dashboard') }}" class="text-accent underline">Kembali ke dashboard</a>
        @else
            <a href="{{ route('login') }}" class="text-accent underline">Masuk untuk scan lengkap</a>
        @endauth
    </p>
</x-guest-layout>
