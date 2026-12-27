<?php

namespace App\Services\Scanner;

use App\Exceptions\Scanner\BlockedAddressException;
use App\Exceptions\Scanner\OutOfScopeException;
use App\Exceptions\Scanner\RequestFailedException;
use App\Models\Target;
use App\Services\Scanner\Http\HostResolver;
use App\Services\Scanner\Http\ScanHttpClient;
use App\Services\Scanner\Http\ScanHttpClientFactory;

/**
 * Proves that the operator controls a target through a DNS record or a file on the site.
 */
class TargetVerifier
{
    public function __construct(private HostResolver $resolver, private ScanHttpClientFactory $clients) {}

    public function verify(Target $target): bool
    {
        $method = match (true) {
            $this->hasDnsRecord($target) => 'dns',
            $this->hasFile($target) => 'file',
            default => null,
        };

        if ($method === null) {
            return false;
        }

        $target->forceFill(['verified_at' => now(), 'verification_method' => $method])->save();

        return true;
    }

    public static function dnsRecordName(Target $target): string
    {
        return config('scanner.verification.dns_prefix').'.'.$target->host();
    }

    public static function expectedValue(Target $target): string
    {
        return 'webvulnscanner-verification='.$target->verification_token;
    }

    public static function fileUrl(Target $target): string
    {
        return (string) ScanHttpClient::resolve($target->base_url, config('scanner.verification.file_path'));
    }

    private function hasDnsRecord(Target $target): bool
    {
        return in_array(self::expectedValue($target), array_map(trim(...), $this->resolver->txtRecords(self::dnsRecordName($target))), true);
    }

    /**
     * Redirects are not followed, because an open redirect would otherwise prove ownership of a foreign site.
     */
    private function hasFile(Target $target): bool
    {
        $withoutCredentials = $target->replicate(['auth_encrypted', 'scope_regex']);

        try {
            $exchange = $this->clients->make($withoutCredentials)->get(self::fileUrl($target));
        } catch (BlockedAddressException|OutOfScopeException|RequestFailedException) {
            return false;
        }

        return $exchange->status === 200 && trim($exchange->body) === self::expectedValue($target);
    }
}
