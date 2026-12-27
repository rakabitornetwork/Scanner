@props(['title', 'wide' => false])
<!DOCTYPE html>
<html lang="id" class="scheme-dark">
<head>
    <x-head :title="$title" />
</head>
<body @class(['flex min-h-screen justify-center bg-canvas px-4 text-ink antialiased', 'items-start py-8 sm:py-14' => $wide, 'items-start py-8 sm:items-center' => ! $wide])>
    <main @class(['flex w-full flex-col gap-6', 'max-w-4xl' => $wide, 'max-w-sm' => ! $wide])>
        <x-brand />
        <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ $title }}</h1>
        <x-flash />
        {{ $slot }}
    </main>
</body>
</html>
