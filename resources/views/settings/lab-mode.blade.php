<x-layout title="Pengaturan">
    <x-panel title="Mode lab">
        <x-slot:actions>
            <span class="inline-block rounded-full border {{ $isEnabled ? 'border-medium' : 'border-line' }} px-2.5 py-0.5 text-xs">{{ $isEnabled ? 'Aktif' : 'Nonaktif' }}</span>
        </x-slot:actions>
        <div class="flex max-w-2xl flex-col gap-5 text-sm">
            <p>Mode lab mengizinkan scan ke aplikasi di server ini atau jaringan privat, misalnya <code class="font-mono text-xs">127.0.0.1</code> dan <code class="font-mono text-xs">192.168.x.x</code>. Hanya target yang dicentang sebagai <strong>Profil lab</strong> yang terpengaruh.</p>
            <ul class="flex list-disc flex-col gap-1 pl-5 text-muted">
                <li>Target lab tidak memerlukan bukti kepemilikan DNS atau berkas.</li>
                <li>Pada mode scan Aktif dan Penuh, formulir POST target lab ikut diuji, sehingga datanya dapat berubah.</li>
                <li>Alamat metadata cloud tetap diblokir.</li>
            </ul>

            <form method="POST" action="{{ route('lab-mode.update') }}" class="flex max-w-sm flex-col gap-4">
                @csrf
                @method('PUT')
                <input type="hidden" name="enabled" value="{{ $isEnabled ? '0' : '1' }}">
                @if ($isEnabled)
                    <p class="text-muted">Setelah dinonaktifkan, scan lab yang sedang berjalan akan gagal pada request berikutnya.</p>
                    <div><button class="btn max-sm:w-full">Nonaktifkan mode lab</button></div>
                @else
                    <x-field name="current_password" label="Kata sandi Anda" hint="Diperlukan karena pengaturan ini melonggarkan pengaman jaringan.">
                        <input id="current_password" name="current_password" type="password" class="input" autocomplete="current-password" required>
                    </x-field>
                    <div><button class="btn-primary max-sm:w-full">Aktifkan mode lab</button></div>
                @endif
            </form>
        </div>
    </x-panel>
</x-layout>
