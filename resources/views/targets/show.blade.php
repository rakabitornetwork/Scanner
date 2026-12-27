@push('scripts')
    @if ($scoreHistory->count() > 1)
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.6.4/dist/chart.umd.min.js" integrity="sha384-QNblkbyxBIEDBeWMlGbRmPym07awAt0w3j/IL6gBfgQ85NJYarUUYonyyUpT8zPS" crossorigin="anonymous" defer></script>
    @endif
@endpush
<x-layout :title="$target->name">
    <x-slot:subtitle>{{ $target->base_url }} · <x-authorization :target="$target" /></x-slot:subtitle>
    <x-slot:actions>
        <a href="{{ route('targets.edit', $target) }}" class="btn">Ubah target</a>
    </x-slot:actions>

    @if (! $target->isAuthorizedForScanning())
        <x-panel title="Buktikan kepemilikan">
            @if ($target->lab_mode)
                <p class="text-sm">Target ini memakai profil lab, tetapi mode lab sedang nonaktif. <a href="{{ route('lab-mode.edit') }}" class="text-accent underline">Aktifkan di Pengaturan</a>, atau lepaskan profil lab dan verifikasi kepemilikan.</p>
            @else
                <div class="flex flex-col gap-5 text-sm">
                    <p>Scan baru dapat dimulai setelah Anda memasang salah satu bukti berikut.</p>
                    <div class="grid gap-5 lg:grid-cols-2">
                        <div class="flex min-w-0 flex-col gap-2">
                            <h3 class="font-medium">Record DNS TXT</h3>
                            <p class="text-muted">Nama</p>
                            <code class="rounded-md bg-canvas p-2 font-mono text-xs break-all select-all">{{ $dnsName }}</code>
                            <p class="text-muted">Nilai</p>
                            <code class="rounded-md bg-canvas p-2 font-mono text-xs break-all select-all">{{ $verificationValue }}</code>
                        </div>
                        <div class="flex min-w-0 flex-col gap-2">
                            <h3 class="font-medium">Berkas di situs</h3>
                            <p class="text-muted">Alamat</p>
                            <code class="rounded-md bg-canvas p-2 font-mono text-xs break-all select-all">{{ $fileUrl }}</code>
                            <p class="text-muted">Isi</p>
                            <code class="rounded-md bg-canvas p-2 font-mono text-xs break-all select-all">{{ $verificationValue }}</code>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('targets.verification.store', $target) }}">
                        @csrf
                        <button class="btn-primary max-sm:w-full">Periksa sekarang</button>
                    </form>
                </div>
            @endif
        </x-panel>
    @else
        <x-panel title="Mulai scan">
            <form method="POST" action="{{ route('targets.scans.store', $target) }}" class="flex flex-col gap-5" x-data="{ mode: '{{ App\Enums\ScanMode::tryFrom((string) old('mode'))?->value ?? 'passive' }}' }">
                @csrf
                @error('target')
                    <p class="text-sm text-high" role="alert">{{ $message }}</p>
                @enderror
                <fieldset class="grid gap-3 md:grid-cols-3">
                    <legend class="mb-2 text-sm font-medium">Mode</legend>
                    @foreach ([
                        'passive' => ['Pasif', 'Header, cookie, TLS, CORS, banner, dan pesan galat. Tanpa payload.'],
                        'active' => ['Aktif', 'Crawler lengkap, cek berkas sensitif, dan probe aman pada parameter.'],
                        'full' => ['Penuh', 'Gabungan pasif dan aktif.'],
                    ] as $value => [$label, $description])
                        <label class="flex items-start gap-3 rounded-md border border-line p-3 text-sm has-checked:border-accent">
                            <input type="radio" name="mode" value="{{ $value }}" class="mt-1" x-model="mode">
                            <span><span class="font-medium">{{ $label }}</span><br><span class="text-muted">{{ $description }}</span></span>
                        </label>
                    @endforeach
                </fieldset>
                <p class="text-sm" x-show="mode !== 'passive'" x-cloak>Mode ini mengirim nilai uji ke aplikasi dan dapat memicu alarm WAF. Jadwalkan di luar jam sibuk dan beri tahu tim operasi.</p>
                <div class="sm:max-w-xs">
                    <x-field name="scheduled_at" label="Jadwalkan (opsional)" :hint="'Zona waktu '.config('app.timezone').'. Kosongkan untuk mulai sekarang.'">
                        <input id="scheduled_at" name="scheduled_at" type="datetime-local" value="{{ old('scheduled_at') }}" class="input">
                    </x-field>
                </div>
                <div class="rounded-md border border-medium/60 p-3">
                    <label class="flex items-start gap-3 text-sm">
                        <input type="checkbox" name="authorization_confirmed" value="1" class="mt-1" required>
                        <span>Saya memiliki aplikasi ini atau memegang izin tertulis dari pemiliknya untuk melakukan pengujian keamanan, dan bertanggung jawab atas dampaknya. Pemindaian tanpa izin dapat melanggar hukum, termasuk UU ITE. Pernyataan ini dicatat beserta akun dan alamat IP saya.</span>
                    </label>
                    @error('authorization_confirmed')
                        <p class="mt-2 text-sm text-high" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <div><button class="btn-primary max-sm:w-full">Mulai scan</button></div>
            </form>
        </x-panel>
    @endif

    @if ($scoreHistory->count() > 1)
        <x-panel title="Skor keamanan per scan">
            <div class="h-56" x-data="scoreChart({{ Js::from($scoreHistory) }})"><canvas x-ref="canvas" role="img" aria-label="Grafik garis skor keamanan per scan. Nilainya juga ada di tabel riwayat scan."></canvas></div>
        </x-panel>
    @endif

    <x-panel title="Riwayat scan" flush>
        @if ($scans->isEmpty())
            <x-empty>Belum ada scan untuk target ini.</x-empty>
        @else
            <x-scan-table :scans="$scans" :show-target="false" />
        @endif
    </x-panel>
    {{ $scans->links('components.pagination') }}
</x-layout>
