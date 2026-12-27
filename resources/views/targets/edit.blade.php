<x-layout title="Ubah target">
    <x-slot:subtitle>{{ $target->name }}</x-slot:subtitle>
    <form method="POST" action="{{ route('targets.update', $target) }}" class="flex flex-col gap-6">
        @method('PUT')
        @include('targets.form', ['target' => $target])
        <div class="flex gap-2">
            <button class="btn-primary max-sm:flex-1">Simpan perubahan</button>
            <a href="{{ route('targets.show', $target) }}" class="btn">Batal</a>
        </div>
    </form>

    <x-panel title="Hapus target">
        <form method="POST" action="{{ route('targets.destroy', $target) }}" class="flex flex-wrap items-center justify-between gap-4" x-data x-confirm="Hapus target ini beserta semua scan dan temuannya?">
            @csrf
            @method('DELETE')
            <p class="text-sm text-muted">Semua scan, endpoint, dan temuan target ini ikut terhapus. Audit log tetap disimpan.</p>
            <button class="btn-danger max-sm:w-full">Hapus target</button>
        </form>
    </x-panel>
</x-layout>
