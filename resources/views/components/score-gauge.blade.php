@props(['value', 'emptyLabel' => 'Belum dinilai', 'emptyText' => null])
@php
    $grade = $value === null ? null : App\Enums\ScoreGrade::fromScore($value);
    $angle = M_PI * (1 - ($value ?? 0) / 100);
@endphp
<div {{ $attributes->class(['flex flex-col items-center text-center', 'grade-'.($grade?->value ?? 'none')]) }}>
    <div class="relative w-full max-w-60">
        <svg viewBox="0 0 200 112" class="block w-full" fill="none" aria-hidden="true">
            @foreach (App\Enums\ScoreGrade::cases() as $band)
                @php $end = $band->maximum() === 100 ? 100 : $band->maximum() + 1; @endphp
                <path d="M14 100 A86 86 0 0 1 186 100" pathLength="100" stroke-width="{{ $band === $grade ? 14 : 8 }}"
                    stroke-dasharray="{{ $end - $band->minimum() - ($end === 100 ? 0 : 1) }} 200" stroke-dashoffset="-{{ $band->minimum() }}"
                    @class(["grade-{$band->value} stroke-(--grade)", 'opacity-30' => $band !== $grade]) />
            @endforeach
            @if ($grade !== null)
                <circle cx="{{ round(100 + 86 * cos($angle), 2) }}" cy="{{ round(100 - 86 * sin($angle), 2) }}" r="4" class="fill-ink stroke-panel" stroke-width="2.5" />
            @endif
        </svg>
        <p class="absolute inset-x-0 bottom-0 leading-none tabular-nums">
            @if ($grade === null)
                <span class="text-4xl font-semibold text-muted">–</span>
            @else
                <span class="text-6xl font-semibold tracking-tight">{{ $value }}</span><span class="text-sm text-muted">/100</span>
            @endif
        </p>
    </div>
    <p class="mt-3 text-lg font-semibold text-(--grade)">{{ $grade?->label() ?? $emptyLabel }}</p>
    @if ($grade !== null || $emptyText !== null)
        <p class="mt-1 max-w-60 text-sm text-balance text-muted">{{ $grade?->advice() ?? $emptyText }}</p>
    @endif
</div>
