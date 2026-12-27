<?php

namespace App\Services\Scanner\Active;

use App\Enums\Confidence;
use App\Services\Scanner\Support\Issue;

/**
 * Reports parameters that make the server fetch a URL. Uses an unresolvable host, so no third
 * party or internal service is contacted through the target.
 */
class SsrfIndicationProbe implements Probe
{
    private const string PAYLOAD = 'http://ssrf-check.webvulnscanner.invalid/';

    private const string PARAMETER_NAME = '/(^|[_-])(url|uri|feed|webhook|proxy|fetch|src|source|image_?url|img_?url|remote|host|domain|endpoint|import)$/i';

    private const string FETCH_ERROR = '~could not resolve host|php_network_getaddresses|getaddrinfo(?: ENOTFOUND| failed)?|name or service not known|no address associated with hostname|cURL error 6|UnknownHostException|nodename nor servname|temporary failure in name resolution|no such host~i';

    public function ruleCodes(): array
    {
        return ['SSRF_INDICATION'];
    }

    public function appliesTo(ProbeTarget $target): bool
    {
        return preg_match(self::PARAMETER_NAME, $target->parameter) === 1
            || preg_match('~^https?://~i', $target->originalValue()) === 1;
    }

    public function run(ProbeTarget $target): ?Issue
    {
        $exchange = $target->request(self::PAYLOAD);

        if (preg_match(self::FETCH_ERROR, $exchange->body, $match) !== 1 || preg_match(self::FETCH_ERROR, $target->baseline()->body) === 1) {
            return null;
        }

        return new Issue(
            'SSRF_INDICATION', $exchange, 'Server mencoba menghubungi host dari parameter dan menampilkan galat resolusi nama.',
            $target->parameter, $match[0], Confidence::Medium,
        );
    }
}
