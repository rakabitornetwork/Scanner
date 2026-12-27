<?php

namespace App\Services\Scanner\Http;

interface HostResolver
{
    /**
     * Resolve every IPv4 and IPv6 address of a host.
     *
     * @return list<string>
     */
    public function addresses(string $host): array;

    /**
     * @return list<string>
     */
    public function txtRecords(string $host): array;
}
