<?php

namespace App\Services\Scanner\Http;

use App\Exceptions\Scanner\BlockedAddressException;
use App\Exceptions\Scanner\OutOfScopeException;
use App\Exceptions\Scanner\RequestFailedException;
use App\Models\Target;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * The only way the scanner talks to a target. Every request passes the scope lock, the SSRF guard,
 * the per-host throttle and the gate, and connects to the address the guard has checked.
 */
class ScanHttpClient
{
    private const int PIN_SECONDS = 60;

    /** @var array<string, array{PinnedHost, int}> */
    private array $pins = [];

    private float $slowdown = 1.0;

    private BoundedCurlHandler $handler;

    private TargetScope $scope;

    public function __construct(
        private SsrfGuard $guard,
        private HostThrottle $throttle,
        private Target $target,
        private ?RequestGate $gate = null,
        private bool $tlsTrusted = true,
    ) {
        $this->scope = TargetScope::for($target);
        $this->handler = new BoundedCurlHandler(config('scanner.http.max_body_bytes'));
    }

    public function scope(): TargetScope
    {
        return $this->scope;
    }

    /**
     * Keep scanning a target with an invalid certificate, without exposing its credentials to it.
     */
    public function distrustTls(): void
    {
        $this->tlsTrusted = false;
    }

    public function isTlsTrusted(): bool
    {
        return $this->tlsTrusted;
    }

    /**
     * @param  array<string, string>  $headers
     *
     * @throws OutOfScopeException|BlockedAddressException|RequestFailedException
     */
    public function get(string $url, array $headers = [], bool $tolerateFailure = false): HttpExchange
    {
        return $this->send('GET', $url, headers: $headers, tolerateFailure: $tolerateFailure);
    }

    /**
     * Send one request without following redirects. Tolerated failures do not trip the circuit breaker.
     *
     * @param  array<string, string>  $form
     * @param  array<string, string>  $headers
     *
     * @throws OutOfScopeException|BlockedAddressException|RequestFailedException
     */
    public function send(string $method, string $url, array $form = [], array $headers = [], bool $tolerateFailure = false): HttpExchange
    {
        $url = Str::before($url, '#');

        if (! $this->scope->contains($url)) {
            throw new OutOfScopeException("URL di luar scope target: {$url}");
        }

        $this->gate?->beforeRequest();

        $pin = $this->pin($url);
        $this->throttle->wait($pin->host, config('scanner.http.requests_per_second') / $this->slowdown);

        $requestHeaders = [
            'User-Agent' => config('scanner.http.user_agent'),
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            ...$headers,
            ...$this->credentialHeaders($url),
        ];

        try {
            $response = Http::withHeaders($requestHeaders)
                ->setHandler($this->handler)
                ->connectTimeout(config('scanner.http.connect_timeout'))
                ->timeout(config('scanner.http.timeout'))
                ->withoutRedirecting()
                ->withOptions([
                    'verify' => $this->tlsTrusted,
                    'proxy' => '',
                    'curl' => [CURLOPT_RESOLVE => [$pin->curlResolveEntry()]],
                ])
                ->send($method, $url, $form === [] ? [] : ['form_params' => $form]);
        } catch (ConnectionException|RequestException $exception) {
            if (! $tolerateFailure) {
                $this->gate?->recordFailure($exception->getMessage());
            }

            throw new RequestFailedException(Str::limit($exception->getMessage(), 300), previous: $exception);
        }

        $this->observeHealth($response->status(), $tolerateFailure);

        return new HttpExchange(
            $method,
            $url,
            $requestHeaders,
            $form,
            $response->status(),
            array_change_key_case($response->headers()),
            $response->body(),
        );
    }

    /**
     * Resolve a reference found in a response against the URL it was found on.
     */
    public static function resolve(string $baseUrl, string $reference): ?string
    {
        try {
            $resolved = UriResolver::resolve(Utils::uriFor($baseUrl), Utils::uriFor(trim($reference)));

            return (string) $resolved->withFragment('');
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    public function pin(string $url): PinnedHost
    {
        $isLab = $this->target->isLab();
        $key = (int) $isLab.'|'.Str::lower(parse_url($url, PHP_URL_SCHEME).'|'.parse_url($url, PHP_URL_HOST).'|'.parse_url($url, PHP_URL_PORT));
        [$pin, $expiresAt] = $this->pins[$key] ?? [null, 0];

        if ($pin === null || $expiresAt < time()) {
            $pin = $this->guard->authorize($url, $isLab);
            $this->pins[$key] = [$pin, time() + self::PIN_SECONDS];
        }

        return $pin;
    }

    /**
     * Credentials are only sent over the transport the operator configured, never downgraded.
     *
     * @return array<string, string>
     */
    private function credentialHeaders(string $url): array
    {
        $auth = $this->target->auth_encrypted ?? [];
        $isDowngrade = Str::startsWith(Str::lower($this->target->base_url), 'https://') && ! Str::startsWith(Str::lower($url), 'https://');
        $isUntrusted = ! $this->tlsTrusted && ! $this->target->isLab();

        if ($auth === [] || $isDowngrade || $isUntrusted) {
            return [];
        }

        return array_filter([
            ...($auth['headers'] ?? []),
            'Cookie' => $auth['cookie'] ?? null,
            'Authorization' => filled($auth['bearer'] ?? null) ? 'Bearer '.$auth['bearer'] : ($auth['headers']['Authorization'] ?? null),
        ]);
    }

    private function observeHealth(int $status, bool $tolerateFailure): void
    {
        if (in_array($status, [429, 503], true)) {
            $this->slowdown = min($this->slowdown * 2, 8.0);
        }

        if (in_array($status, [502, 503, 504], true) && ! $tolerateFailure) {
            $this->gate?->recordFailure("HTTP {$status}");

            return;
        }

        $this->gate?->recordSuccess();
    }
}
