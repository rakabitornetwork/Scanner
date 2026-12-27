@props(['title'])
<!DOCTYPE html>
<html lang="id" class="scheme-dark">
<head>
    <x-head :title="$title" />
    @stack('scripts')
    <script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.17.6/dist/cdn.min.js" integrity="sha384-xIMl+lkjsDN8G/RIDBscY4bn6EwDgUiYfxXAt02gtaARqjJCvekwd9j1fMnY6n5x" crossorigin="anonymous" defer></script>
</head>
<body class="min-h-screen bg-canvas text-ink antialiased" x-data="{ menuOpen: false, menuUsed: false }" @keydown.escape.window="menuOpen = false">
    @php
        $navigation = [
            'Dashboard' => ['dashboard', 'dashboard'],
            'Target' => ['targets.index', 'targets.*'],
            'Scan' => ['scans.index', 'scans.*'],
            'Temuan' => ['findings.index', 'findings.*'],
            'Audit log' => ['audit-logs.index', 'audit-logs.*'],
            'Pengaturan' => ['lab-mode.edit', 'lab-mode.*'],
        ];
    @endphp

    <div class="lg:grid lg:grid-cols-[14rem_minmax(0,1fr)]">
        <div class="fixed inset-0 z-10 bg-canvas/70 lg:hidden" x-show="menuOpen" x-transition.opacity.duration.200ms x-cloak @click="menuOpen = false" aria-hidden="true"></div>
        <aside class="sticky top-0 z-20 border-b border-line bg-panel lg:flex lg:h-screen lg:flex-col lg:border-r lg:border-b-0">
            <div class="relative z-10 flex items-center justify-between bg-panel px-4 py-2 lg:px-5 lg:py-4">
                <a href="{{ route('dashboard') }}" class="flex" aria-label="Web Vuln Scanner, dashboard"><x-brand /></a>
                <button type="button" class="btn lg:hidden" @click="menuUsed = true; menuOpen = ! menuOpen" aria-controls="main-menu" :aria-expanded="menuOpen" x-text="menuOpen ? 'Tutup' : 'Menu'">Menu</button>
            </div>
            {{-- Transitions start with the first tap, so the menu does not fade out while the page loads. --}}
            <div id="main-menu" class="absolute inset-x-0 top-full flex max-h-[calc(100dvh-100%)] flex-col overflow-y-auto overscroll-contain border-y border-line bg-panel shadow-2xl max-lg:invisible max-lg:-translate-y-4 max-lg:opacity-0 motion-reduce:transition-none lg:static lg:max-h-none lg:flex-1 lg:border-0 lg:shadow-none" :class="{ 'transition-[opacity,translate,visibility] duration-200 ease-out': menuUsed, 'max-lg:visible! max-lg:translate-y-0! max-lg:opacity-100!': menuOpen }">
                <nav class="flex flex-col gap-1 px-3 py-3 lg:flex-1 lg:pt-0" aria-label="Navigasi utama">
                    @foreach ($navigation as $label => [$route, $pattern])
                        <a href="{{ route($route) }}" @class([
                            'rounded-md px-3 py-3 text-sm lg:py-2',
                            'bg-raised font-medium text-ink' => request()->routeIs($pattern),
                            'text-muted hover:text-ink' => ! request()->routeIs($pattern),
                        ]) @if (request()->routeIs($pattern)) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                    @if (config('scanner.quick_check.enabled'))
                        <a href="{{ route('quick-check.create') }}" class="rounded-md px-3 py-3 text-sm text-muted hover:text-ink lg:py-2">Cek Cepat</a>
                    @endif
                </nav>
                <div class="flex flex-col gap-2 border-t border-line px-6 py-4 text-sm lg:px-5">
                    <p class="truncate text-muted" title="{{ auth()->user()->email }}">{{ auth()->user()->email }}</p>
                    <div class="flex gap-4">
                        <a href="{{ route('password.edit') }}" class="py-2 hover:text-accent lg:py-0">Kata sandi</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="py-2 hover:text-accent lg:py-0">Keluar</button>
                        </form>
                    </div>
                </div>
            </div>
        </aside>

        <main class="mx-auto flex w-full max-w-7xl min-w-0 flex-col gap-6 px-4 py-6 lg:px-8">
            <header class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <h1 class="text-2xl font-semibold tracking-tight text-balance sm:text-3xl">{{ $title }}</h1>
                    @isset($subtitle)
                        <div class="mt-1 text-sm break-words text-muted">{{ $subtitle }}</div>
                    @endisset
                </div>
                @isset($actions)
                    <div class="flex flex-wrap gap-2">{{ $actions }}</div>
                @endisset
            </header>

            @if ($isLabModeEnabled)
                <p class="text-sm text-muted">Mode lab aktif: target lab dapat menjangkau jaringan privat. <a href="{{ route('lab-mode.edit') }}" class="text-accent underline">Ubah</a></p>
            @endif

            <x-flash />

            {{ $slot }}
        </main>
    </div>
</body>
</html>
