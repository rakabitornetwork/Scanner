@props(['status'])
@php
    $color = match ($status) {
        App\Enums\ScanStatus::Completed => 'border-muted',
        App\Enums\ScanStatus::Failed => 'border-critical',
        App\Enums\ScanStatus::Running => 'border-accent',
        App\Enums\ScanStatus::Paused, App\Enums\ScanStatus::Stopping => 'border-medium',
        default => 'border-line',
    };
@endphp
<span class="inline-block rounded-full border {{ $color }} px-2.5 py-0.5 text-xs whitespace-nowrap">{{ $status->label() }}</span>
