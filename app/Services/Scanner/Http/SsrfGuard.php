<?php

namespace App\Services\Scanner\Http;

use App\Exceptions\Scanner\BlockedAddressException;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

class SsrfGuard
{
    /**
     * Never reachable, not even for lab targets: cloud metadata, link-local, multicast and reserved ranges.
     */
    private const array ALWAYS_BLOCKED = [
        '0.0.0.0/8', '100.100.100.200/32', '169.254.0.0/16', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24',
        '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
        '::/128', '64:ff9b:1::/48', '100::/64', '2001::/23', '2001:db8::/32', '2002::/16',
        'fd00:ec2::254/128', 'fe80::/10', 'fec0::/10', 'ff00::/8',
    ];

    /**
     * Loopback and private ranges, reachable by lab targets only.
     */
    private const array PRIVATE = [
        '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '::1/128', 'fc00::/7',
    ];

    public function __construct(private HostResolver $resolver) {}

    /**
     * Resolve the URL's host and make sure every address may be contacted.
     *
     * @throws BlockedAddressException
     */
    public function authorize(string $url, bool $lab = false): PinnedHost
    {
        [$host, $port] = $this->parse($url);

        $isLiteral = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $addresses = $isLiteral ? [$host] : $this->resolver->addresses($host);

        if ($addresses === []) {
            throw new BlockedAddressException("Host {$host} tidak dapat di-resolve.");
        }

        foreach ($addresses as $address) {
            $this->assertAllowed($address, $host, $lab);
        }

        return new PinnedHost($host, $port, $addresses[0]);
    }

    /**
     * Extract host and port, rejecting anything cURL and PHP could interpret differently.
     *
     * @return array{string, int}
     */
    private function parse(string $url): array
    {
        if (preg_match('/[\x00-\x20\x7F\\\\]/', $url) === 1) {
            throw new BlockedAddressException('URL mengandung karakter yang tidak diizinkan.');
        }

        $parts = parse_url($url);
        $scheme = Str::lower($parts['scheme'] ?? '');

        if ($parts === false || ! in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            throw new BlockedAddressException('Hanya URL http/https absolut yang diizinkan.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new BlockedAddressException('URL tidak boleh memuat username atau password.');
        }

        $host = Str::lower(trim($parts['host'], '[]'));
        $isIp = filter_var($host, FILTER_VALIDATE_IP) !== false;

        if (! $isIp && preg_match('/^(?=.{1,253}$)[a-z0-9_]([a-z0-9_-]*[a-z0-9_])?(\.[a-z0-9_]([a-z0-9_-]*[a-z0-9_])?)*$/', $host) !== 1) {
            throw new BlockedAddressException('Nama host tidak valid. Gunakan punycode untuk domain internasional.');
        }

        return [$host, $parts['port'] ?? ($scheme === 'https' ? 443 : 80)];
    }

    private function assertAllowed(string $address, string $host, bool $lab): void
    {
        $ip = $this->unwrapEmbeddedIpv4($address);

        if (filter_var($ip, FILTER_VALIDATE_IP) === false || IpUtils::checkIp($ip, self::ALWAYS_BLOCKED)) {
            throw new BlockedAddressException("Alamat {$address} ({$host}) termasuk rentang yang selalu diblokir.");
        }

        $isPrivate = IpUtils::checkIp($ip, self::PRIVATE);

        if ($isPrivate && ! $lab) {
            throw new BlockedAddressException("Alamat {$address} ({$host}) adalah loopback/privat. Untuk target lokal, aktifkan mode lab di halaman Pengaturan, lalu centang Profil lab pada target.");
        }

        if (! $isPrivate && $lab) {
            throw new BlockedAddressException("Target lab harus beralamat privat, tetapi {$host} mengarah ke alamat publik {$address}.");
        }
    }

    /**
     * Turn IPv4-mapped, IPv4-compatible and NAT64 IPv6 addresses into the IPv4 address they reach.
     */
    private function unwrapEmbeddedIpv4(string $address): string
    {
        $packed = @inet_pton($address);

        if ($packed === false || strlen($packed) !== 16) {
            return $address;
        }

        $prefix = substr($packed, 0, 12);
        $isEmbedded = $prefix === str_repeat("\0", 10)."\xff\xff"
            || $prefix === "\x00\x64\xff\x9b".str_repeat("\0", 8)
            || ($prefix === str_repeat("\0", 12) && ! in_array(substr($packed, 12), ["\0\0\0\0", "\0\0\0\1"], true));

        return $isEmbedded ? (string) inet_ntop(substr($packed, 12)) : $address;
    }
}
