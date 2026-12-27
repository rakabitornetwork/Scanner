@props(['value'])
@if ($value === null)
    <span class="text-muted">Belum ada</span>
@else
    @php $grade = App\Enums\ScoreGrade::fromScore($value); @endphp
    <span class="grade-{{ $grade->value }} inline-flex items-center gap-2 rounded-full bg-(--grade)/12 py-0.5 pr-3 pl-1 text-sm whitespace-nowrap">
        <span class="min-w-8 rounded-full bg-(--grade) px-2 text-center font-semibold text-canvas tabular-nums">{{ $value }}</span>
        <span class="text-(--grade)">{{ $grade->label() }}</span>
    </span>
@endif
