<x-layout title="Temuan">
    <x-slot:subtitle>Kondisi terakhir setiap masalah di semua target.</x-slot:subtitle>
    <form method="GET" class="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-6" x-data>
        <div class="lg:col-span-2">
            <x-field name="q" label="Cari">
                <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" class="input" placeholder="Judul, kode aturan, parameter, CWE">
            </x-field>
        </div>
        @foreach ([
            'severity' => ['Severity', App\Enums\Severity::cases()],
            'confidence' => ['Confidence', App\Enums\Confidence::cases()],
            'status' => ['Status', App\Enums\FindingStatus::cases()],
        ] as $name => [$label, $cases])
            <x-field :name="$name" :label="$label">
                <select id="{{ $name }}" name="{{ $name }}" class="input" @change="$el.form.submit()">
                    <option value="">Semua</option>
                    @foreach ($cases as $case)
                        <option value="{{ $case->value }}" @selected(($filters[$name] ?? null) === $case->value)>{{ $case->label() }}</option>
                    @endforeach
                </select>
            </x-field>
        @endforeach
        <x-field name="target" label="Target">
            <select id="target" name="target" class="input" @change="$el.form.submit()">
                <option value="">Semua</option>
                @foreach ($targets as $id => $name)
                    <option value="{{ $id }}" @selected((int) ($filters['target'] ?? 0) === $id)>{{ $name }}</option>
                @endforeach
            </select>
        </x-field>
    </form>
    <x-panel flush>
        @if ($findings->isEmpty())
            <x-empty>Tidak ada temuan yang cocok dengan filter.</x-empty>
        @else
            <x-finding-table :findings="$findings" show-target />
        @endif
    </x-panel>
    {{ $findings->links('components.pagination') }}
</x-layout>
