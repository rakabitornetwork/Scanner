<?php

namespace App\Enums;

enum ScanStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Paused = 'paused';
    case Stopping = 'stopping';
    case Stopped = 'stopped';
    case Completed = 'completed';
    case Aborted = 'aborted';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Antre',
            self::Running => 'Berjalan',
            self::Paused => 'Dijeda',
            self::Stopping => 'Menghentikan',
            self::Stopped => 'Dihentikan',
            self::Completed => 'Selesai',
            self::Aborted => 'Dibatalkan',
            self::Failed => 'Gagal',
        };
    }

    public function isFinished(): bool
    {
        return in_array($this, [self::Stopped, self::Completed, self::Aborted, self::Failed], true);
    }
}
