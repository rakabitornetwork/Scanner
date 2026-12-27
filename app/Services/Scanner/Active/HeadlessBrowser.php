<?php

namespace App\Services\Scanner\Active;

use App\Services\Scanner\Http\PinnedHost;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

class HeadlessBrowser
{
    /**
     * Return the serialized DOM after scripts ran. The browser can reach the pinned address only.
     */
    public function render(string $url, PinnedHost $pin): ?string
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
        return $pin->host === $pin->ip
            ? "MAP * ~NOTFOUND, EXCLUDE {$pin->ip}"
            : "MAP {$pin->host} {$pin->bracketedIp()}, MAP * ~NOTFOUND";
    }
}
