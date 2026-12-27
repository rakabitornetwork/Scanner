@props(['level'])
@php
    $color = match ($level) {
        App\Enums\Severity::Critical => 'bg-critical',
        App\Enums\Severity::High => 'bg-high',
        App\Enums\Severity::Medium => 'bg-medium',
        App\Enums\Severity::Low => 'bg-low',
        App\Enums\Severity::Info => 'bg-info',
    };
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2 text-sm font-medium whitespace-nowrap']) }}>
    <span class="size-2.5 shrink-0 rounded-sm {{ $color }}" aria-hidden="true"></span>{{ $level->label() }}
</span>
