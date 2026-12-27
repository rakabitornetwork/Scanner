<?php

namespace App\Enums;

enum RetestStatus: string
{
    case Queued = 'queued';
    case StillVulnerable = 'still_vulnerable';
    case Fixed = 'fixed';
    case Inconclusive = 'inconclusive';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Re-test antre',
            self::StillVulnerable => 'Masih rentan',
            self::Fixed => 'Terverifikasi diperbaiki',
            self::Inconclusive => 'Tidak konklusif',
        };
    }
}
