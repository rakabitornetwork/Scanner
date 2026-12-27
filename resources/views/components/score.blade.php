@props(['value'])
@if ($value === null)
    <span class="text-muted">Belum ada</span>
@else
    <span class="tabular-nums"><span class="font-semibold">{{ $value }}</span><span class="text-muted">/100</span></span>
@endif
