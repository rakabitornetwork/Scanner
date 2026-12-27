<?php

namespace App\Services\Scanner\Active;

use App\Services\Scanner\Http\PinnedHost;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

class HeadlessBrowser
{
    public function isEnabled(): bool
    {
        return filled(config('scanner.headless.binary'));
    }

    /**
     * Return the serialized DOM after scripts ran. The browser can reach the pinned address and port only,
     * and never receives credentials, so an invalid certificate may be accepted.
     */
    public function render(string $url, PinnedHost $pin, bool $isTlsTrusted = true): ?string
    {
        $profile = sys_get_temp_dir().'/webvulnscanner-'.Str::random(16);

        try {
            $result = Process::timeout(config('scanner.headless.timeout'))->run([
                config('scanner.headless.binary'),
                '--headless=new',
                '--disable-gpu',
                '--disable-extensions',
                '--disable-background-networking',
                '--disable-component-update',
                '--disable-sync',
                '--no-first-run',
                '--no-proxy-server',
                '--force-webrtc-ip-handling-policy=disable_non_proxied_udp',
                "--user-data-dir={$profile}",
                '--host-resolver-rules='.$this->resolverRules($pin),
                ...($isTlsTrusted ? [] : ['--ignore-certificate-errors']),
                '--virtual-time-budget=4000',
                '--dump-dom',
                $url,
            ]);
        } catch (ProcessTimedOutException) {
            return null;
        } finally {
            File::deleteDirectory($profile);
        }

        return $result->successful() && $result->output() !== '' ? $result->output() : null;
    }

    private function resolverRules(PinnedHost $pin): string
    {
        $host = $pin->host === $pin->ip ? $pin->bracketedIp() : $pin->host;

        return "MAP {$host} {$pin->bracketedIp()}:{$pin->port}, MAP * ~NOTFOUND";
    }
}
