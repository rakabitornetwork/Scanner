<?php

namespace App\Services\Scanner\Http;

/**
 * A host whose addresses were all checked, bound to the one address to connect to.
 */
final readonly class PinnedHost
{
    public function __construct(
        public string $host,
        public int $port,
        public string $ip,
    ) {}

    /**
     * Entry for CURLOPT_RESOLVE, so cURL cannot resolve the name again to another address.
     */
    public function curlResolveEntry(): string
    {
        return "{$this->host}:{$this->port}:{$this->bracketedIp()}";
    }

    public function bracketedIp(): string
    {
        return str_contains($this->ip, ':') ? "[{$this->ip}]" : $this->ip;
    }
}
