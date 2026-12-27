<?php

namespace App\Services\Scanner\Active;

use App\Models\Endpoint;
use App\Services\Scanner\Http\HttpExchange;
use App\Services\Scanner\Http\ScanHttpClient;
use App\Services\Scanner\Support\Issue;

/**
 * Sends safe, non-destructive probes. Requires proven authorization for the target.
 */
class ActiveScanner
{
    /** @var list<Probe> */
    private array $probes;

    public function __construct(
        ReflectedXssProbe $reflectedXss,
        SqlInjectionProbe $sqlInjection,
        OpenRedirectProbe $openRedirect,
        PathTraversalProbe $pathTraversal,
        SsrfIndicationProbe $ssrfIndication,
    ) {
        $this->probes = [$reflectedXss, $sqlInjection, $openRedirect, $pathTraversal, $ssrfIndication];
    }

    /**
     * Parameter and probe combinations for an endpoint, in a stable order so a scan can resume between them.
     *
     * @return list<array{string, Probe}>
     */
    public function tasksFor(Endpoint $endpoint): array
    {
        $parameters = array_slice(array_keys($endpoint->params ?? []), 0, config('scanner.limits.max_params_per_endpoint'));
        $tasks = [];

        foreach ($parameters as $parameter) {
            foreach ($this->probes as $probe) {
                $tasks[] = [(string) $parameter, $probe];
            }
        }

        return $tasks;
    }

    public function probe(ScanHttpClient $client, Endpoint $endpoint, string $parameter, Probe $probe): ?Issue
    {
        $target = new ProbeTarget($client, $endpoint, $parameter);

        return $probe->appliesTo($target) ? $probe->run($target) : null;
    }

    /**
     * Repeat the probe behind one rule, used by re-tests.
     */
    public function probeRule(ScanHttpClient $client, Endpoint $endpoint, string $parameter, string $ruleCode): ?Issue
    {
        foreach ($this->probes as $probe) {
            if (in_array($ruleCode, $probe->ruleCodes(), true)) {
                return $this->probe($client, $endpoint, $parameter, $probe);
            }
        }

        return null;
    }

    public function checkExposure(ScanHttpClient $client, ExposureCheck $check, string $url): ?Issue
    {
        $exchange = $client->get($url, ['Range' => 'bytes=0-2047'], tolerateFailure: true);

        if (! $exchange->isSuccessful() || preg_match($check->signature, substr($exchange->body, 0, 65_536)) !== 1) {
            return null;
        }

        $expectsHtml = str_contains($check->signature, '<title>');

        if (! $expectsHtml && preg_match('~^\s*<(?:!doctype|html)~i', $exchange->body) === 1) {
            return null;
        }

        return new Issue($check->ruleCode, $exchange, $this->exposureProof($check, $exchange), includeBody: false);
    }

    /**
     * Describe exposed content without keeping any of its values.
     */
    private function exposureProof(ExposureCheck $check, HttpExchange $exchange): string
    {
        if ($check->ruleCode !== 'EXPOSED_ENV') {
            return "{$check->path} dapat diunduh dan isinya cocok dengan format aslinya. Isinya tidak disimpan.";
        }

        preg_match_all('~^\s*(?:export\s+)?([A-Z][A-Z0-9_]{2,})\s*=~m', $exchange->body, $names);

        return "{$check->path} dapat diunduh. Nama variabel yang terlihat (nilai tidak disimpan): ".implode(', ', array_slice($names[1], 0, 15));
    }
}
