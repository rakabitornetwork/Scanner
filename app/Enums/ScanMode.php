<?php

namespace App\Enums;

enum ScanMode: string
{
    case Passive = 'passive';
    case Active = 'active';
    case Full = 'full';

    public function label(): string
    {
        return match ($this) {
            self::Passive => 'Pasif',
            self::Active => 'Aktif',
            self::Full => 'Penuh',
        };
    }

    public function coversPassive(): bool
    {
        return $this !== self::Active;
    }

    public function coversActive(): bool
    {
        return $this !== self::Passive;
    }

    public function covers(RuleKind $kind): bool
    {
        return $kind === RuleKind::Passive ? $this->coversPassive() : $this->coversActive();
    }
}
