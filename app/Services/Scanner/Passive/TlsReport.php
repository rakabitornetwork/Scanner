<?php

namespace App\Services\Scanner\Passive;

use Carbon\CarbonImmutable;

final readonly class TlsReport
{
    /**
     * @param  string|null  $verificationError  Null when the certificate chain and host name are valid
     * @param  list<string>  $legacyProtocols
     */
    public function __construct(
        public ?string $verificationError,
        public ?CarbonImmutable $expiresAt,
        public ?string $issuer,
        public array $legacyProtocols,
    ) {}

    public function isExpired(): bool
    {
        return $this->expiresAt?->isPast() ?? false;
    }

    public function isTrusted(): bool
    {
        return $this->verificationError === null && ! $this->isExpired();
    }
}
