<?php

namespace App\Enums;

enum ScanPhase: string
{
    case Preflight = 'preflight';
    case Crawl = 'crawl';
    case Exposure = 'exposure';
    case Probe = 'probe';
    case Finalize = 'finalize';

    public function label(): string
    {
        return match ($this) {
            self::Preflight => 'Pemeriksaan awal',
            self::Crawl => 'Crawling dan analisis',
            self::Exposure => 'Cek berkas sensitif',
            self::Probe => 'Probe aman',
            self::Finalize => 'Penyelesaian',
        };
    }

    public function next(ScanMode $mode): self
    {
        return match ($this) {
            self::Preflight => self::Crawl,
            self::Crawl => $mode->coversActive() ? self::Exposure : self::Finalize,
            self::Exposure => self::Probe,
            self::Probe, self::Finalize => self::Finalize,
        };
    }
}
