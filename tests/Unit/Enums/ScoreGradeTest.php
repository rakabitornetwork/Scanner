<?php

namespace Tests\Unit\Enums;

use App\Enums\ScoreGrade;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class ScoreGradeTest extends TestCase
{
    #[TestWith([100, ScoreGrade::Excellent])]
    #[TestWith([95, ScoreGrade::Excellent])]
    #[TestWith([94, ScoreGrade::Good])]
    #[TestWith([85, ScoreGrade::Good])]
    #[TestWith([84, ScoreGrade::Fair])]
    #[TestWith([61, ScoreGrade::Fair])]
    #[TestWith([60, ScoreGrade::Poor])]
    #[TestWith([31, ScoreGrade::Poor])]
    #[TestWith([30, ScoreGrade::Bad])]
    #[TestWith([0, ScoreGrade::Bad])]
    public function test_score_falls_into_the_expected_band(int $score, ScoreGrade $expected): void
    {
        $this->assertSame($expected, ScoreGrade::fromScore($score));
        $this->assertGreaterThanOrEqual($expected->minimum(), $score);
        $this->assertLessThanOrEqual($expected->maximum(), $score);
    }
}
