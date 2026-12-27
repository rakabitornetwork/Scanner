<?php

namespace App\Enums;

enum Severity: string
{
    case Critical = 'critical';
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';
    case Info = 'info';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function baseScore(): float
    {
        return match ($this) {
            self::Critical => 9.5,
            self::High => 8.0,
            self::Medium => 5.5,
            self::Low => 3.0,
            self::Info => 0.0,
        };
    }

    /**
     * Points deducted from the security score by the first finding of a rule.
     */
    public function penalty(): int
    {
        return match ($this) {
            self::Critical => 40,
            self::High => 20,
            self::Medium => 8,
            self::Low => 3,
            self::Info => 0,
        };
    }
}
