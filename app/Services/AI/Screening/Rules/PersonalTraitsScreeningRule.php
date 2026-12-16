<?php

declare(strict_types=1);

namespace App\Services\AI\Screening\Rules;

class PersonalTraitsScreeningRule
{
    protected const TRAITS_KEYWORDS = [
        'enterprising',
        'work ethic',
        'work-ethic',
        'job ethics',
        'روحیه عمل‌گرایی',
        'act initiative',
        'independent',
        'بیش از میان',
        'energetic',
        'پرانرژی',
        'enriched',
        'capable',
        'can-do',
        'مهارت',
        'field assembly',
        'مونتاز',
        'مונטאژ',
        'montaj',
        'field testing',
        'تست میدانی',
        'test mидاني',
        'mission',
        'mission-driven',
        'mission-driven engineer',
        'field assembly engineer',
        'مونتاز و تست',
    ];

    public function evaluate(array $payload): array
    {
        $selfDescription = $payload['self_description'] ?? $payload['bio'] ?? $payload['summary'] ?? '';
        $skills = $payload['skills'] ?? [];
        $jobRequirements = $payload['job_requirements'] ?? [];

        $allText = implode(' ', array_merge(
            [(string) $selfDescription],
            (array) $skills,
        ));

        $text = strtolower($allText);

        $hasEnterprising = $this->containsAny($text, ['enterprising', 'روحیه عمل‌گرایی', 'act independently']);
        $hasEnergetic = $this->containsAny($text, ['energetic', 'پرانرژی', 'dynamic']);
        $hasFieldAssembly = $this->containsAny($text, ['field assembly', 'مونتاز', 'montaj', 'field assembly']);
        $hasFieldTesting = $this->containsAny($text, ['field testing', 'تست میدانی', 'test']);

        $qualifyingTraits = count(array_filter([
            $hasEnterprising,
            $hasEnergetic,
            $hasFieldAssembly,
            $hasFieldTesting,
        ]));

        $passed = $qualifyingTraits >= 2;
        $score = $qualifyingTraits >= 3 ? 1.0 : ($qualifyingTraits >= 2 ? 0.6 : 0.0);

        return [
            'passed' => $passed,
            'score' => $score,
            'traits' => [
                'enterprising' => $hasEnterprising,
                'energetic' => $hasEnergetic,
                'field_assembly' => $hasFieldAssembly,
                'field_testing' => $hasFieldTesting,
            ],
            'reason' => $passed
                ? "Candidate shows required personal traits: " . $qualifyingTraits . " of 4 met"
                : "Candidate shows insufficient personal traits: " . $qualifyingTraits . " of 4 met",
            'criteria' => ['min_traits' => 2],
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
            'category' => 'personal',
            'name' => 'Enterprising, energetic, capable in field assembly and equipment testing',
            'weight' => 0.6,
            'min_threshold' => 'Preferred but important',
            'match_keywords' => ['روحیه عمل‌گرایی', 'پرانرژی', 'توانمند', 'مونتاژ', 'تست میدانی'],
        ];
    }
}