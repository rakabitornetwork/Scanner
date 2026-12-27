<?php

namespace App\Services\Scanner\Passive;

use App\Exceptions\Scanner\BlockedAddressException;
use App\Exceptions\Scanner\OutOfScopeException;
use App\Exceptions\Scanner\RequestFailedException;
use App\Services\Scanner\Http\HttpExchange;
use App\Services\Scanner\Http\ScanHttpClient;
use App\Services\Scanner\Support\Issue;
use Illuminate\Support\Str;

/**
 * Checks that never send attack payloads.
 */
class PassiveScanner
{
    private const string FOREIGN_ORIGIN = 'https://cors-check.webvulnscanner.invalid';

    private const int EXPIRY_WARNING_DAYS = 21;

    /** @var list<PassiveAnalyzer> */
    private array $analyzers;

    public function __construct(
        SecurityHeadersAnalyzer $securityHeaders,
        CookieAnalyzer $cookies,
        BodyAnalyzer $body,
        private ServerFingerprintAnalyzer $serverFingerprint,
        private TlsInspector $tlsInspector,
    ) {
        $this->analyzers = [$securityHeaders, $cookies, $body, $serverFingerprint];
    }

    /**
     * @return list<Issue>
     */
    public function analyze(HttpExchange $exchange): array
    {
        return array_merge(...array_map(fn (PassiveAnalyzer $analyzer): array => $analyzer->analyze($exchange), $this->analyzers));
    }

    public function fingerprint(HttpExchange $exchange): ?string
    {
        return $this->serverFingerprint->fingerprint($exchange);
    }

    public function inspectTls(ScanHttpClient $client, string $url): ?TlsReport
    {
        return Str::startsWith(Str::lower($url), 'https://') ? $this->tlsInspector->inspect($client->pin($url)) : null;
    }

    /**
     * @return list<Issue>
     */
    public function analyzeTls(TlsReport $report): array
    {
        $issues = [];
        $expiry = $report->expiresAt?->toDateString();

        if ($report->isExpired()) {
            $issues[] = new Issue('TLS_CERT_EXPIRED', null, "Sertifikat berakhir pada {$expiry}.");
        } elseif ($report->verificationError !== null) {
            $issues[] = new Issue('TLS_CERT_INVALID', null, Str::limit($report->verificationError, 400));
        } elseif ($report->expiresAt?->isBefore(now()->addDays(self::EXPIRY_WARNING_DAYS))) {
            $issues[] = new Issue('TLS_CERT_EXPIRING', null, "Sertifikat berakhir pada {$expiry}.");
        }

        if ($report->legacyProtocols !== []) {
            $issues[] = new Issue('TLS_LEGACY_PROTOCOL', null, 'Handshake berhasil dengan '.implode(' dan ', $report->legacyProtocols).'.');
        }

        return $issues;
    }

    /**
     * Compare the answer to a foreign Origin header with the CORS rules.
     *
     * @return list<Issue>
     */
    public function checkCors(ScanHttpClient $client, string $url): array
    {
        $exchange = $client->get($url, ['Origin' => self::FOREIGN_ORIGIN], tolerateFailure: true);
        $allowedOrigin = trim((string) $exchange->header('access-control-allow-origin'));
        $allowsCredentials = Str::lower(trim((string) $exchange->header('access-control-allow-credentials'))) === 'true';

        if ($allowedOrigin === self::FOREIGN_ORIGIN && $allowsCredentials) {
            return [new Issue('CORS_CREDENTIALS', $exchange, 'Origin asing dipantulkan bersama Access-Control-Allow-Credentials: true.')];
        }

        return in_array($allowedOrigin, ['*', self::FOREIGN_ORIGIN], true)
            ? [new Issue('CORS_PERMISSIVE', $exchange, "Access-Control-Allow-Origin: {$allowedOrigin}")]
            : [];
    }

    /**
     * Check whether the plain HTTP version of the site is served instead of redirected to HTTPS.
     *
     * @return list<Issue>
     */
    public function checkHttpsRedirect(ScanHttpClient $client, string $baseUrl): array
    {
        $port = parse_url($baseUrl, PHP_URL_PORT);
        $isSecureBase = Str::startsWith(Str::lower($baseUrl), 'https://');

        if ($isSecureBase && $port !== null && $port !== 443) {
            return [];
        }

        $httpUrl = $isSecureBase ? 'http://'.Str::after(Str::replaceFirst(':443', '', $baseUrl), '://') : $baseUrl;

        try {
            $exchange = $client->get($httpUrl, tolerateFailure: true);
        } catch (RequestFailedException|OutOfScopeException|BlockedAddressException) {
            return [];
        }

        $redirectsToHttps = $exchange->isRedirect()
            && Str::startsWith(Str::lower((string) ScanHttpClient::resolve($httpUrl, (string) $exchange->header('location'))), 'https://');

        return $redirectsToHttps || $exchange->isBlocked() ? [] : [new Issue(
            'TRANSPORT_NO_HTTPS', $exchange, "{$httpUrl} menjawab HTTP {$exchange->status} tanpa mengalihkan ke HTTPS.",
        )];
    }
}
