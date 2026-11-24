<?php

declare(strict_types=1);

namespace App\Services\AI\Screening\Rules;

class PressureSystemsScreeningRule
{
    protected const PIPING_KEYWORDS = [
        'piping',
        'پایپینگ',
        'pipe',
        'لوله',
        'piping design',
        'piping systems',
        'piping engineer',
    ];

    protected const VALVE_KEYWORDS = [
        'valve',
        'شیرآلات',
        'valves',
        'شیر',
        'pressure valve',
        'safety valve',
        'control valve',
    ];

    protected const HIGH_PRESSURE_INDICATORS = [
        '500 bar',
        '700 bar',
        '10000 psi',
        'high pressure',
        'فشار بالا',
        'hpht',
        'high-pressure',
        'pressure systems',
    ];

    public function evaluate(array $payload): array
    {
        $skills = $payload['skills'] ?? [];
        $specializations = $payload['specializations'] ?? [];
        $experience = $payload['experience'] ?? [];
        $jobRequirements = $payload['job_requirements'] ?? [];

        $requiredPressure = $jobRequirements['required_pressure'] ?? '500-700 bar';
        $requiredKeywords = array_merge(
            self::PIPING_KEYWORDS,
            self::VALVE_KEYWORDS,
            self::HIGH_PRESSURE_INDICATORS
        );

        $allText = implode(' ', array_merge(
            (array) $skills,
            (array) $specializations,
            array_map(fn($e) => $e['description'] ?? '', (array) $experience)
        ));

        $text = strtolower($allText);

        $hasPiping = $this->containsAny($text, self::PIPING_KEYWORDS);
        $hasValves = $this->containsAny($text, self::VALVE_KEYWORDS);
        $hasHighPressure = $this->containsAny($text, self::HIGH_PRESSURE_INDICATORS);

        $passed = $hasPiping && $hasValves && $hasHighPressure;
        $partial = ($hasPiping || $hasValves) && !$hasHighPressure;

        $score = $passed ? 1.0 : ($partial ? 0.4 : 0.0);

        return [
            'passed' => $passed,
            'score' => $score,
            'has_piping' => $hasPiping,
            'has_valves' => $hasValves,
            'has_high_pressure' => $hasHighPressure,
            'reason' => $passed
                ? "Candidate has piping, valves, and HPHT pressure systems experience"
                : ($partial
                    ? "Candidate has piping/valve skills but no HPHT pressure systems experience"
                    : "Candidate lacks piping, valves, or HPHT pressure systems experience"),
            'criteria' => ['required_pressure' => $requiredPressure],
        ];
    }

    protected function containsAny(string $text, array $indicators): bool
    {
        foreach ($indicators as $indicator) {
            if (stripos($text, strtolower($indicator)) !== false) {
                return true;
            }
        }
        return false;
    }

    public function getCriteria(): array
    {
        return [
            'category' => 'technical',
            'name' => 'Mastery of HPHT piping, connections, valves (500-700 bar / 10000 psi)',
            'weight' => 1.0,
            'min_threshold' => 'Required for production',
            'match_keywords' => ['piping', 'پایپینگ', 'valves', 'شیرآلات', '500 bar', '700 bar', 'HPHT'],
        ];
    }
}