<?php

declare(strict_types=1);

namespace App\Services\AI\Screening\Rules;

class ManufacturingScreeningRule
{
    protected const PRECISION_MACHINING_KEYWORDS = [
        'cnc',
        'cnc machining',
        'cnc milling',
        'cnc turning',
        'ماژیک الکترونیکی',
        'اماشین',
        'precision machining',
        'ماشین‌کاری دقیق',
        'boring',
        'بورینگ',
        'honing',
        'هونینگ',
        'honing machine',
        'ماشین هونینگ',
        'dimensional qc',
        'کیفیت ابعادی',
        'dimensional quality control',
        'qc',
        'quality control',
        'کنترل کیفیت',
        'quality assurance',
        'پشتیبانی کیفی',
        'fabricator',
        'فابریکاتور',
        'manufacturer',
        'سازنده',
        'tolerance',
        'Tolerance',
        'ماژول',
    ];

    protected const CNC_PROCESSES = [
        'cnc',
        'milling',
        'turning',
        'drilling',
        'lathing',
        'ماژیک',
        'میل',
        'چرخش',
    ];

    public function evaluate(array $payload): array
    {
        $skills = $payload['skills'] ?? [];
        $experience = $payload['experience'] ?? [];
        $jobRequirements = $payload['job_requirements'] ?? [];

        $allText = implode(' ', array_merge(
            (array) $skills,
            array_map(fn($e) => $e['description'] ?? $e['title'] ?? '', (array) $experience)
        ));

        $text = strtolower($allText);

        $hasCNC = $this->containsAny($text, self::CNC_PROCESSES);
        $hasPrecision = $this->containsAny($text, self::PRECISION_MACHINING_KEYWORDS);

        $passed = $hasCNC && $hasPrecision;
        $score = $passed ? 1.0 : 0.3;

        return [
            'passed' => $passed,
            'score' => $score,
            'has_cnc' => $hasCNC,
            'has_precision' => $hasPrecision,
            'reason' => $passed
                ? "Candidate has CNC machining and precision QC experience"
                : ($hasCNC
                    ? "Candidate has CNC skills but needs precision QC training"
                    : "Candidate lacks CNC machining experience"),
            'criteria' => ['required_process' => 'CNC precision machining'],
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
            'category' => 'manufacturing',
            'name' => 'Mastery of precision CNC machining, boring, honing, dimensional QC',
            'weight' => 0.8,
            'min_threshold' => 'Required for production',
            'match_keywords' => ['CNC', 'بورینگ', 'هونینگ', 'کیفی‌سازی ابعادی', 'dimensional QC'],
        ];
    }
}