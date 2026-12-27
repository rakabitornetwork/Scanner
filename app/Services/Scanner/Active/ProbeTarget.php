<?php

namespace App\Services\Scanner\Active;

use App\Models\Endpoint;
use App\Services\Scanner\Http\HttpExchange;
use App\Services\Scanner\Http\ScanHttpClient;
use App\Services\Scanner\Support\UrlKey;

/**
 * One parameter of one endpoint, ready to be requested with different values.
 */
final class ProbeTarget
{
    private ?HttpExchange $baseline = null;

    public function __construct(
        private ScanHttpClient $client,
        private Endpoint $endpoint,
        public readonly string $parameter,
    ) {}

    public function originalValue(): string
    {
        $value = (string) ($this->endpoint->params[$this->parameter] ?? '');

        return $value === '' ? '1' : $value;
    }

    public function baseline(): HttpExchange
    {
        return $this->baseline ??= $this->request($this->originalValue());
    }

    public function request(string $value): HttpExchange
    {
        $params = array_replace($this->filledParams(), [$this->parameter => $value]);

        return $this->endpoint->method === 'GET'
            ? $this->client->get(UrlKey::withQuery($this->endpoint->url, $params))
            : $this->client->send($this->endpoint->method, $this->endpoint->url, $params);
    }

    /**
     * @return array<string, string>
     */
    private function filledParams(): array
    {
        return array_map(strval(...), $this->endpoint->params ?? []);
    }
}
