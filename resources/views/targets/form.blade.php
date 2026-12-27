@csrf
<x-panel title="Identitas dan scope">
    <div class="flex max-w-2xl flex-col gap-5">
        <x-field name="name" label="Nama">
            <input id="name" name="name" value="{{ old('name', $target->name) }}" class="input" required maxlength="255">
        </x-field>
        <x-field name="base_url" label="URL dasar" hint="Scan dikunci ke host dan port ini. Mengganti host membatalkan verifikasi dan menghapus kredensial tersimpan.">
            <input id="base_url" name="base_url" type="url" value="{{ old('base_url', $target->base_url) }}" class="input" placeholder="https://aplikasi.contoh.id/" required>
        </x-field>
        <x-field name="scope_regex" label="Pola scope (opsional)" hint="Ekspresi reguler yang harus cocok dengan URL lengkap, misalnya /app/ untuk membatasi ke satu bagian situs.">
            <input id="scope_regex" name="scope_regex" value="{{ old('scope_regex', $target->scope_regex) }}" class="input font-mono" maxlength="500">
        </x-field>
        <x-field name="start_urls" label="URL awal (opsional)" hint="Satu URL atau path per baris, misalnya /portal. Untuk halaman yang tidak ditautkan, atau aplikasi JavaScript yang halamannya tidak ditemukan otomatis.">
            <textarea id="start_urls" name="start_urls" rows="4" class="input font-mono" maxlength="20000">{{ old('start_urls', implode("\n", $target->start_urls ?? [])) }}</textarea>
        </x-field>
        @if ($isLabModeEnabled || $target->lab_mode)
            <div>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="lab_mode" value="1" class="mt-1" @checked(old('lab_mode', $target->lab_mode))>
                    <span>Profil lab: target ada di loopback atau jaringan privat. Verifikasi kepemilikan dilewati, dan alamat publik ditolak.</span>
                </label>
                @error('lab_mode')
                    <p class="mt-1 text-sm text-high" role="alert">{{ $message }}</p>
                @enderror
            </div>
        @else
            <p class="text-sm text-muted">Memindai aplikasi di server ini atau jaringan privat? <a href="{{ route('lab-mode.edit') }}" class="text-accent underline">Aktifkan mode lab</a> lebih dulu.</p>
        @endif
    </div>
</x-panel>

<x-panel title="Kredensial target (opsional)">
    <div class="flex max-w-2xl flex-col gap-5">
        <p class="text-sm text-muted">Disimpan terenkripsi dan tidak pernah ditampilkan lagi. Pakai akun uji dengan hak akses minimum.
            @if ($target->auth_encrypted)
                Kredensial sudah tersimpan; biarkan kosong untuk mempertahankannya.
            @endif
        </p>
        <x-field name="auth_cookie" label="Cookie">
            <input id="auth_cookie" name="auth_cookie" type="password" class="input font-mono" placeholder="session=…" autocomplete="off">
        </x-field>
        <x-field name="auth_bearer" label="Bearer token">
            <input id="auth_bearer" name="auth_bearer" type="password" class="input font-mono" autocomplete="off">
        </x-field>
        <x-field name="auth_headers" label="Header khusus" hint="Satu header per baris, misalnya X-Api-Key: nilai">
            <textarea id="auth_headers" name="auth_headers" rows="3" class="input font-mono" autocomplete="off"></textarea>
        </x-field>
        @if ($target->auth_encrypted)
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="clear_auth" value="1"> Hapus kredensial tersimpan</label>
        @endif
    </div>
</x-panel>
