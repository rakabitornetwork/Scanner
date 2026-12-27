@foreach (['success' => 'good', 'warning' => 'medium', 'error' => 'critical'] as $type => $tone)
    @if (session($type))
        <x-notice :tone="$tone" role="status">{{ session($type) }}</x-notice>
    @endif
@endforeach
