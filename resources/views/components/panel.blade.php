@props(['title' => null, 'flush' => false])
<section {{ $attributes->merge(['class' => 'min-w-0 rounded-lg border border-line bg-panel']) }}>
    @if ($title)
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3">
            <h2 class="font-semibold">{{ $title }}</h2>
            {{ $actions ?? '' }}
        </div>
    @endif
    <div @class(['p-4' => ! $flush, 'overflow-x-auto' => $flush])>{{ $slot }}</div>
</section>
