<?php

namespace App\Services\Scanner\Support;

use App\Services\Scanner\Http\HttpExchange;
use Illuminate\Support\Str;

/**
 * Turns an exchange into evidence that shows the problem without storing whole secrets.
 */
class EvidenceSanitizer
{
    private const string MASK = '[DISAMARKAN]';

    private const string SENSITIVE_NAME = '(?:pass(?:word|wd|phrase)?|pwd|secret|token|api[_-]?key|access[_-]?key|private[_-]?key|app[_-]?key|auth|credential|session|sid|signature|sandi)';

    private const int EXCERPT_RADIUS = 220;

    /**
     * @param  list<string>  $knownSecrets  Values that must never appear, such as the target's own credentials
     */
    public function __construct(private array $knownSecrets = []) {}

    /**
     * @param  array<string, mixed>|null  $auth
     */
    public static function forCredentials(?array $auth): self
    {
        $secrets = [];

        array_walk_recursive($auth, function (mixed $value) use (&$secrets): void {
            foreach (preg_split('/[;\s]+/', (string) $value) ?: [] as $part) {
                $secrets[] = Str::contains($part, '=') ? Str::after($part, '=') : $part;
            }
        });

        return new self(array_values(array_filter($secrets, fn (string $secret): bool => strlen($secret) >= 6)));
    }

    /**
     * @return array{request: string, response: string, proof: string}
     */
    public function evidence(Issue $issue): array
    {
        return [
            'request' => $issue->exchange ? $this->clean($this->request($issue->exchange)) : '',
            'response' => $issue->exchange ? $this->clean($this->response($issue->exchange, $issue)) : '',
            'proof' => $this->clean($issue->proof),
        ];
    }

    public function clean(string $text): string
    {
        $text = mb_scrub($text);

        foreach ($this->knownSecrets as $secret) {
            $text = str_replace([$secret, rawurlencode($secret)], self::MASK, $text);
        }

        $name = self::SENSITIVE_NAME;
        $mask = self::MASK;

        $rules = [
            '~-----BEGIN [A-Z ]*PRIVATE KEY-----.*?(-----END [A-Z ]*PRIVATE KEY-----|$)~s' => $mask,
            '~^((?:set-)?cookie:\s*[^=\s;]+=)[^;\r\n]*~im' => '$1'.$mask,
            '~^((?:proxy-)?authorization:\s*\w+\s+)\S+~im' => '$1'.$mask,
            '~\beyJ[\w-]{8,}\.[\w-]+\.[\w-]*~' => $mask,
            '~\b(?:AKIA|ASIA)[0-9A-Z]{16}\b~' => $mask,
            '~\b(?:gh[pousr]_|xox[abprs]-|sk[_-](?:live|test|ant)[_-])[\w-]{10,}~' => $mask,
            '~(\b[\w.-]*'.$name.'[\w.-]*["\']?\s*[=:]\s*["\']?)(?!\[DISAMARKAN)[^\s"\'&;,<>]{3,}~i' => '$1'.$mask,
            '~(<input\b[^>]*\bname=["\']?[^"\'>]*'.$name.'[^>]*\bvalue=["\'])[^"\']+~i' => '$1'.$mask,
            '~(\w+://[^/\s:@]+:)[^@\s/]+@~' => '$1'.$mask.'@',
        ];

        return (string) preg_replace(array_keys($rules), array_values($rules), $text);
    }

    /**
     * Mask the values of sensitive query parameters in a URL.
     */
    public static function maskUrl(string $url): string
    {
        return (string) preg_replace(
            '~([?&][^=&]*'.self::SENSITIVE_NAME.'[^=&]*=)[^&]+~i',
            '$1'.self::MASK,
            $url,
        );
    }

    private function request(HttpExchange $exchange): string
    {
        $parts = parse_url($exchange->url);
        $target = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
        $lines = ["{$exchange->method} {$target} HTTP/1.1", 'Host: '.($parts['host'] ?? '')];

        foreach ($exchange->requestHeaders as $name => $value) {
            $lines[] = in_array(Str::lower($name), ['user-agent', 'accept', 'origin', 'range'], true)
                ? "{$name}: {$value}"
                : "{$name}: ".self::MASK;
        }

        $body = $exchange->form === [] ? '' : "\n\n".http_build_query($exchange->form);

        return Str::limit(implode("\n", $lines).$body, 2000);
    }

    private function response(HttpExchange $exchange, Issue $issue): string
    {
        $lines = ["HTTP {$exchange->status}"];

        foreach ($exchange->headers as $name => $values) {
            foreach ($values as $value) {
                $lines[] = "{$name}: ".Str::limit($value, 300);
            }
        }

        $head = Str::limit(implode("\n", $lines), 2500);

        if (! $issue->includeBody || $issue->needle === null) {
            return $head;
        }

        return $head."\n\n".$this->excerpt($exchange->body, $issue->needle);
    }

    private function excerpt(string $body, string $needle): string
    {
        $position = stripos($body, $needle);

        if ($position === false) {
            return '';
        }

        $start = max(0, $position - self::EXCERPT_RADIUS);
        $length = strlen($needle) + 2 * self::EXCERPT_RADIUS;

        return ($start > 0 ? '…' : '').substr($body, $start, $length).($start + $length < strlen($body) ? '…' : '');
    }
}
