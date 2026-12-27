<?php

namespace Tests\Unit\Services\Scanner\Http;

use App\Exceptions\Scanner\BlockedAddressException;
use App\Services\Scanner\Http\SsrfGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Fakes\FakeHostResolver;

class SsrfGuardTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function privateAddresses(): array
    {
        return [
            'loopback' => ['127.0.0.1'],
            'loopback range' => ['127.8.9.10'],
            'class A private' => ['10.1.2.3'],
            'class B private' => ['172.16.0.1'],
            'class C private' => ['192.168.1.1'],
            'carrier-grade NAT' => ['100.64.0.1'],
            'IPv6 loopback' => ['::1'],
            'IPv6 unique local' => ['fd12:3456::1'],
            'IPv4-mapped loopback' => ['::ffff:127.0.0.1'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function alwaysBlockedAddresses(): array
    {
        return [
            'cloud metadata' => ['169.254.169.254'],
            'IPv4-mapped metadata' => ['::ffff:169.254.169.254'],
            'NAT64 metadata' => ['64:ff9b::a9fe:a9fe'],
            'AWS IPv6 metadata' => ['fd00:ec2::254'],
            'Alibaba metadata' => ['100.100.100.200'],
            'unspecified' => ['0.0.0.0'],
            'IPv6 unspecified' => ['::'],
            'IPv6 link-local' => ['fe80::1'],
            '6to4' => ['2002:7f00:1::'],
            'multicast' => ['224.0.0.1'],
            'broadcast' => ['255.255.255.255'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function malformedUrls(): array
    {
        return [
            'file scheme' => ['file:///etc/passwd'],
            'gopher scheme' => ['gopher://example.com/'],
            'credentials in the URL' => ['http://user:pass@example.com/'],
            'backslash confusion' => ['http://example.com\\@127.0.0.1/'],
            'line break' => ["http://example.com/\r\nHost: evil"],
            'no host' => ['http:///path'],
            'invalid host characters' => ['http://exa$mple.com/'],
        ];
    }

    #[DataProvider('privateAddresses')]
    public function test_blocks_private_address_for_regular_target(string $address): void
    {
        $this->expectException(BlockedAddressException::class);

        $this->guardResolvingTo([$address])->authorize('https://app.example.com/');
    }

    #[DataProvider('privateAddresses')]
    public function test_allows_private_address_for_lab_target(string $address): void
    {
        $pin = $this->guardResolvingTo([$address])->authorize('https://app.example.com/', lab: true);

        $this->assertSame($address, $pin->ip);
    }

    #[DataProvider('alwaysBlockedAddresses')]
    public function test_blocks_reserved_address_for_regular_target(string $address): void
    {
        $this->expectException(BlockedAddressException::class);

        $this->guardResolvingTo([$address])->authorize('https://app.example.com/');
    }

    #[DataProvider('alwaysBlockedAddresses')]
    public function test_blocks_reserved_address_even_for_lab_target(string $address): void
    {
        $this->expectException(BlockedAddressException::class);

        $this->guardResolvingTo([$address])->authorize('https://app.example.com/', lab: true);
    }

    #[DataProvider('malformedUrls')]
    public function test_rejects_malformed_url(string $url): void
    {
        $this->expectException(BlockedAddressException::class);

        $this->guardResolvingTo(['93.184.215.14'])->authorize($url);
    }

    public function test_blocks_literal_private_address(): void
    {
        $this->expectException(BlockedAddressException::class);

        $this->guardResolvingTo(['93.184.215.14'])->authorize('http://[::1]:8080/');
    }

    public function test_blocks_host_when_only_one_of_its_addresses_is_private(): void
    {
        $this->expectException(BlockedAddressException::class);

        $this->guardResolvingTo(['93.184.215.14', '10.0.0.5'])->authorize('https://app.example.com/');
    }

    public function test_rejects_lab_target_with_public_address(): void
    {
        $this->expectException(BlockedAddressException::class);
        $this->expectExceptionMessage('Target lab harus beralamat privat');

        $this->guardResolvingTo(['93.184.215.14'])->authorize('https://app.example.com/', lab: true);
    }

    public function test_rejects_host_that_does_not_resolve(): void
    {
        $this->expectException(BlockedAddressException::class);
        $this->expectExceptionMessage('tidak dapat di-resolve');

        $this->guardResolvingTo([])->authorize('https://app.example.com/');
    }

    public function test_pins_host_and_port_to_the_checked_address(): void
    {
        $pin = $this->guardResolvingTo(['93.184.215.14'])->authorize('https://App.Example.com/login');

        $this->assertSame('app.example.com:443:93.184.215.14', $pin->curlResolveEntry());
    }

    /**
     * @param  list<string>  $addresses
     */
    private function guardResolvingTo(array $addresses): SsrfGuard
    {
        return new SsrfGuard(new FakeHostResolver(['app.example.com' => $addresses]));
    }
}
