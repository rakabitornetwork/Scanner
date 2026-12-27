<?php

namespace Tests\Unit\Services\Scanner\Support;

use App\Services\Scanner\Http\HttpExchange;
use App\Services\Scanner\Support\EvidenceSanitizer;
use App\Services\Scanner\Support\Issue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EvidenceSanitizerTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function textsWithSecrets(): array
    {
        return [
            'cookie value' => ['set-cookie: session=s3cr3tvalue; Path=/', 's3cr3tvalue'],
            'authorization header' => ['Authorization: Bearer abcdef123456', 'abcdef123456'],
            'password assignment' => ['DB_PASSWORD=hunter2secret', 'hunter2secret'],
            'JSON secret' => ['{"api_key": "zxcvbnm98765"}', 'zxcvbnm98765'],
            'JWT' => ['x eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.c2lnbmF0dXJl y', 'eyJzdWIiOiIxIn0'],
            'AWS access key' => ['id AKIAIOSFODNN7EXAMPLE', 'AKIAIOSFODNN7EXAMPLE'],
            'private key' => ["-----BEGIN RSA PRIVATE KEY-----\nMIIEowIBAAKC\n-----END RSA PRIVATE KEY-----", 'MIIEowIBAAKC'],
            'connection string' => ['mysql://root:toorpass@db/app', 'toorpass'],
            'hidden form token' => ['<input type="hidden" name="_token" value="Zm9vYmFyYmF6">', 'Zm9vYmFyYmF6'],
        ];
    }

    #[DataProvider('textsWithSecrets')]
    public function test_masks_secret(string $text, string $secret): void
    {
        $clean = (new EvidenceSanitizer)->clean($text);

        $this->assertStringNotContainsString($secret, $clean);
        $this->assertStringContainsString('[DISAMARKAN]', $clean);
    }

    public function test_masks_the_targets_own_credentials_wherever_they_appear(): void
    {
        $sanitizer = EvidenceSanitizer::forCredentials(['cookie' => 'sid=abc123xyz', 'headers' => ['X-Team' => 'blue-squad-42']]);

        $clean = $sanitizer->clean('Halo abc123xyz dari blue-squad-42');

        $this->assertSame('Halo [DISAMARKAN] dari [DISAMARKAN]', $clean);
    }

    public function test_evidence_keeps_the_excerpt_around_the_needle_and_hides_custom_request_headers(): void
    {
        $exchange = new HttpExchange('GET', 'https://app.example.com/?q=1', ['X-Api-Key' => 'topsecretvalue', 'Accept' => '*/*'], [], 200, ['content-type' => ['text/html']], str_repeat('a', 1000).'NEEDLE'.str_repeat('b', 1000));

        $evidence = (new EvidenceSanitizer)->evidence(new Issue('XSS_REFLECTED', $exchange, 'bukti', 'q', 'NEEDLE'));

        $this->assertStringContainsString('NEEDLE', $evidence['response']);
        $this->assertLessThan(700, strlen($evidence['response']));
        $this->assertStringNotContainsString('topsecretvalue', $evidence['request']);
        $this->assertStringContainsString('GET /?q=1 HTTP/1.1', $evidence['request']);
    }

    public function test_masks_sensitive_query_parameters_in_urls(): void
    {
        $this->assertSame(
            'https://app.example.com/reset?token=[DISAMARKAN]&page=2',
            EvidenceSanitizer::maskUrl('https://app.example.com/reset?token=abc123&page=2'),
        );
    }
}
