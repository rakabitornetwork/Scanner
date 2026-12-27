<x-guest-layout title="Ganti kata sandi">
    <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-4 rounded-xl border border-line bg-panel p-4 sm:p-5">
        @csrf
        @method('PUT')
        <x-field name="current_password" label="Kata sandi saat ini">
            <input id="current_password" name="current_password" type="password" class="input" autocomplete="current-password" required>
        </x-field>
        <x-field name="password" label="Kata sandi baru" hint="Minimal 12 karakter dengan huruf besar, huruf kecil, dan angka.">
            <input id="password" name="password" type="password" class="input" autocomplete="new-password" required>
        </x-field>
        <x-field name="password_confirmation" label="Ulangi kata sandi baru">
            <input id="password_confirmation" name="password_confirmation" type="password" class="input" autocomplete="new-password" required>
        </x-field>
        <button class="btn-primary">Simpan kata sandi</button>
    </form>
    @unless (auth()->user()->must_change_password)
        <a href="{{ route('dashboard') }}" class="text-sm text-accent underline">Kembali ke dashboard</a>
    @endunless
</x-guest-layout>
