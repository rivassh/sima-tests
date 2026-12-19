<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\AI\Agents\ScreeningScoreValidator;
use PHPUnit\Framework\TestCase;

class ScreeningScoreValidatorTest extends TestCase
{
    public function test_valid_assessment_passes(): void
    {
        $this->assertSame([], ScreeningScoreValidator::validate([
            'technical_score' => 0.8, 'cultural_score' => 0.6, 'overall_score' => 0.7, 'shortlisted' => true,
        ]));
    }

    public function test_out_of_range_scores_fail_validation(): void
    {
        $errors = ScreeningScoreValidator::validate([
            'technical_score' => 1.4, 'cultural_score' => -0.2,
        ]);
        $this->assertCount(2, $errors);
    }

    public function test_sanitize_clamps_and_derives_overall(): void
    {
        $clean = ScreeningScoreValidator::sanitize([
            'technical_score' => 1.4, 'cultural_score' => 0.5, 'reasoning' => 'strong php',
        ]);
        $this->assertSame(1.0, $clean['technical_score']);
        $this->assertSame(0.75, $clean['overall_score']);
        $this->assertSame(['summary' => 'strong php'], $clean['reasoning']);
        $this->assertFalse($clean['shortlisted']);
    }

    public function test_sanitize_keeps_valid_overall(): void
    {
        $clean = ScreeningScoreValidator::sanitize([
            'technical_score' => 0.8, 'cultural_score' => 0.4, 'overall_score' => 0.9, 'shortlisted' => true,
        ]);
        $this->assertSame(0.9, $clean['overall_score']);
        $this->assertTrue($clean['shortlisted']);
    }
}
