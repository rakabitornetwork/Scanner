<?php

namespace App\Services\Scanner\Active;

use App\Services\Scanner\Support\Issue;

class OpenRedirectProbe implements Probe
{
    /**
     * Reserved top-level domain (RFC 2606): nobody can receive the redirected visitor.
     */
    private const string CANARY_HOST = 'redirect-check.webvulnscanner.invalid';

    private const string PARAMETER_NAME = '/(^|[_-])(url|uri|redir(ect)?(_?(to|uri|url))?|return(_?(to|url))?|next|continue|dest(ination)?|goto|target|back|callback|forward|out|link)$/i';

    public function ruleCodes(): array
    {
        return ['OPEN_REDIRECT'];
    }

    public function appliesTo(ProbeTarget $target): bool
    {
        return preg_match(self::PARAMETER_NAME, $target->parameter) === 1
            || preg_match('~^(https?:)?//~i', $target->originalValue()) === 1;
    }

    public function run(ProbeTarget $target): ?Issue
    {
        foreach (['https://'.self::CANARY_HOST.'/', '//'.self::CANARY_HOST.'/'] as $payload) {
            $exchange = $target->request($payload);
            $location = trim((string) $exchange->header('location'));

            if ($exchange->isRedirect() && parse_url($location, PHP_URL_HOST) === self::CANARY_HOST) {
                return new Issue('OPEN_REDIRECT', $exchange, "Header Location mengarah ke domain luar: {$location}", $target->parameter);
            }
        }

        return null;
    }
}
