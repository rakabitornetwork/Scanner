<x-layout title="Tambah target">
    <form method="POST" action="{{ route('targets.store') }}" class="flex flex-col gap-6">
        @include('targets.form', ['target' => $target])
        <div class="flex gap-2">
            <button class="btn-primary max-sm:flex-1">Simpan target</button>
            <a href="{{ route('targets.index') }}" class="btn">Batal</a>
        </div>
    </form>
</x-layout>
