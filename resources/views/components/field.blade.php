@props(['name', 'label', 'hint' => null])
<div class="flex flex-col gap-1.5">
    <label for="{{ $name }}" class="text-sm font-medium">{{ $label }}</label>
    {{ $slot }}
    @if ($hint)
        <p class="text-xs text-muted">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="text-sm text-high" role="alert">{{ $message }}</p>
    @enderror
</div>
