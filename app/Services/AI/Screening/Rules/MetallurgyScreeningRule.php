<?php

declare(strict_types=1);

namespace App\Services\AI\Screening\Rules;

class MetallurgyScreeningRule
{
    protected const METALLURGY_KEYWORDS = [
        'metallurgy',
        'متالورژی',
        'metallurgical',
        'آلیاژ',
        'alloy',
        'sealing',
        'آب‌بندی',
        'seal',
        'silicone',
        'سیلیکون',
        'elastomer',
        'لاستomers',
        'polymer',
        'پلیمر',
        'gasket',
        'سیل',
        'elastomeric',
        'پلیمری',
        'high temperature',
        'دمای بالا',
        'high temp',
        'hot temperature',
        'polymer fluids',
        'اطلائل پلیمری',
        'spring seals',
        'سیل‌های Springs',
    ];

    protected const SEAL_TYPES = [
        'seal',
        'sealing',
        'spring seal',
        'سیل اش',
        'lip seal',
        'سیل شیری',
        'O-ring',
        'آرمانگ',
        'metal seal',
        'سیل فلزی',
        'سیل',
        'sealing under',
    ];

    public function evaluate(array $payload): array
    {
        $skills = $payload['skills'] ?? [];
        $rawProfile = $payload['raw_profile'] ?? $payload['raw_text'] ?? '';
        $jobRequirements = $payload['job_requirements'] ?? [];

        $allText = implode(' ', array_merge(
            (array) $skills,
            is_string($rawProfile) ? [(string) $rawProfile] : [],
        ));

        $text = strtolower($allText);

        $hasMetallurgy = $this->containsAny($text, self::METALLURGY_KEYWORDS);
        $hasSealing = $this->containsAny($text, self::SEAL_TYPES);

        $passed = $hasMetallurgy && $hasSealing;
        $score = $passed ? 1.0 : 0.3;

        return [
            'passed' => $passed,
            'score' => $score,
            'has_metallurgy' => $hasMetallurgy,
            'has_sealing' => $hasSealing,
            'reason' => $passed
                ? "Candidate has metallurgy and sealing knowledge for high temp/pressure"
                : ($hasMetallurgy
                    ? "Candidate has metallurgy knowledge but limited sealing experience"
                    : ($hasSealing
                        ? "Candidate has sealing knowledge but limited metallurgy experience"
                        : "Candidate lacks metallurgy and sealing knowledge")),
            'criteria' => ['required_pressure' => 'high temp/pressure'],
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
            'name' => 'Knowledge of resistant materials, metallurgy, sealing under high temp/pressure',
            'weight' => 0.8,
            'min_threshold' => 'Required for production',
            'match_keywords' => ['متالورژی', 'آب-binding', 'سیل', 'polymers', 'elastomer', 'HPHT'],
        ];
    }
}