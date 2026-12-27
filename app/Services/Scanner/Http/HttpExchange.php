<?php

namespace App\Services\Scanner\Http;

use Illuminate\Support\Str;

final readonly class HttpExchange
{
    /**
     * @param  array<string, string>  $requestHeaders
     * @param  array<string, string>  $form
     * @param  array<string, list<string>>  $headers  Response headers keyed by lower-case name
     */
    public function __construct(
        public string $method,
        public string $url,
        public array $requestHeaders,
        public array $form,
        public int $status,
        public array $headers,
        public string $body,
    ) {}

    public function header(string $name): ?string
    {
        return isset($this->headers[$name]) ? implode(', ', $this->headers[$name]) : null;
    }

    /**
     * @return list<string>
     */
    public function headerLines(string $name): array
    {
        return $this->headers[$name] ?? [];
    }

    public function isHtml(): bool
    {
        return Str::contains((string) $this->header('content-type'), ['text/html', 'application/xhtml'], ignoreCase: true);
    }

    public function isRedirect(): bool
    {
        return in_array($this->status, [301, 302, 303, 307, 308], true) && $this->header('location') !== null;
    }

    public function isSuccessful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /**
     * Statuses typically returned by a WAF, a rate limiter or an authentication wall.
     */
    public function isBlocked(): bool
    {
        return in_array($this->status, [401, 403, 406, 419, 429, 503], true);
    }

    public function isSecure(): bool
    {
        return Str::startsWith(Str::lower($this->url), 'https://');
    }
}
