<?php

namespace App\Services\Scanner\Http;

class DnsHostResolver implements HostResolver
{
    public function addresses(string $host): array
    {
        $ipv4 = gethostbynamel($host) ?: [];
        $ipv6 = array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');

        return array_values(array_unique([...$ipv4, ...$ipv6]));
    }

    public function txtRecords(string $host): array
    {
        return array_values(array_column(@dns_get_record($host, DNS_TXT) ?: [], 'txt'));
    }
}
