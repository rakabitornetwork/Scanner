<?php

namespace App\Services\Scanner\Active;

use App\Exceptions\Scanner\BlockedAddressException;
use App\Exceptions\Scanner\OutOfScopeException;
use App\Exceptions\Scanner\RequestFailedException;
use App\Models\Endpoint;
use App\Models\Scan;
use App\Services\Scanner\Http\ScanHttpClient;
use App\Services\Scanner\Http\ScanHttpClientFactory;
use App\Services\Scanner\Support\FindingRecorder;
use App\Services\Scanner\Support\Issue;
use App\Services\Scanner\Support\SecurityScorer;
use App\Services\Scanner\Support\UrlKey;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Finds values that only become HTML after the page's own scripts ran. Pages are rendered without credentials.
 */
class DomReflectionScanner
{
    private const string FRAGMENT = '#fragment';

    /**
     * Stop well before the job's timeout; one page takes at most two requests and one render.
     */
    private const int TIME_BUDGET_SECONDS = 270;

    public function __construct(
        private ScanHttpClientFactory $clients,
        private HeadlessBrowser $browser,
        private FindingRecorder $recorder,
        private SecurityScorer $scorer,
    ) {}

    public function isEnabled(): bool
    {
        return filled(config('scanner.headless.binary'));
    }

    public function scan(Scan $scan): void
    {
        if (! $this->isEnabled() || ! $scan->target->isAuthorizedForScanning()) {
            return;
        }

        $deadline = microtime(true) + self::TIME_BUDGET_SECONDS;
        $client = $this->clients->make($scan->target, tlsTrusted: $scan->tls_trusted);
        $endpoints = $scan->endpoints()
            ->where('method', 'GET')
            ->where('source', '!=', 'exposure')
            ->whereBetween('status_code', [200, 299])
            ->orderByRaw("params in ('[]', '{}')")
            ->orderBy('id')
            ->limit(config('scanner.headless.max_pages'))
            ->get();

        foreach ($endpoints as $endpoint) {
            if (microtime(true) >= $deadline) {
                break;
            }

            try {
                $this->inspect($client, $endpoint)->each(fn (Issue $issue) => $this->recorder->record($scan, $endpoint, $issue));
            } catch (BlockedAddressException|OutOfScopeException|RequestFailedException) {
                continue;
            }
        }

        $scan->update(['security_score' => $this->scorer->score($scan)]);
    }

    /**
     * Put a harmless tag into every parameter and the fragment, and look for it as a real element.
     *
     * @return Collection<int, Issue>
     */
    public function inspect(ScanHttpClient $client, Endpoint $endpoint): Collection
    {
        $canaries = [self::FRAGMENT => 'wvs'.Str::lower(Str::random(10))];

        foreach (array_slice(array_keys($endpoint->params ?? []), 0, config('scanner.limits.max_params_per_endpoint')) as $name) {
            $canaries[$name] = 'wvs'.Str::lower(Str::random(10));
        }

        $payloads = array_map(fn (string $canary): string => "<{$canary}>", $canaries);
        $url = UrlKey::withQuery($endpoint->url, array_diff_key($payloads, [self::FRAGMENT => true]));
        $exchange = $client->get($url);

        if (! $exchange->isHtml() || ! $exchange->isSuccessful()) {
            return collect();
        }

        $dom = $this->browser->render($url.'#'.$payloads[self::FRAGMENT], $client->pin($url))
            ?? throw new RequestFailedException('Halaman tidak dapat dirender oleh headless browser.');

        return collect($payloads)
            ->filter(fn (string $payload): bool => Str::contains($dom, $payload) && ! Str::contains($exchange->body, $payload))
            ->map(fn (string $payload, string|int $parameter): Issue => new Issue(
                'XSS_DOM', $exchange, "Setelah JavaScript berjalan, {$payload} menjadi elemen HTML di halaman.", (string) $parameter,
            ))
            ->values();
    }
}
