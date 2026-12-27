<?php

namespace App\Enums;

enum FindingStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case AcceptedRisk = 'accepted_risk';
    case Fixed = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::InProgress => 'In Progress',
            self::AcceptedRisk => 'Accepted Risk',
            self::Fixed => 'Fixed (Verified)',
        };
    }

    /**
     * Statuses an operator may set by hand. "Fixed" requires a verified re-test.
     *
     * @return list<self>
     */
    public static function manual(): array
    {
        return [self::Open, self::InProgress, self::AcceptedRisk];
    }
}
