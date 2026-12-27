@props(['title', 'wide' => false])
<!DOCTYPE html>
<html lang="id" class="scheme-dark">
<head>
    <x-head :title="$title" />
</head>
<body class="flex min-h-screen items-center justify-center bg-canvas p-4 text-ink antialiased">
    <main @class(['flex w-full flex-col gap-6', 'max-w-3xl' => $wide, 'max-w-sm' => ! $wide])>
        <div>
            <p class="text-sm text-muted">Web Vulnerability Scanner</p>
            <h1 class="text-2xl font-semibold">{{ $title }}</h1>
        </div>
        <x-flash />
        {{ $slot }}
    </main>
</body>
</html>
