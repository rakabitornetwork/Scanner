<?php

namespace Tests\Unit\Services\Scanner\Passive;

use App\Services\Scanner\Http\HttpExchange;
use App\Services\Scanner\Passive\BodyAnalyzer;
use App\Services\Scanner\Passive\CookieAnalyzer;
use App\Services\Scanner\Passive\PassiveAnalyzer;
use App\Services\Scanner\Passive\SecurityHeadersAnalyzer;
use App\Services\Scanner\Passive\ServerFingerprintAnalyzer;
use App\Services\Scanner\Support\Issue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PassiveAnalyzersTest extends TestCase
{
    private const array HARDENED_HEADERS = [
        'content-type' => ['text/html'],
        'content-security-policy' => ["default-src 'self'; frame-ancestors 'none'"],
        'strict-transport-security' => ['max-age=31536000'],
        'x-content-type-options' => ['nosniff'],
        'referrer-policy' => ['same-origin'],
        'permissions-policy' => ['camera=()'],
    ];

    /**
     * @return array<string, array{PassiveAnalyzer, HttpExchange, list<string>}>
     */
    public static function exchanges(): array
    {
        $headers = new SecurityHeadersAnalyzer;
        $cookies = new CookieAnalyzer;
        $body = new BodyAnalyzer;
        $banner = new ServerFingerprintAnalyzer;
        $csp = fn (string $policy): array => ['content-security-policy' => [$policy], ...array_diff_key(self::HARDENED_HEADERS, ['content-security-policy' => 1])];

        return [
            'hardened page' => [$headers, self::page(self::HARDENED_HEADERS), []],
            'bare HTTPS page' => [$headers, self::page(['content-type' => ['text/html']]), [
                'HDR_XCTO_MISSING', 'HDR_HSTS_MISSING', 'HDR_CSP_MISSING', 'HDR_XFO_MISSING', 'HDR_REFERRER_POLICY_MISSING', 'HDR_PERMISSIONS_POLICY_MISSING',
            ]],
            'JSON over HTTP needs no document headers' => [$headers, self::page(['content-type' => ['application/json'], 'x-content-type-options' => ['nosniff']], url: 'http://a.test/'), []],
            'blocked page is not judged' => [$headers, self::page(['content-type' => ['text/html']], status: 403), []],
            'short HSTS' => [$headers, self::page([...self::HARDENED_HEADERS, 'strict-transport-security' => ['max-age=300']]), ['HDR_HSTS_WEAK']],
            'CSP with unsafe-inline' => [$headers, self::page($csp("script-src 'self' 'unsafe-inline'; frame-ancestors 'none'")), ['HDR_CSP_WEAK']],
            'CSP with nonce ignores unsafe-inline' => [$headers, self::page($csp("script-src 'nonce-abc' 'unsafe-inline'; frame-ancestors 'none'")), []],
            'CSP with wildcard' => [$headers, self::page($csp("default-src *; frame-ancestors 'none'")), ['HDR_CSP_WEAK']],

            'bare cookie' => [$cookies, self::page(['set-cookie' => ['PHPSESSID=x; path=/']]), ['COOKIE_NO_HTTPONLY', 'COOKIE_NO_SECURE', 'COOKIE_NO_SAMESITE']],
            'hardened cookie' => [$cookies, self::page(['set-cookie' => ['s=x; Secure; HttpOnly; SameSite=Lax']]), []],
            'CSRF cookie may be readable' => [$cookies, self::page(['set-cookie' => ['XSRF-TOKEN=x; Secure; SameSite=Lax']]), []],
            'deleted cookie' => [$cookies, self::page(['set-cookie' => ['s=; Max-Age=0']]), []],

            'PHP warning' => [$body, self::page([], '<b>Warning</b>: Undefined variable $x in <b>/var/www/a.php</b> on line 3'), ['ERROR_VERBOSE']],
            'Python traceback' => [$body, self::page([], 'Traceback (most recent call last):'), ['ERROR_VERBOSE']],
            'SQL error' => [$body, self::page([], 'SQLSTATE[42000]: oops'), ['ERROR_VERBOSE']],
            'directory listing' => [$body, self::page([], '<title>Index of /files</title>'), ['DIRECTORY_LISTING']],
            'password form over HTTP' => [$body, self::page([], '<input type="password">', url: 'http://a.test/'), ['FORM_PASSWORD_INSECURE']],
            'password form over HTTPS' => [$body, self::page([], '<input type="password">'), []],
            'mixed content' => [$body, self::page([], '<script src="http://cdn.test/a.js"></script>'), ['MIXED_CONTENT']],
            'plain link to HTTP is no mixed content' => [$body, self::page([], '<a href="http://b.test/">b</a>'), []],

            'versioned banner' => [$banner, self::page(['server' => ['nginx/1.18.0'], 'x-powered-by' => ['PHP/8.1.2']]), ['SERVER_BANNER', 'SERVER_BANNER']],
            'banner without version' => [$banner, self::page(['server' => ['nginx']]), []],
        ];
    }

    /**
     * @param  list<string>  $expectedRules
     */
    #[DataProvider('exchanges')]
    public function test_reports_expected_rules(PassiveAnalyzer $analyzer, HttpExchange $exchange, array $expectedRules): void
    {
        $rules = array_map(fn (Issue $issue): string => $issue->ruleCode, $analyzer->analyze($exchange));

        $this->assertSame($expectedRules, $rules);
    }

    /**
     * @param  array<string, list<string>>  $headers
     */
    private static function page(array $headers, string $body = '<p>ok</p>', int $status = 200, string $url = 'https://a.test/'): HttpExchange
    {
        return new HttpExchange('GET', $url, [], [], $status, $headers, $body);
    }
}
