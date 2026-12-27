<?php

namespace App\Services\Scanner;

use App\Enums\FindingStatus;
use App\Enums\RetestStatus;
use App\Enums\RuleKind;
use App\Exceptions\Scanner\BlockedAddressException;
use App\Exceptions\Scanner\OutOfScopeException;
use App\Exceptions\Scanner\RequestFailedException;
use App\Models\Endpoint;
use App\Models\Finding;
use App\Services\Scanner\Active\ActiveScanner;
use App\Services\Scanner\Active\DomReflectionScanner;
use App\Services\Scanner\Active\ExposureCheck;
use App\Services\Scanner\Http\ScanHttpClient;
use App\Services\Scanner\Http\ScanHttpClientFactory;
use App\Services\Scanner\Passive\PassiveScanner;
use App\Services\Scanner\Support\FindingRecorder;
use App\Services\Scanner\Support\Issue;
use App\Services\Scanner\Support\RuleCatalog;
use Illuminate\Support\Str;

/**
 * Repeats only the check behind a single finding.
 */
class FindingRetester
{
    public function __construct(
        private ScanHttpClientFactory $clients,
        private PassiveScanner $passiveScanner,
        private ActiveScanner $activeScanner,
        private DomReflectionScanner $domScanner,
        private FindingRecorder $recorder,
    ) {}

    public function retest(Finding $finding): RetestStatus
    {
        $finding->loadMissing('scan.target', 'endpoint');
        $target = $finding->scan->target;

        if (! $target->isAuthorizedForScanning()) {
            return $this->conclude($finding, RetestStatus::Inconclusive, 'Izin target tidak berlaku. Verifikasi ulang kepemilikan target.');
        }

        $client = $this->clients->make($target, tlsTrusted: $finding->scan->tls_trusted);

        try {
            if ($obstacle = $this->obstacle($client, $finding)) {
                return $this->conclude($finding, RetestStatus::Inconclusive, $obstacle);
            }

            $issue = $this->reproduce($client, $finding);
        } catch (BlockedAddressException|OutOfScopeException|RequestFailedException $exception) {
            return $this->conclude($finding, RetestStatus::Inconclusive, $exception->getMessage());
        }

        return $issue === null
            ? $this->conclude($finding, RetestStatus::Fixed, 'Pemeriksaan yang sama tidak lagi menemukan masalah ini.')
            : $this->conclude($finding, RetestStatus::StillVulnerable, $issue->proof);
    }

    /**
     * A blocked or failing page looks "clean", so it must not count as fixed.
     */
    private function obstacle(ScanHttpClient $client, Finding $finding): ?string
    {
        $kind = RuleCatalog::get($finding->rule_code)->kind;

        if ($kind === RuleKind::Dom && ! $this->domScanner->isEnabled()) {
            return 'Headless worker tidak aktif, sehingga temuan DOM tidak dapat diuji ulang.';
        }

        if ($kind === RuleKind::Exposure || $finding->endpoint->method !== 'GET') {
            return null;
        }

        $status = $client->get($finding->endpoint->url)->status;
        $originalStatus = $finding->endpoint->status_code;
        $isObstructed = in_array($status, [401, 403, 406, 419, 429], true) || ($status >= 500 && $status !== $originalStatus);

        return $isObstructed ? "Halaman menjawab HTTP {$status}, sehingga hasil tidak dapat dipastikan." : null;
    }

    private function reproduce(ScanHttpClient $client, Finding $finding): ?Issue
    {
        $endpoint = $finding->endpoint;

        return match (RuleCatalog::get($finding->rule_code)->kind) {
            RuleKind::Passive => $this->reproducePassive($client, $finding, $endpoint),
            RuleKind::Exposure => $this->reproduceExposure($client, $finding, $endpoint),
            RuleKind::Probe => $this->activeScanner->probeRule($client, $endpoint, (string) $finding->parameter, $finding->rule_code),
            RuleKind::Dom => $this->domScanner->inspect($client, $endpoint)
                ->first(fn (Issue $issue): bool => $issue->parameter === $finding->parameter),
        };
    }

    private function reproducePassive(ScanHttpClient $client, Finding $finding, Endpoint $endpoint): ?Issue
    {
        $baseUrl = $finding->scan->target->base_url;

        $issues = match (true) {
            Str::startsWith($finding->rule_code, 'TLS_') => $this->reproduceTls($client, $baseUrl),
            Str::startsWith($finding->rule_code, 'CORS_') => $this->passiveScanner->checkCors($client, $baseUrl),
            $finding->rule_code === 'TRANSPORT_NO_HTTPS' => $this->passiveScanner->checkHttpsRedirect($client, $baseUrl),
            default => $this->passiveScanner->analyze($client->get($endpoint->url)),
        };

        return collect($issues)->first(fn (Issue $issue): bool => $this->recorder->fingerprint(
            $finding->scan->target_id, $endpoint, $issue,
        ) === $finding->fingerprint_hash);
    }

    /**
     * @return list<Issue>
     */
    private function reproduceTls(ScanHttpClient $client, string $baseUrl): array
    {
        $report = $this->passiveScanner->inspectTls($client, $baseUrl)
            ?? throw new RequestFailedException('Koneksi TLS tidak dapat dibuat.');

        return $this->passiveScanner->analyzeTls($report);
    }

    private function reproduceExposure(ScanHttpClient $client, Finding $finding, Endpoint $endpoint): ?Issue
    {
        $path = parse_url($endpoint->url, PHP_URL_PATH);
        $check = collect(ExposureCheck::forHost($finding->scan->target->host()))->firstWhere('path', $path);

        return $check === null ? null : $this->activeScanner->checkExposure($client, $check, $endpoint->url);
    }

    private function conclude(Finding $finding, RetestStatus $result, string $message): RetestStatus
    {
        $changes = match (true) {
            $result === RetestStatus::Fixed => ['status' => FindingStatus::Fixed, 'verified_fixed_at' => now()],
            $result === RetestStatus::StillVulnerable && $finding->status === FindingStatus::Fixed => ['status' => FindingStatus::Open, 'verified_fixed_at' => null],
            default => [],
        };

        $finding->update([
            ...$changes,
            'retest_status' => $result,
            'retest_message' => Str::limit($message, 450),
            'retested_at' => now(),
        ]);

        return $result;
    }
}
