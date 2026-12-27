<?php

namespace App\Services\Scanner;

use App\Enums\Severity;
use App\Exceptions\Scanner\BlockedAddressException;
use App\Exceptions\Scanner\OutOfScopeException;
use App\Exceptions\Scanner\RequestBudgetExhaustedException;
use App\Exceptions\Scanner\RequestFailedException;
use App\Models\Target;
use App\Services\Scanner\Http\DeadlineGate;
use App\Services\Scanner\Http\HttpExchange;
use App\Services\Scanner\Http\ScanHttpClient;
use App\Services\Scanner\Http\ScanHttpClientFactory;
use App\Services\Scanner\Passive\PassiveScanner;
use App\Services\Scanner\Support\EvidenceSanitizer;
use App\Services\Scanner\Support\Issue;
use App\Services\Scanner\Support\SecurityScorer;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Checks the front page of any public site without proof of ownership. It only reads what the site
 * sends to every visitor: no crawling, no payloads, no credentials and never a private address.
 *
 * @phpstan-type QuickCheckFinding array{title: string, severity: string, proof: string, remediation_md: string}
 * @phpstan-type QuickCheckResult array{url: string, checked_url: string, checked_at: string, error: string|null, notice: string|null, score: int|null, findings: list<QuickCheckFinding>}
 */
class QuickChecker
{
    private const int FAILURE_CACHE_SECONDS = 60;

    private const int SLOT_SECONDS = 120;

    public function __construct(
        private ScanHttpClientFactory $clients,
        private PassiveScanner $passiveScanner,
        private SecurityScorer $scorer,
    ) {}

    /**
     * Reduce visitor input to the front page of a site on a default port, or return null when that is
     * impossible. Dropping path and query keeps visitors from sending crafted URLs through this server.
     */
    public static function normalize(string $input): ?string
    {
        $input = trim($input);
        $parts = parse_url(Str::contains($input, '://') ? $input : "https://{$input}");

        if ($parts === false || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $scheme = Str::lower($parts['scheme'] ?? '');
        $defaultPort = ['http' => 80, 'https' => 443][$scheme] ?? null;

        if ($defaultPort === null || ($parts['port'] ?? $defaultPort) !== $defaultPort) {
            return null;
        }

        return "{$scheme}://".Str::lower($parts['host']).'/';
    }

    /**
     * @return QuickCheckResult|null
     */
    public function cachedResult(string $url): ?array
    {
        return Cache::get($this->cacheKey($url));
    }

    /**
     * Check a normalized URL, or return null when too many checks are running.
     *
     * @return QuickCheckResult|null
     */
    public function check(string $url): ?array
    {
        $slot = $this->acquireSlot();

        if ($slot === null) {
            return null;
        }

        try {
            $result = $this->perform($url);
        } catch (RequestBudgetExhaustedException|LockTimeoutException) {
            $result = $this->result($url, error: 'Situs terlalu lambat menjawab, sehingga pemeriksaan dihentikan.');
        } catch (BlockedAddressException|OutOfScopeException|RequestFailedException) {
            $result = $this->result($url, error: 'Situs tidak dapat dihubungi. Periksa alamatnya, atau coba dengan awalan http:// bila situs belum memakai HTTPS.');
        } finally {
            $slot->release();
        }

        Cache::put($this->cacheKey($url), $result, $result['error'] === null ? config('scanner.quick_check.cache_seconds') : self::FAILURE_CACHE_SECONDS);

        return $result;
    }

    /**
     * @return QuickCheckResult
     */
    private function perform(string $url): array
    {
        $gate = new DeadlineGate(config('scanner.quick_check.time_limit'));
        $currentUrl = $url;
        $origin = null;

        for ($redirects = 0; ; $redirects++) {
            if ($origin !== self::normalize($currentUrl)) {
                $origin = self::normalize($currentUrl);
                $client = $this->clients->make(new Target(['base_url' => $origin]), $gate);
                $gate->beforeRequest();
                $tls = $this->passiveScanner->inspectTls($client, $origin);

                if ($tls !== null && ! $tls->isTrusted()) {
                    $client->distrustTls();
                }
            }

            $exchange = $client->get($currentUrl);
            $nextUrl = $this->redirectWithinSite($exchange);

            if ($nextUrl === null || $redirects >= config('scanner.quick_check.max_redirects')) {
                break;
            }

            $currentUrl = $nextUrl;
        }

        $issues = [
            ...$this->passiveScanner->analyze($exchange),
            ...($tls === null ? [] : $this->passiveScanner->analyzeTls($tls)),
            ...$this->passiveScanner->checkHttpsRedirect($client, $origin),
        ];
        $notice = $this->incompleteNotice($exchange);

        return $this->result($url, $currentUrl, $issues, $notice, $notice === null ? $this->scorer->scoreIssues($issues) : null);
    }

    /**
     * Next URL when a redirect stays on the same host, give or take a "www." prefix.
     */
    private function redirectWithinSite(HttpExchange $exchange): ?string
    {
        $nextUrl = $exchange->isRedirect() ? ScanHttpClient::resolve($exchange->url, (string) $exchange->header('location')) : null;

        if ($nextUrl === null || self::normalize($nextUrl) === null) {
            return null;
        }

        return $this->siteName($nextUrl) === $this->siteName($exchange->url) ? $nextUrl : null;
    }

    private function siteName(string $url): string
    {
        return Str::chopStart(Str::lower((string) parse_url($url, PHP_URL_HOST)), 'www.');
    }

    private function incompleteNotice(HttpExchange $exchange): ?string
    {
        return match (true) {
            $exchange->isRedirect() => 'Halaman depan mengalihkan ke '.Str::limit((string) $exchange->header('location'), 200).', yang tidak diikuti. Periksa alamat itu secara terpisah.',
            $exchange->isBlocked(), $exchange->status >= 500 => "Situs menjawab HTTP {$exchange->status}, sehingga header keamanannya tidak dapat dinilai.",
            default => null,
        };
    }

    /**
     * Plain arrays only, because the cache does not unserialize objects.
     *
     * @param  list<Issue>  $issues
     * @return QuickCheckResult
     */
    private function result(string $url, ?string $checkedUrl = null, array $issues = [], ?string $notice = null, ?int $score = null, ?string $error = null): array
    {
        $sanitizer = new EvidenceSanitizer;
        $severities = Severity::cases();

        return [
            'url' => $url,
            'checked_url' => $checkedUrl ?? $url,
            'checked_at' => now()->toIso8601String(),
            'error' => $error,
            'notice' => $notice === null ? null : $sanitizer->clean($notice),
            'score' => $score,
            'findings' => collect($issues)
                ->sortBy(fn (Issue $issue): int => (int) array_search($issue->rule()->severity, $severities, true))
                ->map(fn (Issue $issue): array => [
                    'title' => $issue->rule()->title,
                    'severity' => $issue->rule()->severity->value,
                    'proof' => $sanitizer->clean($issue->proof),
                    'remediation_md' => $issue->rule()->remediationMarkdown(),
                ])
                ->values()
                ->all(),
        ];
    }

    private function acquireSlot(): ?Lock
    {
        foreach (range(1, config('scanner.quick_check.concurrent')) as $number) {
            $lock = Cache::lock("scanner:quick-check:slot:{$number}", self::SLOT_SECONDS);

            if ($lock->get()) {
                return $lock;
            }
        }

        return null;
    }

    private function cacheKey(string $url): string
    {
        return 'scanner:quick-check:result:'.hash('sha256', $url);
    }
}
