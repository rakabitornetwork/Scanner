<?php

namespace App\Services\Scanner\Passive;

use App\Enums\Confidence;
use App\Services\Scanner\Http\HttpExchange;
use App\Services\Scanner\Support\Issue;
use Illuminate\Support\Str;

class CookieAnalyzer implements PassiveAnalyzer
{
    /**
     * Double-submit CSRF cookies have to be readable by JavaScript.
     */
    private const string CSRF_COOKIE = '/^(xsrf-token|csrf-?token|_csrf|csrftoken)$/i';

    private const string SESSION_COOKIE = '/(sess|sid|auth|token|login|remember|jwt)/i';

    public function analyze(HttpExchange $exchange): array
    {
        $issues = [];

        foreach ($exchange->headerLines('set-cookie') as $line) {
            $attributes = array_map(trim(...), explode(';', $line));
            $name = Str::before(array_shift($attributes) ?? '', '=');
            $flags = array_map(fn (string $attribute): string => Str::lower(Str::before($attribute, '=')), $attributes);

            if ($name === '' || $this->isDeletion($line)) {
                continue;
            }

            if (! in_array('httponly', $flags, true) && preg_match(self::CSRF_COOKIE, $name) !== 1) {
                $confidence = preg_match(self::SESSION_COOKIE, $name) === 1 ? Confidence::High : Confidence::Low;
                $issues[] = new Issue('COOKIE_NO_HTTPONLY', $exchange, "Cookie {$name} dapat dibaca JavaScript.", $name, confidence: $confidence);
            }

            if ($exchange->isSecure() && ! in_array('secure', $flags, true)) {
                $issues[] = new Issue('COOKIE_NO_SECURE', $exchange, "Cookie {$name} dapat terkirim lewat HTTP.", $name);
            }

            if (! in_array('samesite', $flags, true)) {
                $issues[] = new Issue('COOKIE_NO_SAMESITE', $exchange, "Cookie {$name} tidak menyatakan kebijakan SameSite.", $name);
            }
        }

        return $issues;
    }

    private function isDeletion(string $line): bool
    {
        if (preg_match('/max-age\s*=\s*(-?\d+)/i', $line, $match) === 1) {
            return (int) $match[1] <= 0;
        }

        $expires = Str::match('/expires\s*=\s*([^;]+)/i', $line);

        return $expires !== '' && ($timestamp = strtotime($expires)) !== false && $timestamp < time();
    }
}
