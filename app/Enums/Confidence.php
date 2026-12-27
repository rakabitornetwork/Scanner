<?php

namespace App\Enums;

enum Confidence: string
{
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function weight(): float
    {
        return match ($this) {
            self::High => 1.0,
            self::Medium => 0.8,
            self::Low => 0.6,
        };
    }
}
