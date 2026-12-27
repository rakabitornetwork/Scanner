<?php

namespace Tests\Fakes;

use App\Services\Scanner\Http\HostResolver;

class FakeHostResolver implements HostResolver
{
    /**
     * @param  array<string, list<string>>  $addresses  Hosts not listed resolve to a public address
     * @param  array<string, list<string>>  $txtRecords
     */
    public function __construct(private array $addresses = [], private array $txtRecords = []) {}

    public function addresses(string $host): array
    {
        return $this->addresses[$host] ?? ['93.184.215.14'];
    }

    public function txtRecords(string $host): array
    {
        return $this->txtRecords[$host] ?? [];
    }
}
