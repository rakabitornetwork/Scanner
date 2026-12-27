<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laporan scan #{{ $scan->id }} – {{ $scan->target->name }}</title>
    <script src="{{ asset('js/report.js') }}" defer></script>
    <style>
        :root { color-scheme: light; }
        body { font: 14px/1.55 system-ui, sans-serif; color: #191919; background: #fff; max-width: 60rem; margin: 0 auto; padding: 2rem 1.5rem; }
        h1 { font-size: 1.7rem; margin: 0 0 .25rem; } h2 { font-size: 1.25rem; margin: 2rem 0 .75rem; } h3 { font-size: 1.05rem; margin: 0; }
        table { border-collapse: collapse; width: 100%; } th, td { text-align: left; padding: .4rem .6rem .4rem 0; border-bottom: 1px solid #ddd; vertical-align: top; }
        th { font-weight: 600; } pre { background: #f5f5f5; border: 1px solid #ddd; padding: .7rem; white-space: pre-wrap; overflow-wrap: anywhere; font-size: 11.5px; }
        code { font-size: .9em; } .muted { color: #666; } .break { overflow-wrap: anywhere; }
        article { border-top: 2px solid #191919; padding-top: 1rem; margin-top: 2rem; } button { padding: .5rem 1rem; }
        .severity { display: inline-block; border: 1px solid #191919; border-radius: 3px; padding: 0 .4rem; font-weight: 600; }
        .grade { display: inline-block; border: 1px solid; border-radius: 99px; padding: 0 .7rem; }
        .excellent { color: #0b6b43; } .good { color: #4d6b0c; } .fair { color: #855800; } .poor { color: #a8400c; } .bad { color: #b0151f; }
        @media print { body { padding: 0; max-width: none; } .no-print { display: none; } h2, h3 { break-after: avoid; } pre { break-inside: avoid; } @page { margin: 16mm; } }
    </style>
</head>
<body>
    <p class="no-print"><button type="button" id="print">Cetak atau simpan sebagai PDF</button></p>
    <h1>Laporan keamanan: {{ $scan->target->name }}</h1>
    <p class="muted break">{{ $scan->target->base_url }}</p>
    <table>
        <tr><th>Scan</th><td>#{{ $scan->id }}, mode {{ $scan->mode->label() }}, status {{ $scan->status->label() }}</td></tr>
        <tr><th>Waktu</th><td>{{ $scan->started_at?->format('d/m/Y H:i') ?? '–' }} sampai {{ $scan->finished_at?->format('d/m/Y H:i') ?? '–' }} ({{ config('app.timezone') }})</td></tr>
        <tr><th>Skor keamanan</th><td>@if ($scan->security_score === null) Belum ada @else @php $grade = App\Enums\ScoreGrade::fromScore($scan->security_score); @endphp<strong class="grade {{ $grade->value }}">{{ $scan->security_score }} dari 100 · {{ $grade->label() }}</strong> @endif</td></tr>
        <tr><th>Izin</th><td>Dinyatakan oleh {{ $scan->consent_by }} pada {{ $scan->consent_at->format('d/m/Y H:i') }}</td></tr>
        @if ($scan->notice)
            <tr><th>Catatan</th><td class="break">{{ $scan->notice }}</td></tr>
        @endif
    </table>

    <h2>Ringkasan</h2>
    <table>
        <tr>@foreach (App\Enums\Severity::cases() as $severity)<th>{{ $severity->label() }}</th>@endforeach</tr>
        <tr>@foreach (App\Enums\Severity::cases() as $severity)<td>{{ $findings->where('severity', $severity)->count() }}</td>@endforeach</tr>
    </table>
    <p class="muted">Pemindaian otomatis tidak menemukan semua kelemahan. Tinjau manual temuan dengan confidence Medium atau Low sebelum mengambil keputusan.</p>

    <h2>Temuan ({{ $findings->count() }})</h2>
    @forelse ($findings as $finding)
        <article>
            <h3>{{ $loop->iteration }}. {{ $finding->title }}</h3>
            <p><span class="severity">{{ $finding->severity->label() }}</span> risiko {{ number_format($finding->risk_score, 1) }}, confidence {{ $finding->confidence->label() }}, {{ $finding->cwe }}, {{ $finding->owasp }}, status {{ $finding->status->label() }}</p>
            <p class="break"><strong>{{ $finding->endpoint->method }}</strong> {{ $finding->endpoint->display_url }}@if ($finding->parameter), parameter <code>{{ $finding->parameter }}</code>@endif</p>
            <p class="break">{{ $finding->evidence_sanitized['proof'] ?? '' }}</p>
            @if ($finding->status_note)<p class="break">Catatan: {{ $finding->status_note }}</p>@endif
            @if (filled($finding->evidence_sanitized['request'] ?? null))<pre>{{ $finding->evidence_sanitized['request'] }}</pre>@endif
            @if (filled($finding->evidence_sanitized['response'] ?? null))<pre>{{ $finding->evidence_sanitized['response'] }}</pre>@endif
            <div>{!! Str::markdown($finding->remediation_md, ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}</div>
        </article>
    @empty
        <p>Tidak ada temuan.</p>
    @endforelse
</body>
</html>
