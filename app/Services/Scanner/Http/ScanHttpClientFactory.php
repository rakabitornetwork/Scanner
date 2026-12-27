<?php

namespace App\Services\Scanner\Http;

use App\Models\Target;

class ScanHttpClientFactory
{
    public function __construct(private SsrfGuard $guard, private HostThrottle $throttle) {}

    public function make(Target $target, ?RequestGate $gate = null, bool $tlsTrusted = true): ScanHttpClient
    {
        return new ScanHttpClient($this->guard, $this->throttle, $target, $gate, $tlsTrusted);
    }
}
