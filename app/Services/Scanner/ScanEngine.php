<?php

namespace App\Services\Scanner;

use App\Enums\ScanPhase;
use App\Enums\ScanStatus;
use App\Exceptions\Scanner\BlockedAddressException;
use App\Exceptions\Scanner\CircuitOpenException;
use App\Exceptions\Scanner\OutOfScopeException;
use App\Exceptions\Scanner\RequestBudgetExhaustedException;
use App\Exceptions\Scanner\RequestFailedException;
use App\Exceptions\Scanner\ScanInterruptedException;
use App\Jobs\VerifyDomReflectionJob;
use App\Models\Endpoint;
use App\Models\Scan;
use App\Services\Scanner\Active\ActiveScanner;
use App\Services\Scanner\Active\ExposureCheck;
use App\Services\Scanner\Active\HeadlessBrowser;
use App\Services\Scanner\Http\HttpExchange;
use App\Services\Scanner\Http\ScanHttpClient;
use App\Services\Scanner\Http\ScanHttpClientFactory;
use App\Services\Scanner\Passive\PassiveScanner;
use App\Services\Scanner\Support\FindingRecorder;
use App\Services\Scanner\Support\Issue;
use App\Services\Scanner\Support\ScanDiffer;
use App\Services\Scanner\Support\SecurityScorer;
use App\Services\Scanner\Support\UrlKey;
use Illuminate\Support\Str;

/**
 * Runs a scan in short slices. All state lives in the database, so any worker can continue where the last one stopped.
 */
class ScanEngine
{
    public function __construct(
        private ScanHttpClientFactory $clients,
        private Crawler $crawler,
        private PassiveScanner $passiveScanner,
        private ActiveScanner $activeScanner,
        private FindingRecorder $recorder,
        private SecurityScorer $scorer,
        private ScanDiffer $differ,
        private HeadlessBrowser $browser,
    ) {}

    /**
     * Work on the scan until it ends, is interrupted, or the time slice is used up.
     *
     * @return bool Whether another slice is needed
     */
    public function runSlice(Scan $scan): bool
    {
        $deadline = microtime(true) + config('scanner.limits.slice_seconds');
        $client = $this->clients->make($scan->target, new ScanGate($scan), $scan->tls_trusted);

        try {
            while ($scan->phase !== ScanPhase::Finalize) {
                if (microtime(true) >= $deadline) {
                    return true;
                }

                $this->step($scan, $client);
            }

            $this->finish($scan, ScanStatus::Completed);
        } catch (ScanInterruptedException) {
            return false;
        } catch (RequestBudgetExhaustedException) {
            $this->finish($scan, ScanStatus::Stopped, 'Batas jumlah request per scan tercapai. Hasil bersifat parsial.');
        } catch (CircuitOpenException $exception) {
            $this->transition($scan, [
                'status' => ScanStatus::Paused,
                'consecutive_failures' => 0,
                'notice' => Str::limit("Dijeda otomatis karena target berhenti merespons: {$exception->getMessage()}", 900),
            ]);
        } catch (BlockedAddressException|OutOfScopeException|RequestFailedException $exception) {
            $this->finish($scan, ScanStatus::Failed, $exception->getMessage());
        }

        return false;
    }

    /**
     * Close a scan. Only a completed scan gets a score and can verify fixes, because partial results look better than they are.
     */
    public function finish(Scan $scan, ScanStatus $status, ?string $notice = null): void
    {
        $wasUpdated = $this->transition($scan, [
            'status' => $status,
            'phase' => ScanPhase::Finalize,
            'progress' => $status === ScanStatus::Completed ? 100 : $scan->progress,
            'security_score' => $status === ScanStatus::Completed ? $this->scorer->score($scan) : null,
            'finished_at' => now(),
            ...($notice === null ? [] : ['notice' => Str::limit($notice, 900)]),
        ]);

        if (! $wasUpdated || $status !== ScanStatus::Completed) {
            return;
        }

        $this->differ->verifyFixes($scan);

        if ($scan->mode->coversActive() && $this->browser->isEnabled()) {
            VerifyDomReflectionJob::dispatch($scan);
        }
    }

    private function step(Scan $scan, ScanHttpClient $client): void
    {
        match ($scan->phase) {
            ScanPhase::Preflight => $this->preflight($scan, $client),
            ScanPhase::Crawl => $this->crawlNext($scan, $client),
            ScanPhase::Exposure => $this->checkNextExposure($scan, $client),
            ScanPhase::Probe => $this->probeNext($scan, $client),
            ScanPhase::Finalize => null,
        };
    }

    private function preflight(Scan $scan, ScanHttpClient $client): void
    {
        $baseUrl = $scan->target->base_url;
        $base = $this->crawler->store($scan, 'GET', $baseUrl, UrlKey::query($baseUrl), 'base', 0);
        $this->crawler->seedFromStartUrls($scan, $client->scope());
        $tls = $this->passiveScanner->inspectTls($client, $baseUrl);

        if ($tls !== null && ! $tls->isTrusted()) {
            $client->distrustTls();
            $this->transition($scan, ['tls_trusted' => false]);
        }

        $exchange = $this->fetch($client, $base);
        $this->noteRedirectOutOfScope($scan, $client, $exchange);
        $this->processResponse($scan, $client, $base, $exchange);

        if ($scan->mode->coversPassive()) {
            $this->recordAll($scan, $base, [
                ...($tls === null ? [] : $this->passiveScanner->analyzeTls($tls)),
                ...$this->attempt(fn (): array => $this->passiveScanner->checkCors($client, $baseUrl)) ?? [],
                ...$this->passiveScanner->checkHttpsRedirect($client, $baseUrl),
            ]);
        }

        if ($scan->mode->coversActive()) {
            $this->attempt(fn () => $this->crawler->seedFromSiteFiles($scan, $client, $baseUrl));
        }

        $this->advance($scan, 5);
    }

    private function crawlNext(Scan $scan, ScanHttpClient $client): void
    {
        $crawledCount = $scan->endpoints()->whereNotNull('crawled_at')->count();
        $maxPages = config("scanner.limits.max_pages.{$scan->mode->value}");
        $endpoint = $crawledCount >= $maxPages ? null : $scan->endpoints()
            ->where('method', 'GET')
            ->whereNull('crawled_at')
            ->orderBy('depth')
            ->orderBy('id')
            ->first();

        $phaseEnd = $scan->mode->coversActive() ? 50 : 97;

        if ($endpoint === null) {
            $this->advance($scan, $phaseEnd);

            return;
        }

        $exchange = $this->attempt(fn (): HttpExchange => $this->fetch($client, $endpoint));

        if ($exchange !== null) {
            $this->processResponse($scan, $client, $endpoint, $exchange);
        }

        $knownCount = min($maxPages, $scan->endpoints()->where('method', 'GET')->count());
        $this->reportProgress($scan, 5, $phaseEnd, ($crawledCount + 1) / max($knownCount, 1));
    }

    private function checkNextExposure(Scan $scan, ScanHttpClient $client): void
    {
        $checks = ExposureCheck::forHost($scan->target->host());
        $check = $checks[$scan->phase_cursor] ?? null;

        if ($check === null) {
            $this->advance($scan, 60);

            return;
        }

        $url = (string) ScanHttpClient::resolve($scan->target->base_url, $check->path);
        $issue = $this->attempt(fn (): ?Issue => $this->activeScanner->checkExposure($client, $check, $url));

        if ($issue !== null) {
            $endpoint = $this->crawler->store($scan, 'GET', $url, [], 'exposure', 0);
            $endpoint?->update(['status_code' => $issue->exchange->status, 'crawled_at' => now(), 'probed_at' => now()]);
            $this->recordAll($scan, $endpoint, [$issue]);
        }

        $this->transition($scan, ['phase_cursor' => $scan->phase_cursor + 1]);
        $this->reportProgress($scan, 50, 60, $scan->phase_cursor / count($checks));
    }

    private function probeNext(Scan $scan, ScanHttpClient $client): void
    {
        $candidates = fn () => $scan->endpoints()
            ->whereNotIn('params', ['[]', '{}'])
            ->when(! $scan->target->isLab(), fn ($query) => $query->where('method', 'GET'));
        $endpoint = $candidates()->whereNull('probed_at')->orderBy('id')->first();

        if ($endpoint === null) {
            $this->advance($scan, 97);

            return;
        }

        $tasks = $this->activeScanner->tasksFor($endpoint);
        [$parameter, $probe] = $tasks[$endpoint->probe_cursor] ?? [null, null];

        if ($probe === null) {
            $endpoint->update(['probed_at' => now()]);
            $this->reportProgress($scan, 60, 97, $candidates()->whereNotNull('probed_at')->count() / $candidates()->count());

            return;
        }

        $issue = $this->attempt(fn (): ?Issue => $this->activeScanner->probe($client, $endpoint, $parameter, $probe));

        if ($issue !== null) {
            $this->recordAll($scan, $endpoint, [$issue]);
        }

        $endpoint->increment('probe_cursor');
    }

    /**
     * Request an endpoint and take it off the crawl queue, unless the scan was interrupted before an answer.
     */
    private function fetch(ScanHttpClient $client, Endpoint $endpoint): HttpExchange
    {
        try {
            $exchange = $client->get($endpoint->url);
        } catch (RequestFailedException $exception) {
            $endpoint->update(['crawled_at' => now()]);

            throw $exception;
        }

        $endpoint->update(['crawled_at' => now(), 'status_code' => $exchange->status]);

        return $exchange;
    }

    private function processResponse(Scan $scan, ScanHttpClient $client, Endpoint $endpoint, HttpExchange $exchange): void
    {
        $endpoint->update(['tech_fingerprint' => $this->passiveScanner->fingerprint($exchange)]);
        $this->crawler->discover($scan, $client->scope(), $endpoint, $exchange);

        if ($this->crawler->needsRendering($endpoint, $exchange)) {
            $this->discoverRendered($scan, $client, $endpoint, $exchange);
        }

        if ($scan->mode->coversPassive()) {
            $this->recordAll($scan, $endpoint, $this->passiveScanner->analyze($exchange));
        }
    }

    /**
     * Find links that only exist after JavaScript ran, or tell the operator that they may be missing.
     */
    private function discoverRendered(Scan $scan, ScanHttpClient $client, Endpoint $endpoint, HttpExchange $exchange): void
    {
        $html = $this->browser->isEnabled()
            ? $this->browser->render($exchange->url, $client->pin($exchange->url), $client->isTlsTrusted())
            : null;

        if ($html !== null) {
            $this->crawler->discoverInHtml($scan, $client->scope(), $endpoint, $exchange->url, $html);
        } elseif ($scan->notice === null) {
            $reason = $this->browser->isEnabled() ? 'Chrome gagal merendernya' : 'SCANNER_HEADLESS_BINARY belum disetel';
            $this->transition($scan, ['notice' => Str::limit("Sebagian halaman dibangun dengan JavaScript dan {$reason} ({$exchange->url}), sehingga tautannya dapat terlewat. Tambahkan halaman penting di URL awal target.", 900)]);
        }
    }

    private function noteRedirectOutOfScope(Scan $scan, ScanHttpClient $client, HttpExchange $exchange): void
    {
        $location = $exchange->isRedirect() ? ScanHttpClient::resolve($exchange->url, (string) $exchange->header('location')) : null;

        if ($location !== null && ! $client->scope()->contains($location)) {
            $this->transition($scan, ['notice' => Str::limit("URL utama mengalihkan ke luar scope ({$location}). Sesuaikan base URL target bila itu alamat sebenarnya.", 900)]);
        }
    }

    /**
     * @param  list<Issue>  $issues
     */
    private function recordAll(Scan $scan, ?Endpoint $endpoint, array $issues): void
    {
        foreach ($endpoint === null ? [] : $issues as $issue) {
            $this->recorder->record($scan, $endpoint, $issue);
        }
    }

    /**
     * Run a single check whose request may fail without ending the scan.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $check
     * @return TResult|null
     */
    private function attempt(callable $check): mixed
    {
        try {
            return $check();
        } catch (RequestFailedException|OutOfScopeException) {
            return null;
        }
    }

    private function advance(Scan $scan, int $progress): void
    {
        $this->transition($scan, [
            'phase' => $scan->phase->next($scan->mode),
            'phase_cursor' => 0,
            'progress' => max($scan->progress, $progress),
        ]);
    }

    private function reportProgress(Scan $scan, int $from, int $to, float $share): void
    {
        $progress = max($scan->progress, (int) floor($from + ($to - $from) * min($share, 1)));

        if ($progress !== $scan->progress) {
            $this->transition($scan, ['progress' => $progress]);
        }
    }

    /**
     * Update the scan only while this run still owns it, so a late worker cannot overwrite an operator's action.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function transition(Scan $scan, array $attributes): bool
    {
        $scan->fill($attributes);
        $changes = $scan->getDirty();
        $scan->syncOriginal();

        return $changes === [] || Scan::query()
            ->whereKey($scan->id)
            ->where('run_token', $scan->run_token)
            ->update($changes) === 1;
    }
}
