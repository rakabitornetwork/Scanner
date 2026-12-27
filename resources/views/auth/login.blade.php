<x-guest-layout title="Masuk">
    <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-4 rounded-xl border border-line bg-panel p-4 sm:p-5">
        @csrf
        <x-field name="email" label="Email">
            <input id="email" name="email" type="email" value="{{ old('email') }}" class="input" autocomplete="username" required autofocus>
        </x-field>
        <x-field name="password" label="Kata sandi">
            <input id="password" name="password" type="password" class="input" autocomplete="current-password" required>
        </x-field>
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="remember" value="1"> Tetap masuk di perangkat ini
        </label>
        <button class="btn-primary">Masuk</button>
    </form>
    <p class="text-xs text-muted">Gunakan hanya untuk aplikasi yang Anda miliki atau yang izin pengujiannya Anda pegang secara tertulis. Semua tindakan dicatat.</p>
    @if (config('scanner.quick_check.enabled'))
        <p class="text-sm"><a href="{{ route('quick-check.create') }}" class="text-accent underline">Cek Cepat tanpa akun</a></p>
    @endif
</x-guest-layout>
