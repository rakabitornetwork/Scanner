<?php

namespace App\Services\Scanner\Passive;

use App\Services\Scanner\Http\PinnedHost;
use Carbon\CarbonImmutable;

class TlsInspector
{
    /**
     * Inspect certificate and protocol support, or return null when no TLS connection is possible.
     */
    public function inspect(PinnedHost $pin): ?TlsReport
    {
        $error = null;
        $certificate = $this->handshake($pin, ['verify_peer' => true, 'verify_peer_name' => true], $error);
        $verificationError = $certificate === null ? $error : null;
        $certificate ??= $this->handshake($pin, ['verify_peer' => false, 'verify_peer_name' => false]);

        if ($certificate === null) {
            return null;
        }

        return new TlsReport(
            $verificationError,
            isset($certificate['validTo_time_t']) ? CarbonImmutable::createFromTimestamp($certificate['validTo_time_t'], config('app.timezone')) : null,
            $certificate['issuer']['O'] ?? $certificate['issuer']['CN'] ?? null,
            $this->legacyProtocols($pin),
        );
    }

    /**
     * @return list<string>
     */
    private function legacyProtocols(PinnedHost $pin): array
    {
        $methods = [
            'TLS 1.0' => STREAM_CRYPTO_METHOD_TLSv1_0_CLIENT,
            'TLS 1.1' => STREAM_CRYPTO_METHOD_TLSv1_1_CLIENT,
        ];

        return array_keys(array_filter($methods, fn (int $method): bool => $this->handshake($pin, [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'crypto_method' => $method,
            'ciphers' => 'DEFAULT@SECLEVEL=0',
        ]) !== null));
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>|null
     */
    private function handshake(PinnedHost $pin, array $options, ?string &$error = null): ?array
    {
        $context = stream_context_create(['ssl' => [
            'peer_name' => $pin->host,
            'SNI_enabled' => true,
            'capture_peer_cert' => true,
            ...$options,
        ]]);

        $warning = null;
        set_error_handler(function (int $level, string $message) use (&$warning): bool {
            $warning ??= $message;

            return true;
        });

        try {
            $connection = stream_socket_client(
                "ssl://{$pin->bracketedIp()}:{$pin->port}",
                $errorCode,
                $errorMessage,
                config('scanner.http.connect_timeout'),
                STREAM_CLIENT_CONNECT,
                $context,
            );
        } finally {
            restore_error_handler();
        }

        if ($connection === false) {
            $error = $warning ?? $errorMessage ?: 'Handshake TLS gagal.';

            return null;
        }

        $certificate = stream_context_get_params($connection)['options']['ssl']['peer_certificate'] ?? null;
        fclose($connection);

        return $certificate ? (openssl_x509_parse($certificate) ?: null) : null;
    }
}
