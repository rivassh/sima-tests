<?php

declare(strict_types=1);

namespace App\Services\AI\Screening\Rules;

class ExperienceScreeningRule
{
    protected const HPHT_INDICATORS = [
        'hpht',
        'high pressure high temperature',
        'high-pressure',
        'فشار بالا',
        'فشار',
        'pressure vessels',
        'پیپینگ',
        'piping',
        'valves',
        'شیرآلات',
        'oil and gas',
        'نفت و گاز',
        'reactor',
        'high pressure',
        'hydraulics',
        'هیدرولیک',
    ];

    protected const DESIGN_DOMAINS = [
        'design',
        'طراحی',
        'construction',
        'ساخت',
        'fabrication',
        'فابریکیشن',
        'machining',
        'ماژیک',
    ];

    public function evaluate(array $payload): array
    {
        $experienceHistory = $payload['experience'] ?? $payload['experience_history'] ?? [];
        $jobRequirements = $payload['job_requirements'] ?? [];

        $minYears = $jobRequirements['min_experience_years'] ?? $jobRequirements['min_hpht_experience'] ?? 4;

        if (empty($experienceHistory)) {
            return [
                'passed' => false,
                'score' => 0.0,
                'reason' => 'No experience history provided',
                'criteria' => ['min_experience_years' => $minYears],
            ];
        }

        $totalHphtYears = $this->calculateHphtYears($experienceHistory);
        $passed = $totalHphtYears >= $minYears;
        $score = $passed ? 1.0 : max(0.0, $totalHphtYears / $minYears);

        return [
            'passed' => $passed,
            'score' => $score,
            'reason' => $passed
                ? "Candidate has {$totalHphtYears} years of HPHT experience (minimum {$minYears})"
                : "Candidate has {$totalHphtYears} years of HPHT experience (below {$minYears} minimum)",
            'hpht_years' => $totalHphtYears,
            'criteria' => ['min_experience_years' => $minYears],
        ];
    }

    protected function calculateHphtYears(array $experience): float
    {
        $totalYears = 0.0;

        foreach ($experience as $entry) {
            $description = $entry['description'] ?? $entry['overview'] ?? $entry['details'] ?? '';
            $title = $entry['title'] ?? $entry['position'] ?? '';
            $company = $entry['company'] ?? $entry['employer'] ?? '';

            $text = strtolower((string) $description . ' ' . (string) $title . ' ' . (string) $company);

            $hasHpht = $this->containsAny($text, self::HPHT_INDICATORS);
            $hasDesignDomain = $this->containsAny($text, self::DESIGN_DOMAINS);

            if ($hasHpht || $hasDesignDomain) {
                $years = (float) ($entry['duration_years'] ?? $entry['years'] ?? $entry['duration'] ?? 0);
                if ($years > 0) {
                    $totalYears += $years;
                }
            }
        }

        return $totalYears;
    }

    protected function containsAny(string $text, array $indicators): bool
    {
        foreach ($indicators as $indicator) {
            if (stripos($text, $indicator) !== false) {
                return true;
            }
        }
        return false;
    }

    public function getCriteria(): array
    {
        return [
            'category' => 'experience',
            'name' => 'Minimum 4 years documented HPHT experience',
            'weight' => 1.0,
            'min_threshold' => '4 years',
            'match_keywords' => ['HPHT', 'high pressure', 'پایپینگ', 'شیرآلات', 'فشار بالا'],
        ];
    }
}