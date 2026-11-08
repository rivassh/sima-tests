<?php

declare(strict_types=1);

namespace App\Services\AI\Screening\Rules;

class EducationScreeningRule
{
    protected const DEGREE_LEVELS = [
        'دیپلم' => 1,
        'کاردانی' => 2,
        'کارشناسی' => 3,
        'کارشناسی ارشد' => 4,
        'دکترا' => 5,
        'PhD' => 5,
        'Master' => 4,
        'Bachelor' => 3,
        'Associate' => 2,
    ];

    protected const MECHANICAL_ENGINEERING_FIELDS = [
        'مهندسی مکانیک',
        'Mechanical Engineering',
        'mechanical engineering',
        'مهندسی مکانیک - طراحی',
        'مهندسی مکانیک - ساخت',
        'مهندسی مکانیک - تبدیل انرژی',
        'Mechanical Design',
        'Mechanical Production',
        'Energy Conversion',
        'Design and Production',
        'Power Systems Engineering',
        'مهندسی لیزر',
    ];

    public function evaluate(array $payload): array
    {
        $educationHistory = $payload['education_history'] ?? [];
        $jobRequirements = $payload['job_requirements'] ?? [];

        $minDegree = $jobRequirements['min_degree'] ?? 'bachelors';
        $requiredField = $jobRequirements['required_field'] ?? null;

        if (empty($educationHistory)) {
            return [
                'passed' => false,
                'score' => 0.0,
                'reason' => 'No education history provided',
                'criteria' => ['min_degree' => $minDegree, 'required_field' => $requiredField],
            ];
        }

        $topEducation = $this->findHighestEducation($educationHistory);

        if (!$topEducation) {
            return [
                'passed' => false,
                'score' => 0.0,
                'reason' => 'Unable to parse education history',
            ];
        }

        $passesDegreeCheck = $this->passesDegreeRequirement($topEducation['degree'], $minDegree);
        $passesFieldCheck = $requiredField ? $this->passesFieldRequirement($topEducation['field_of_study'], $requiredField) : true;

        $passed = $passesDegreeCheck && $passesFieldCheck;
        $score = $passed ? $this->calculateScore($topEducation) : 0.0;

        return [
            'passed' => $passed,
            'score' => $score,
            'reason' => $passed
                ? "Candidate has {$topEducation['degree']} in {$topEducation['field_of_study']} - meets requirements"
                : "Candidate's {$topEducation['degree']} in {$topEducation['field_of_study']} does not meet {$minDegree} requirement or field requirement",
            'education' => $topEducation,
        ];
    }

    protected function findHighestEducation(array $history): ?array
    {
        $highestLevel = 0;
        $highestRecord = null;

        foreach ($history as $entry) {
            $degree = $entry['degree'] ?? '';
            $level = self::DEGREE_LEVELS[$degree] ?? 0;

            if ($level > $highestLevel) {
                $highestLevel = $level;
                $highestRecord = $entry;
            }
        }

        if ($highestRecord) {
            return [
                'degree' => $highestRecord['degree'] ?? '',
                'field_of_study' => $highestRecord['field_of_study'] ?? '',
                'institution' => $highestRecord['institution'] ?? '',
            ];
        }

        return null;
    }

    protected function passesDegreeRequirement(string $degree, string $minDegree): bool
    {
        $actualLevel = self::DEGREE_LEVELS[$degree] ?? 0;
        $requiredLevel = self::DEGREE_LEVELS[$minDegree] ?? 3;

        return $actualLevel >= $requiredLevel;
    }

    protected function passesFieldRequirement(string $field, string $requiredField): bool
    {
        $field = mb_strtolower($field);
        $requiredField = mb_strtolower($requiredField);

        foreach (self::MECHANICAL_ENGINEERING_FIELDS as $allowedField) {
            if (mb_strpos($field, mb_strtolower($allowedField)) !== false) {
                return true;
            }
        }

        return false;
    }

    protected function calculateScore(array $education): float
    {
        $degree = $education['degree'] ?? '';
        $degreeLevel = self::DEGREE_LEVELS[$degree] ?? 0;

        $baseScore = ($degreeLevel / 3.0) * 0.8;

        return max(0.5, min(1.0, $baseScore));
    }
}