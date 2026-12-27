<x-layout :title="$finding->title">
    <x-slot:subtitle>
        <a href="{{ route('targets.show', $finding->scan->target) }}" class="hover:text-accent">{{ $finding->scan->target->name }}</a> ·
        <a href="{{ route('scans.show', $finding->scan) }}" class="hover:text-accent">Scan #{{ $finding->scan->id }}</a>
    </x-slot:subtitle>
    <x-slot:actions>
        <form method="POST" action="{{ route('findings.retest.store', $finding) }}">
            @csrf
            <button class="btn-primary" @disabled($finding->retest_status === App\Enums\RetestStatus::Queued)>Uji ulang temuan ini</button>
        </form>
    </x-slot:actions>

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="flex min-w-0 flex-col gap-6">
            <x-panel title="Bukti">
                <div class="flex flex-col gap-4 text-sm">
                    <p class="break-words">{{ $finding->evidence_sanitized['proof'] ?? '' }}</p>
                    @foreach (['request' => 'Request', 'response' => 'Respons'] as $key => $label)
                        @if (filled($finding->evidence_sanitized[$key] ?? null))
                            <div>
                                <h3 class="mb-1 font-medium">{{ $label }}</h3>
                                <pre class="max-h-96 overflow-auto rounded-md border border-line bg-canvas p-3 font-mono text-xs break-all whitespace-pre-wrap">{{ $finding->evidence_sanitized[$key] }}</pre>
                            </div>
                        @endif
                    @endforeach
                    <p class="text-xs text-muted">Nilai yang tampak seperti rahasia disamarkan sebelum disimpan.</p>
                </div>
            </x-panel>
            <x-panel title="Langkah perbaikan">
                <div class="prose-remedy">{!! Str::markdown($finding->remediation_md, ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}</div>
            </x-panel>
        </div>

        <div class="flex flex-col gap-6">
            <x-panel title="Rincian">
                <dl class="grid grid-cols-[7rem_minmax(0,1fr)] gap-x-3 gap-y-2.5 text-sm">
                    <dt class="text-muted">Severity</dt><dd><x-severity :level="$finding->severity" /></dd>
                    <dt class="text-muted">Skor risiko</dt><dd class="tabular-nums">{{ number_format($finding->risk_score, 1) }} dari 10</dd>
                    <dt class="text-muted">Confidence</dt><dd>{{ $finding->confidence->label() }}</dd>
                    <dt class="text-muted">Kode aturan</dt><dd class="font-mono text-xs break-all">{{ $finding->rule_code }}</dd>
                    <dt class="text-muted">CWE</dt><dd><a class="text-accent underline" rel="noreferrer" target="_blank" href="https://cwe.mitre.org/data/definitions/{{ Str::after($finding->cwe, 'CWE-') }}.html">{{ $finding->cwe }}</a></dd>
                    <dt class="text-muted">OWASP</dt><dd>{{ $finding->owasp }}</dd>
                    <dt class="text-muted">Endpoint</dt><dd class="text-xs break-all">{{ $finding->endpoint->method }} {{ $finding->endpoint->display_url }}</dd>
                    <dt class="text-muted">Parameter</dt><dd class="font-mono text-xs break-all">{{ $finding->parameter ?? '–' }}</dd>
                    <dt class="text-muted">Ditemukan di</dt><dd>{{ $finding->occurrences }} halaman</dd>
                </dl>
            </x-panel>

            <x-panel title="Status">
                <div class="flex flex-col gap-4 text-sm" x-data="{ status: '{{ $finding->status->value }}' }">
                    <p class="font-medium">{{ $finding->status->label() }}@if ($finding->verified_fixed_at) <span class="font-normal text-muted">sejak {{ $finding->verified_fixed_at->format('d/m/Y H:i') }}</span>@endif</p>
                    @if ($finding->retest_status)
                        <div class="rounded-md bg-canvas p-3">
                            <p>{{ $finding->retest_status->label() }}@if ($finding->retested_at) <span class="text-muted">({{ $finding->retested_at->format('d/m/Y H:i') }})</span>@endif</p>
                            @if ($finding->retest_message)
                                <p class="mt-1 break-words text-muted">{{ $finding->retest_message }}</p>
                            @endif
                        </div>
                    @endif
                    <form method="POST" action="{{ route('findings.update', $finding) }}" class="flex flex-col gap-3">
                        @csrf
                        @method('PUT')
                        <x-field name="status" label="Ubah status" hint="Fixed (Verified) hanya diberikan oleh uji ulang atau scan berikutnya.">
                            <select id="status" name="status" class="input" x-model="status">
                                @if ($finding->status === App\Enums\FindingStatus::Fixed)
                                    <option value="fixed" disabled>Fixed (Verified)</option>
                                @endif
                                @foreach (App\Enums\FindingStatus::manual() as $status)
                                    <option value="{{ $status->value }}">{{ $status->label() }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <x-field name="status_note" label="Catatan">
                            <textarea id="status_note" name="status_note" rows="3" maxlength="1000" class="input" :required="status === 'accepted_risk'">{{ old('status_note', $finding->status_note) }}</textarea>
                        </x-field>
                        <button class="btn">Simpan status</button>
                    </form>
                </div>
            </x-panel>
        </div>
    </div>
</x-layout>
