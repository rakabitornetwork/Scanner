<?php

namespace App\Enums;

enum ScanAction: string
{
    case Pause = 'pause';
    case Resume = 'resume';
    case Stop = 'stop';
    case Abort = 'abort';

    /**
     * @return list<ScanStatus>
     */
    public function allowedFrom(): array
    {
        return match ($this) {
            self::Pause => [ScanStatus::Queued, ScanStatus::Running],
            self::Resume => [ScanStatus::Paused],
            self::Stop => [ScanStatus::Queued, ScanStatus::Running, ScanStatus::Paused],
            self::Abort => [ScanStatus::Queued, ScanStatus::Running, ScanStatus::Paused, ScanStatus::Stopping],
        };
    }

    public function resultingStatus(): ScanStatus
    {
        return match ($this) {
            self::Pause => ScanStatus::Paused,
            self::Resume => ScanStatus::Queued,
            self::Stop => ScanStatus::Stopping,
            self::Abort => ScanStatus::Aborted,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Pause => 'Jeda',
            self::Resume => 'Lanjutkan',
            self::Stop => 'Hentikan',
            self::Abort => 'Batalkan',
        };
    }
}
