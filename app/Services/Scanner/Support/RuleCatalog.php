<?php

namespace App\Services\Scanner\Support;

use App\Enums\Confidence;
use App\Enums\RuleKind;
use App\Enums\Severity;
use InvalidArgumentException;

/**
 * Every rule the scanner can report, with its classification and remediation document.
 */
class RuleCatalog
{
    private const string ACCESS = 'A01:2025 Broken Access Control';

    private const string MISCONFIG = 'A02:2025 Security Misconfiguration';

    private const string CRYPTO = 'A04:2025 Cryptographic Failures';

    private const string INJECTION = 'A05:2025 Injection';

    private const string EXCEPTIONS = 'A10:2025 Mishandling of Exceptional Conditions';

    /** @var array<string, RuleDefinition>|null */
    private static ?array $rules = null;

    public static function get(string $code): RuleDefinition
    {
        return self::all()[$code] ?? throw new InvalidArgumentException("Unknown rule [{$code}].");
    }

    /**
     * @return array<string, RuleDefinition>
     */
    public static function all(): array
    {
        return self::$rules ??= self::build();
    }

    /**
     * @return array<string, RuleDefinition>
     */
    private static function build(): array
    {
        [$critical, $high, $medium, $low, $info] = Severity::cases();
        [$certain, $likely, $weak] = Confidence::cases();
        [$passive, $exposure, $probe, $dom] = RuleKind::cases();

        $rows = [
            ['HDR_CSP_MISSING', 'Header Content-Security-Policy tidak ada', $low, $certain, 'CWE-693', self::MISCONFIG, $passive, 'content-security-policy', true],
            ['HDR_CSP_WEAK', 'Content-Security-Policy terlalu longgar', $low, $certain, 'CWE-693', self::MISCONFIG, $passive, 'content-security-policy', true],
            ['HDR_HSTS_MISSING', 'Header Strict-Transport-Security tidak ada', $low, $certain, 'CWE-319', self::MISCONFIG, $passive, 'strict-transport-security', true],
            ['HDR_HSTS_WEAK', 'Masa berlaku HSTS terlalu singkat', $low, $certain, 'CWE-319', self::MISCONFIG, $passive, 'strict-transport-security', true],
            ['HDR_XFO_MISSING', 'Tidak ada perlindungan clickjacking', $medium, $certain, 'CWE-1021', self::MISCONFIG, $passive, 'clickjacking', true],
            ['HDR_XCTO_MISSING', 'Header X-Content-Type-Options tidak ada', $low, $certain, 'CWE-693', self::MISCONFIG, $passive, 'content-type-options', true],
            ['HDR_REFERRER_POLICY_MISSING', 'Header Referrer-Policy tidak ada', $low, $certain, 'CWE-200', self::MISCONFIG, $passive, 'referrer-policy', true],
            ['HDR_PERMISSIONS_POLICY_MISSING', 'Header Permissions-Policy tidak ada', $info, $certain, 'CWE-693', self::MISCONFIG, $passive, 'permissions-policy', true],
            ['COOKIE_NO_HTTPONLY', 'Cookie tanpa atribut HttpOnly', $medium, $likely, 'CWE-1004', self::MISCONFIG, $passive, 'cookie-attributes', true],
            ['COOKIE_NO_SECURE', 'Cookie tanpa atribut Secure', $medium, $certain, 'CWE-614', self::MISCONFIG, $passive, 'cookie-attributes', true],
            ['COOKIE_NO_SAMESITE', 'Cookie tanpa atribut SameSite', $low, $certain, 'CWE-1275', self::MISCONFIG, $passive, 'cookie-attributes', true],
            ['CORS_CREDENTIALS', 'CORS memantulkan origin asing beserta kredensial', $high, $certain, 'CWE-942', self::MISCONFIG, $passive, 'cors', true],
            ['CORS_PERMISSIVE', 'CORS mengizinkan origin sembarang', $low, $likely, 'CWE-942', self::MISCONFIG, $passive, 'cors', true],
            ['TLS_CERT_INVALID', 'Sertifikat TLS tidak valid', $high, $certain, 'CWE-295', self::CRYPTO, $passive, 'tls-certificate', true],
            ['TLS_CERT_EXPIRED', 'Sertifikat TLS kedaluwarsa', $high, $certain, 'CWE-298', self::CRYPTO, $passive, 'tls-certificate', true],
            ['TLS_CERT_EXPIRING', 'Sertifikat TLS segera kedaluwarsa', $low, $certain, 'CWE-298', self::CRYPTO, $passive, 'tls-certificate', true],
            ['TLS_LEGACY_PROTOCOL', 'Server menerima TLS 1.0/1.1', $medium, $certain, 'CWE-327', self::CRYPTO, $passive, 'tls-protocol', true],
            ['TRANSPORT_NO_HTTPS', 'Situs dapat diakses tanpa HTTPS', $medium, $certain, 'CWE-319', self::CRYPTO, $passive, 'https-redirect', true],
            ['FORM_PASSWORD_INSECURE', 'Formulir kata sandi dikirim lewat HTTP', $high, $certain, 'CWE-319', self::CRYPTO, $passive, 'https-redirect'],
            ['MIXED_CONTENT', 'Halaman HTTPS memuat sumber daya HTTP', $low, $certain, 'CWE-319', self::CRYPTO, $passive, 'mixed-content'],
            ['SERVER_BANNER', 'Versi perangkat lunak server terekspos', $low, $certain, 'CWE-497', self::MISCONFIG, $passive, 'server-banner', true],
            ['ERROR_VERBOSE', 'Pesan galat atau stack trace terekspos', $medium, $likely, 'CWE-209', self::EXCEPTIONS, $passive, 'verbose-errors'],
            ['DIRECTORY_LISTING', 'Daftar isi direktori terbuka', $medium, $certain, 'CWE-548', self::ACCESS, $passive, 'directory-listing'],

            ['EXPOSED_ENV', 'Berkas .env dapat diunduh', $critical, $certain, 'CWE-538', self::MISCONFIG, $exposure, 'exposed-files'],
            ['EXPOSED_GIT', 'Repositori .git terekspos', $high, $certain, 'CWE-527', self::MISCONFIG, $exposure, 'exposed-files'],
            ['EXPOSED_BACKUP', 'Berkas cadangan dapat diunduh', $high, $certain, 'CWE-530', self::MISCONFIG, $exposure, 'exposed-files'],
            ['EXPOSED_DEBUG', 'Halaman atau log diagnostik terekspos', $medium, $certain, 'CWE-489', self::MISCONFIG, $exposure, 'exposed-diagnostics'],

            ['XSS_REFLECTED', 'Reflected Cross-Site Scripting (XSS)', $high, $certain, 'CWE-79', self::INJECTION, $probe, 'xss'],
            ['SQLI_ERROR', 'Indikasi SQL Injection (berbasis galat)', $critical, $likely, 'CWE-89', self::INJECTION, $probe, 'sql-injection'],
            ['SQLI_BOOLEAN', 'Indikasi SQL Injection (berbasis boolean)', $critical, $likely, 'CWE-89', self::INJECTION, $probe, 'sql-injection'],
            ['OPEN_REDIRECT', 'Open Redirect', $medium, $certain, 'CWE-601', self::ACCESS, $probe, 'open-redirect'],
            ['PATH_TRAVERSAL', 'Path Traversal', $high, $certain, 'CWE-22', self::ACCESS, $probe, 'path-traversal'],
            ['SSRF_INDICATION', 'Indikasi Server-Side Request Forgery (SSRF)', $medium, $weak, 'CWE-918', self::ACCESS, $probe, 'ssrf'],

            ['XSS_DOM', 'DOM-based Cross-Site Scripting (XSS)', $high, $certain, 'CWE-79', self::INJECTION, $dom, 'dom-xss'],
        ];

        $rules = [];

        foreach ($rows as $row) {
            $rules[$row[0]] = new RuleDefinition(...$row);
        }

        return $rules;
    }
}
