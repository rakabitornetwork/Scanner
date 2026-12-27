<x-layout title="Scan">
    <form method="GET" class="grid grid-cols-2 items-end gap-3 sm:flex sm:flex-wrap" x-data @change="$el.submit()">
        <x-field name="status" label="Status">
            <select id="status" name="status" class="input">
                <option value="">Semua status</option>
                @foreach (App\Enums\ScanStatus::cases() as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? null) === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field name="mode" label="Mode">
            <select id="mode" name="mode" class="input">
                <option value="">Semua mode</option>
                @foreach (App\Enums\ScanMode::cases() as $mode)
                    <option value="{{ $mode->value }}" @selected(($filters['mode'] ?? null) === $mode->value)>{{ $mode->label() }}</option>
                @endforeach
            </select>
        </x-field>
        <noscript><button class="btn">Terapkan</button></noscript>
    </form>
    <x-panel flush>
        @if ($scans->isEmpty())
            <x-empty>Tidak ada scan yang cocok. Scan dimulai dari halaman <a href="{{ route('targets.index') }}" class="text-accent underline">target</a>.</x-empty>
        @else
            <x-scan-table :scans="$scans" />
        @endif
    </x-panel>
    {{ $scans->links('components.pagination') }}
</x-layout>
