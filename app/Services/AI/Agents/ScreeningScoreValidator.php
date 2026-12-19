<?php

declare(strict_types=1);

namespace App\Services\AI\Agents;

/**
 * Screening score validation (task-wbs-022).
 *
 * LLM-produced assessments must be numeric scores in [0,1]; overall is
 * derived as the mean of technical/cultural when absent or inconsistent.
 */
final class ScreeningScoreValidator
{
    /**
     * @param  array<string,mixed>  $assessment
     * @return array<int,string>
     */
    public static function validate(array $assessment): array
    {
        $errors = [];
        foreach (['technical_score', 'cultural_score'] as $key) {
            $value = $assessment[$key] ?? null;
            if (! is_numeric($value) || (float) $value < 0.0 || (float) $value > 1.0) {
                $errors[] = "$key must be a number between 0 and 1";
            }
        }
        $overall = $assessment['overall_score'] ?? null;
        if ($overall !== null && (! is_numeric($overall) || (float) $overall < 0.0 || (float) $overall > 1.0)) {
            $errors[] = 'overall_score must be a number between 0 and 1';
        }
        if (isset($assessment['shortlisted']) && ! is_bool($assessment['shortlisted'])) {
            $errors[] = 'shortlisted must be a boolean';
        }

        return $errors;
    }

    /**
     * Normalize an LLM assessment into persistable values.
     *
     * @param  array<string,mixed>  $assessment
     * @return array{technical_score:float,cultural_score:float,overall_score:float,shortlisted:bool,reasoning:array}
     */
    public static function sanitize(array $assessment): array
    {
        $technical = self::clamp($assessment['technical_score'] ?? 0);
        $cultural = self::clamp($assessment['cultural_score'] ?? 0);
        $overallRaw = $assessment['overall_score'] ?? null;
        $overall = is_numeric($overallRaw) ? self::clamp($overallRaw) : round(($technical + $cultural) / 2, 4);

        $reasoning = $assessment['reasoning'] ?? $assessment['justification'] ?? [];
        if (is_string($reasoning)) {
            $reasoning = ['summary' => $reasoning];
        }

        return [
            'technical_score' => $technical,
            'cultural_score' => $cultural,
            'overall_score' => $overall,
            'shortlisted' => (bool) ($assessment['shortlisted'] ?? false),
            'reasoning' => is_array($reasoning) ? $reasoning : [],
        ];
    }

    private static function clamp(mixed $value): float
    {
        if (! is_numeric($value)) {
            return 0.0;
        }

        return max(0.0, min(1.0, (float) $value));
    }
}
