<?php

namespace App\Enums;

/**
 * Bands of the security score. The limits follow the severity penalties: a single confirmed medium
 * finding still scores Good, a single high finding at most Fair and a single critical one at most Poor.
 */
enum ScoreGrade: string
{
    case Excellent = 'excellent';
    case Good = 'good';
    case Fair = 'fair';
    case Poor = 'poor';
    case Bad = 'bad';

    public static function fromScore(int $score): self
    {
        foreach (self::cases() as $grade) {
            if ($score >= $grade->minimum()) {
                return $grade;
            }
        }

        return self::Bad;
    }

    public function minimum(): int
    {
        return match ($this) {
            self::Excellent => 95,
            self::Good => 85,
            self::Fair => 61,
            self::Poor => 31,
            self::Bad => 0,
        };
    }

    public function maximum(): int
    {
        return match ($this) {
            self::Excellent => 100,
            self::Good => 94,
            self::Fair => 84,
            self::Poor => 60,
            self::Bad => 30,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Excellent => 'Sangat baik',
            self::Good => 'Baik',
            self::Fair => 'Perlu perbaikan',
            self::Poor => 'Buruk',
            self::Bad => 'Sangat buruk',
        };
    }

    public function advice(): string
    {
        return match ($this) {
            self::Excellent => 'Hampir tidak ada masalah yang terlihat.',
            self::Good => 'Ada sedikit hal yang perlu dibenahi.',
            self::Fair => 'Ada celah yang perlu dijadwalkan perbaikannya.',
            self::Poor => 'Ada masalah serius. Dahulukan perbaikannya.',
            self::Bad => 'Risiko sangat tinggi. Tangani secepatnya.',
        };
    }
}
