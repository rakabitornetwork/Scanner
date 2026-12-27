@props(['value' => null])
@php $current = $value === null ? null : App\Enums\ScoreGrade::fromScore($value); @endphp
<ul {{ $attributes->class('flex flex-col gap-1 text-sm') }} aria-label="Arti skor">
    @foreach (App\Enums\ScoreGrade::cases() as $grade)
        <li @class(["grade-{$grade->value} flex items-center gap-3 rounded-md px-3 py-1.5", 'bg-(--grade)/12 font-medium' => $grade === $current, 'text-muted' => $grade !== $current]) @if ($grade === $current) aria-current="true" @endif>
            <span class="size-2.5 shrink-0 rounded-full bg-(--grade)" aria-hidden="true"></span>
            <span class="flex-1">{{ $grade->label() }}</span>
            <span class="tabular-nums">{{ $grade->minimum() }}–{{ $grade->maximum() }}</span>
        </li>
    @endforeach
</ul>
