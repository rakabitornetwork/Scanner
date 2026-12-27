@props(['tone' => 'medium'])
@php
    $color = match ($tone) {
        'good' => 'border-grade-excellent/40 bg-grade-excellent/10',
        'critical' => 'border-critical/50 bg-critical/10',
        default => 'border-medium/40 bg-medium/10',
    };
@endphp
<div {{ $attributes->class(['rounded-lg border px-4 py-3 text-sm break-words', $color]) }}>{{ $slot }}</div>
