<?php

declare(strict_types=1);

namespace App\Services\AI\Screening\Rules;

class DesignSoftwareScreeningRule
{
    protected const SOLIDWORKS_KEYWORDS = [
        'solidworks',
        'سولیدویرکس',
        'solid works',
        'catia',
        'کاتیای',
        '3d modeling',
        '3d modélisation',
        'design software',
    ];

    protected const CAD_TOOLS = [
        'solidworks',
        'catia',
        'autocad',
        'یAutoCAD',
        'autocad 2d',
        'autocad 3d',
    ];

    public function evaluate(array $payload): array
    {
        $skills = $payload['skills'] ?? $payload['normalized_skills'] ?? [];
        $jobRequirements = $payload['job_requirements'] ?? [];

        $requiredSoftware = $jobRequirements['required_software'] ?? ['SolidWorks', 'CATIA'];

        $foundRequired = array_intersect($requiredSoftware, (array) $skills);
        $missing = array_diff($requiredSoftware, (array) $skills);

        $passes = !empty($foundRequired);
        $score = $passes ? 1.0 : 0.3;

        return [
            'passed' => $passes,
            'score' => $score,
            'found' => $foundRequired,
            'missing' => $missing,
            'reason' => $passes
                ? "Candidate has required design software: " . implode(', ', $foundRequired)
                : "Candidate missing required design software: " . implode(', ', $missing),
        ];
    }

    public function getCriteria(): array
    {
        return [
            'category' => 'technical',
            'name' => 'Mastery of SolidWorks or CATIA',
            'weight' => 0.9,
            'min_threshold' => 'Required for production',
            'match_keywords' => ['SolidWorks', 'CATIA'],
        ];
    }
}