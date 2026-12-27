@foreach (['success' => 'border-good', 'warning' => 'border-medium', 'error' => 'border-critical'] as $type => $border)
    @if (session($type))
        <div role="status" class="rounded-md border-l-4 {{ $border }} bg-panel px-4 py-3 text-sm">{{ session($type) }}</div>
    @endif
@endforeach
