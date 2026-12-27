<?php

namespace Tests\Unit\Services\Scanner\Http;

use App\Services\Scanner\Http\TargetScope;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class TargetScopeTest extends TestCase
{
    #[TestWith(['https://app.example.com/', 'https://app.example.com/login'], 'same host')]
    #[TestWith(['http://app.example.com/', 'https://app.example.com/'], 'upgrade to HTTPS on default ports')]
    #[TestWith(['http://app.example.com:8080/', 'http://APP.example.com:8080/x'], 'same custom port')]
    public function test_accepts_url_on_the_target_host(string $baseUrl, string $url): void
    {
        $this->assertTrue((new TargetScope($baseUrl))->contains($url));
    }

    #[TestWith(['https://app.example.com/', 'https://evil.example.com/'], 'other subdomain')]
    #[TestWith(['https://app.example.com/', 'https://app.example.com.evil.test/'], 'host used as prefix')]
    #[TestWith(['https://app.example.com/', 'https://app.example.com:8443/'], 'other port')]
    #[TestWith(['http://app.example.com:8080/', 'https://app.example.com/'], 'default port from a custom port')]
    #[TestWith(['https://app.example.com/', 'javascript:alert(1)'], 'other scheme')]
    #[TestWith(['https://app.example.com/', '//app.example.com/'], 'relative URL')]
    public function test_rejects_url_outside_the_target_host(string $baseUrl, string $url): void
    {
        $this->assertFalse((new TargetScope($baseUrl))->contains($url));
    }

    public function test_limits_urls_to_the_scope_pattern_but_keeps_the_base_url(): void
    {
        $scope = new TargetScope('https://app.example.com/', '^https://app\.example\.com/shop/');

        $this->assertTrue($scope->contains('https://app.example.com/shop/cart'));
        $this->assertTrue($scope->contains('https://app.example.com/'));
        $this->assertFalse($scope->contains('https://app.example.com/admin'));
    }

    public function test_compile_returns_null_for_an_invalid_pattern(): void
    {
        $this->assertNull(TargetScope::compile('/shop/('));
        $this->assertSame('~/~user/~i', str_replace('\~', '~', (string) TargetScope::compile('/~user/')));
    }
}
