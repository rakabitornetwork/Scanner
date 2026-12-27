<?php

namespace App\Services\Scanner\Passive;

use App\Services\Scanner\Http\HttpExchange;
use App\Services\Scanner\Support\Issue;
use Illuminate\Support\Str;

class ServerFingerprintAnalyzer implements PassiveAnalyzer
{
    private const array BANNER_HEADERS = ['server', 'x-powered-by', 'x-aspnet-version', 'x-aspnetmvc-version', 'x-generator'];

    public function analyze(HttpExchange $exchange): array
    {
        $issues = [];

        foreach (self::BANNER_HEADERS as $header) {
            $value = (string) $exchange->header($header);

            if (preg_match('/\d+\.\d+/', $value) === 1) {
                $issues[] = new Issue('SERVER_BANNER', $exchange, "{$header}: {$value}", $header);
            }
        }

        return $issues;
    }

    /**
     * Short list of technologies the response reveals.
     */
    public function fingerprint(HttpExchange $exchange): ?string
    {
        $cookies = implode(' ', $exchange->headerLines('set-cookie'));
        $generator = Str::match('/<meta[^>]+name=["\']generator["\'][^>]+content=["\']([^"\']{1,60})/i', $exchange->body);

        $technologies = array_filter([
            $exchange->header('server'),
            $exchange->header('x-powered-by'),
            $generator,
            preg_match('/laravel[_-]session/i', $cookies) === 1 ? 'Laravel' : null,
            Str::contains($cookies, 'PHPSESSID') ? 'PHP' : null,
            Str::contains($cookies, 'JSESSIONID') ? 'Java' : null,
            Str::contains($cookies, 'ASP.NET_SessionId') ? 'ASP.NET' : null,
            Str::contains($exchange->body, '/wp-content/') ? 'WordPress' : null,
        ]);

        return $technologies === [] ? null : Str::limit(implode(', ', array_unique($technologies)), 200);
    }
}
