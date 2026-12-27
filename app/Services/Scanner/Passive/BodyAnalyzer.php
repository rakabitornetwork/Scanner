<?php

namespace App\Services\Scanner\Passive;

use App\Services\Scanner\Http\HttpExchange;
use App\Services\Scanner\Support\Issue;
use App\Services\Scanner\Support\SqlErrorSignatures;

class BodyAnalyzer implements PassiveAnalyzer
{
    private const array ERROR_PATTERNS = [
        'PHP' => '~(?:Fatal error|Parse error|Warning|Notice|Deprecated)(?:</b>)?:\s.{1,300}? in (?:<b>)?/[^\s<]+\.php~s',
        'PHP stack trace' => '~#0 /[^\s]+\.php\(\d+\): ~',
        'Laravel/Symfony' => '~(?:Illuminate\\\\[A-Z]\w+\\\\\w+Exception|Symfony\\\\Component\\\\\w+\\\\Exception\\\\\w+)~',
        'Java' => '~\bat (?:[\w$]+\.)+[\w$]+\((?:[\w$]+\.java:\d+|Native Method)\)~',
        'Python' => '~Traceback \(most recent call last\):~',
        '.NET' => '~(?:Server Error in \'/[^\']*\' Application|\bat System\.[\w.]+\()~',
        'Node.js' => '~\bat .{1,120}\(?/[^\s)]+\.(?:c|m)?js:\d+:\d+\)?~',
        'Ruby' => '~/[\w./-]+\.rb:\d+:in [`\']~',
    ];

    public function analyze(HttpExchange $exchange): array
    {
        if ($exchange->body === '') {
            return [];
        }

        return array_values(array_filter([
            $this->verboseError($exchange),
            $this->directoryListing($exchange),
            $this->insecurePasswordForm($exchange),
            $this->mixedContent($exchange),
        ]));
    }

    private function verboseError(HttpExchange $exchange): ?Issue
    {
        foreach (self::ERROR_PATTERNS as $technology => $pattern) {
            if (preg_match($pattern, $exchange->body, $match) === 1) {
                return new Issue('ERROR_VERBOSE', $exchange, "Pola galat {$technology} ditemukan di isi respons.", needle: substr($match[0], 0, 120));
            }
        }

        $sqlError = SqlErrorSignatures::find($exchange->body);

        return $sqlError === null ? null : new Issue(
            'ERROR_VERBOSE', $exchange, 'Pesan galat basis data ditemukan di isi respons.', needle: $sqlError,
        );
    }

    private function directoryListing(HttpExchange $exchange): ?Issue
    {
        $isListing = $exchange->isSuccessful()
            && preg_match('~<title>\s*(Index of /[^<]*|Directory listing for /[^<]*)</title>~i', $exchange->body, $match) === 1;

        return $isListing ? new Issue('DIRECTORY_LISTING', $exchange, trim($match[1]), needle: $match[1]) : null;
    }

    private function insecurePasswordForm(HttpExchange $exchange): ?Issue
    {
        if (preg_match('~<input\b[^>]*\btype=["\']?password~i', $exchange->body, $match) !== 1) {
            return null;
        }

        $postsToHttp = preg_match('~<form\b[^>]*\baction=["\']http://~i', $exchange->body) === 1;

        return $exchange->isSecure() && ! $postsToHttp ? null : new Issue(
            'FORM_PASSWORD_INSECURE', $exchange, 'Kolom kata sandi dimuat atau dikirim lewat koneksi tanpa enkripsi.', needle: $match[0],
        );
    }

    private function mixedContent(HttpExchange $exchange): ?Issue
    {
        $pattern = '~<(?:script|img|iframe|audio|video|source)\b[^>]*\bsrc=["\'](http://[^"\']+)|<link\b[^>]*\brel=["\']stylesheet["\'][^>]*\bhref=["\'](http://[^"\']+)~i';

        if (! $exchange->isSecure() || preg_match($pattern, $exchange->body, $match) !== 1) {
            return null;
        }

        return new Issue('MIXED_CONTENT', $exchange, 'Sumber daya HTTP: '.end($match), needle: end($match));
    }
}
