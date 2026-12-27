@if ($paginator->hasPages())
    <nav class="flex items-center justify-between text-sm" aria-label="Navigasi halaman">
        <span class="text-muted">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} dari {{ $paginator->total() }}</span>
        <span class="flex gap-2">
            @unless ($paginator->onFirstPage())
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn">Sebelumnya</a>
            @endunless
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn">Berikutnya</a>
            @endif
        </span>
    </nav>
@endif
