<?php

namespace App\Services\Scanner\Passive;

use App\Services\Scanner\Http\HttpExchange;
use App\Services\Scanner\Support\Issue;
use Illuminate\Support\Str;

class SecurityHeadersAnalyzer implements PassiveAnalyzer
{
    private const int MIN_HSTS_SECONDS = 15_552_000;

    public function analyze(HttpExchange $exchange): array
    {
        if ($exchange->isRedirect() || $exchange->isBlocked() || $exchange->status >= 500) {
            return [];
        }

        $issues = [];

        if ($this->isMissing($exchange, 'x-content-type-options', 'nosniff')) {
            $issues[] = $this->missing('HDR_XCTO_MISSING', $exchange, 'x-content-type-options');
        }

        if ($exchange->isSecure()) {
            $issues = [...$issues, ...$this->analyzeHsts($exchange)];
        }

        return $exchange->isHtml() ? [...$issues, ...$this->analyzeDocumentHeaders($exchange)] : $issues;
    }

    /**
     * @return list<Issue>
     */
    private function analyzeHsts(HttpExchange $exchange): array
    {
        $value = $exchange->header('strict-transport-security');

        if ($value === null) {
            return [$this->missing('HDR_HSTS_MISSING', $exchange, 'strict-transport-security')];
        }

        $maxAge = (int) Str::match('/max-age\s*=\s*"?(\d+)/i', $value);

        return $maxAge >= self::MIN_HSTS_SECONDS ? [] : [new Issue(
            'HDR_HSTS_WEAK', $exchange, "max-age={$maxAge} detik, di bawah batas minimum 180 hari.", 'strict-transport-security',
        )];
    }

    /**
     * @return list<Issue>
     */
    private function analyzeDocumentHeaders(HttpExchange $exchange): array
    {
        $issues = [];
        $csp = $exchange->header('content-security-policy');

        if ($csp === null) {
            $issues[] = $this->missing('HDR_CSP_MISSING', $exchange, 'content-security-policy');
        } elseif (($weakness = $this->cspWeakness($csp)) !== null) {
            $issues[] = new Issue('HDR_CSP_WEAK', $exchange, $weakness, 'content-security-policy');
        }

        if ($exchange->header('x-frame-options') === null && ! Str::contains((string) $csp, 'frame-ancestors', ignoreCase: true)) {
            $issues[] = new Issue('HDR_XFO_MISSING', $exchange, 'Tidak ada X-Frame-Options maupun direktif CSP frame-ancestors.', 'x-frame-options');
        }

        if ($exchange->header('referrer-policy') === null) {
            $issues[] = $this->missing('HDR_REFERRER_POLICY_MISSING', $exchange, 'referrer-policy');
        }

        if ($exchange->header('permissions-policy') === null) {
            $issues[] = $this->missing('HDR_PERMISSIONS_POLICY_MISSING', $exchange, 'permissions-policy');
        }

        return $issues;
    }

    private function cspWeakness(string $csp): ?string
    {
        $directives = [];

        foreach (explode(';', Str::lower($csp)) as $directive) {
            $parts = preg_split('/\s+/', trim($directive), -1, PREG_SPLIT_NO_EMPTY) ?: [];

            if ($parts !== []) {
                $directives[$parts[0]] ??= array_slice($parts, 1);
            }
        }

        $scriptSources = $directives['script-src'] ?? $directives['default-src'] ?? null;

        if ($scriptSources === null) {
            return 'Tidak ada direktif script-src maupun default-src, sehingga skrip dari mana pun diizinkan.';
        }

        if (array_intersect($scriptSources, ['*', 'http:', 'https:', 'data:']) !== []) {
            return 'Sumber skrip memakai wildcard atau skema umum: '.implode(' ', $scriptSources);
        }

        $hasNonceOrHash = Str::contains(implode(' ', $scriptSources), ["'nonce-", "'sha256-", "'sha384-", "'sha512-"]);

        return in_array("'unsafe-inline'", $scriptSources, true) && ! $hasNonceOrHash
            ? "Direktif skrip mengizinkan 'unsafe-inline'."
            : null;
    }

    private function isMissing(HttpExchange $exchange, string $header, string $expected): bool
    {
        return ! Str::contains((string) $exchange->header($header), $expected, ignoreCase: true);
    }

    private function missing(string $ruleCode, HttpExchange $exchange, string $header): Issue
    {
        return new Issue($ruleCode, $exchange, "Respons {$exchange->url} tidak memuat header {$header} yang valid.", $header);
    }
}
