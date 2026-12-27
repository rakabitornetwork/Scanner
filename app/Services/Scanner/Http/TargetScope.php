<?php

namespace App\Services\Scanner\Http;

use App\Models\Target;
use Illuminate\Support\Str;

/**
 * Locks requests to the target's own host, port and optional URL pattern.
 */
final readonly class TargetScope
{
    public function __construct(private string $baseUrl, private ?string $scopeRegex = null) {}

    public static function for(Target $target): self
    {
        return new self($target->base_url, $target->scope_regex);
    }

    /**
     * Compile an operator-supplied pattern, or return null when it is not a valid regular expression.
     */
    public static function compile(string $regex): ?string
    {
        $pattern = '~'.str_replace('~', '\~', $regex).'~i';

        return @preg_match($pattern, '') === false ? null : $pattern;
    }

    public function contains(string $url): bool
    {
        if (! $this->isSameHost($url)) {
            return false;
        }

        if (blank($this->scopeRegex) || $this->isBaseUrl($url)) {
            return true;
        }

        $pattern = self::compile($this->scopeRegex);

        return $pattern !== null && preg_match($pattern, $url) === 1;
    }

    /**
     * Same host and port. A switch between the default ports 80 and 443 is allowed for HTTPS upgrades.
     */
    public function isSameHost(string $url): bool
    {
        $candidate = parse_url($url);
        $base = parse_url($this->baseUrl);

        if ($candidate === false || ! in_array(Str::lower($candidate['scheme'] ?? ''), ['http', 'https'], true)) {
            return false;
        }

        $candidatePort = $this->port($candidate);
        $basePort = $this->port($base);

        return Str::lower($candidate['host'] ?? '') === Str::lower($base['host'] ?? '')
            && ($candidatePort === $basePort
                || ($this->usesDefaultPort($candidate) && $this->usesDefaultPort($base)));
    }

    public function isDangerous(string $url): bool
    {
        $parts = parse_url($url);

        return preg_match(
            config('scanner.dangerous_url_pattern'),
            rawurldecode(($parts['path'] ?? '').'?'.($parts['query'] ?? '')),
        ) === 1;
    }

    private function isBaseUrl(string $url): bool
    {
        return rtrim($url, '/') === rtrim($this->baseUrl, '/');
    }

    /**
     * @param  array<string, mixed>  $parts
     */
    private function port(array $parts): int
    {
        return $parts['port'] ?? (Str::lower($parts['scheme'] ?? '') === 'https' ? 443 : 80);
    }

    /**
     * @param  array<string, mixed>  $parts
     */
    private function usesDefaultPort(array $parts): bool
    {
        return $this->port($parts) === (Str::lower($parts['scheme'] ?? '') === 'https' ? 443 : 80);
    }
}
