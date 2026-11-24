<?php

namespace App\Modules\Chat\Services;

use App\Models\Candidate;

/**
 * Pre-seeded job profiles for auto-populating candidates tool requirements.
 * When user asks "find a laboratory technician candidate" etc., we match
 * the job title to a profile and inject job_requirements automatically,
 * so the LLM doesn't need to ask the user to extract requirements.
 *
 * Design pattern: Registry — each profile is a static requirements matrix
 * that maps to the CandidatesTool's expected parameters (job_requirements
 * array of {skill, weight, priority, category, min_experience}).
 *
 * Adding a new profile = add a new entry to $profiles array + register
 * the job title variant in the resolver.
 */
class JobProfileRegistry
{
    /** @var array<array-key, array{title, title_aliases, requirements}> */
    protected static $profiles = [
        'lab_technician' => [
            'title' => 'lab_technician',
            'title_aliases' => ['کارشناس آزمایشگاه', 'laboratory technician', 'lab specialist', 'lab technician', 'آزمایشگاه', 'lab tech'],
            'requirements' => [
                [
                    'skill' => 'Laboratory equipment operation',
                    'weight' => 1.0,
                    'priority' => 'required',
                    'category' => 'technical',
                    'min_experience' => 1,
                ],
                [
                    'skill' => 'Testing procedures',
                    'weight' => 0.9,
                    'priority' => 'required',
                    'category' => 'technical',
                    'min_experience' => 1,
                ],
                [
                    'skill' => 'Quality control',
                    'weight' => 0.8,
                    'priority' => 'required',
                    'category' => 'technical',
                    'min_experience' => 1,
                ],
                [
                    'skill' => 'Laboratory information systems (LIS)',
                    'weight' => 0.5,
                    'priority' => 'nice_to_have',
                    'category' => 'technical',
                    'min_experience' => null,
                ],
                [
                    'skill' => 'Data analysis tools',
                    'weight' => 0.5,
                    'priority' => 'nice_to_have',
                    'category' => 'technical',
                    'min_experience' => null,
                ],
                [
                    'skill' => 'Attention to detail',
                    'weight' => 0.7,
                    'priority' => 'important',
                    'category' => 'cultural',
                    'min_experience' => null,
                ],
                [
                    'skill' => 'Safety awareness',
                    'weight' => 0.9,
                    'priority' => 'required',
                    'category' => 'cultural',
                    'min_experience' => null,
                ],
            ],
        ],

        'hpht_mechanical_engineer' => [
            'title' => 'hpht_mechanical_engineer',
            'title_aliases' => ['HPHT', 'مهندس مکانیک فشار بالا', 'HPHT mechanical engineer', 'high-pressure mechanical engineer'],
            'requirements' => [
                [
                    'skill' => 'Bachelor degree in Mechanical Engineering',
                    'evidence_terms' => ['مهندسی مکانیک', 'کارشناسی', 'mechanical engineering', 'bachelor'],
                    'weight' => 1.0,
                    'priority' => 'required',
                    'category' => 'education',
                    'min_experience' => null,
                ],
                [
                    'skill' => 'At least 4 years of documented hands-on HPHT, high-pressure piping, oil and gas, reactor, or high-pressure hydraulics experience',
                    'evidence_terms' => ['HPHT', 'فشار بالا', 'high pressure', 'پایپینگ', 'نفت و گاز', 'oil and gas', 'راکتور', 'reactor', 'هیدرولیک', 'hydraulics'],
                    'weight' => 1.0,
                    'priority' => 'required',
                    'category' => 'experience',
                    'min_experience' => 4,
                ],
                [
                    'skill' => 'SolidWorks or CATIA for 3D modeling, manufacturing drawings, or FEA',
                    'evidence_terms' => ['SolidWorks', 'CATIA', 'مدل‌سازی سه‌بعدی', 'FEA', 'تحلیل تنش'],
                    'weight' => 0.9,
                    'priority' => 'required',
                    'category' => 'technical',
                    'min_experience' => null,
                ],
                [
                    'skill' => 'Piping, connections, and valves rated for 500-700 bar / 10,000 psi',
                    'evidence_terms' => ['500 bar', '700 bar', '10000 psi', '۵۰۰ بار', '۷۰۰ بار', 'شیرآلات', 'اتصالات فشار بالا'],
                    'weight' => 1.0,
                    'priority' => 'required',
                    'category' => 'technical',
                    'min_experience' => null,
                ],
                [
                    'skill' => 'Resistant alloys and sealing under high temperature and pressure',
                    'evidence_terms' => ['متالورژی', 'آلیاژ مقاوم', 'آب‌بندی', 'high-temperature seal', 'high-pressure seal', 'elastomer', 'سیل'],
                    'weight' => 0.8,
                    'priority' => 'required',
                    'category' => 'technical',
                    'min_experience' => null,
                ],
                [
                    'skill' => 'Precision CNC machining, boring, honing, and dimensional quality control',
                    'evidence_terms' => ['CNC', 'ماشین‌کاری دقیق', 'بورینگ', 'هونینگ', 'کنترل ابعادی', 'dimensional inspection'],
                    'weight' => 0.8,
                    'priority' => 'required',
                    'category' => 'technical',
                    'min_experience' => null,
                ],
                [
                    'skill' => 'Hands-on field assembly and equipment testing',
                    'evidence_terms' => ['مونتاژ میدانی', 'تست میدانی', 'field assembly', 'field testing', 'equipment testing'],
                    'weight' => 0.6,
                    'priority' => 'important',
                    'category' => 'cultural',
                    'min_experience' => null,
                ],
            ],
        ],

        'mechanical_engineer' => [
            'title' => 'mechanical_engineer',
            'title_aliases' => ['مهندس مکانیک', 'مهندس مکانیکی', 'mechanical engineer', 'mécanicien'],
            'requirements' => [
                [
                    'skill' => 'SolidWorks',
                    'weight' => 1.0,
                    'priority' => 'required',
                    'category' => 'technical',
                    'min_experience' => 2,
                ],
                [
                    'skill' => 'CATIA',
                    'weight' => 0.8,
                    'priority' => 'important',
                    'category' => 'technical',
                    'min_experience' => 2,
                ],
                [
                    'skill' => 'SOLIDWORKS',
                    'weight' => 0.9,
                    'priority' => 'required',
                    'category' => 'technical',
                    'min_experience' => 2,
                ],
                [
                    'skill' => 'CNC programming',
                    'weight' => 0.7,
                    'priority' => 'important',
                    'category' => 'technical',
                    'min_experience' => 1,
                ],
                [
                    'skill' => 'Technical drawing',
                    'weight' => 0.6,
                    'priority' => 'important',
                    'category' => 'technical',
                    'min_experience' => null,
                ],
                [
                    'skill' => 'Project management',
                    'weight' => 0.5,
                    'priority' => 'nice_to_have',
                    'category' => 'cultural',
                    'min_experience' => null,
                ],
                [
                    'skill' => 'Team leadership',
                    'weight' => 0.5,
                    'priority' => 'nice_to_have',
                    'category' => 'cultural',
                    'min_experience' => null,
                ],
            ],
        ],

        'software_developer' => [
            'title' => 'software_developer',
            'title_aliases' => ['برنامه نویس', 'software developer', 'développeur'],
            'requirements' => [
                [
                    'skill' => 'Python',
                    'weight' => 1.0,
                    'priority' => 'required',
                    'category' => 'technical',
                    'min_experience' => 1,
                ],
                [
                    'skill' => 'JavaScript',
                    'weight' => 0.8,
                    'priority' => 'required',
                    'category' => 'technical',
                    'min_experience' => 1,
                ],
                [
                    'skill' => 'Database design',
                    'weight' => 0.7,
                    'priority' => 'important',
                    'category' => 'technical',
                    'min_experience' => 1,
                ],
                [
                    'skill' => 'REST API development',
                    'weight' => 0.6,
                    'priority' => 'important',
                    'category' => 'technical',
                    'min_experience' => 1,
                ],
                [
                    'skill' => 'Git version control',
                    'weight' => 0.5,
                    'priority' => 'nice_to_have',
                    'category' => 'cultural',
                    'min_experience' => null,
                ],
                [
                    'skill' => 'Agile methodology',
                    'weight' => 0.4,
                    'priority' => 'nice_to_have',
                    'category' => 'cultural',
                    'min_experience' => null,
                ],
                [
                    'skill' => 'Unit testing',
                    'weight' => 0.5,
                    'priority' => 'important',
                    'category' => 'technical',
                    'min_experience' => null,
                ],
            ],
        ],
    ];

    /**
     * Match a user-provided job title to a profile.
     *
     * @param string $userTitle Raw title from user message (e.g. "کارشناس آزمایشگاه", "lab technician")
     * @return array|false Profile data if matched, false otherwise
     */
    public static function match(string $userTitle): array|false
    {
        $userTitleLower = mb_strtolower($userTitle ?? '');

        foreach (self::$profiles as $profile) {
            // Direct title match
            if ($profile['title'] === $userTitleLower) {
                return $profile;
            }

            // Alias match (substring match for natural language)
            foreach ($profile['title_aliases'] as $alias) {
                if (mb_strpos($userTitleLower, mb_strtolower($alias)) !== false) {
                    return $profile;
                }
            }
        }

        return false;
    }

    /** Get all registered profile titles for diagnostics */
    public static function allTitles(): array
    {
        $titles = [];
        foreach (self::$profiles as $profile) {
            $titles[] = $profile['title'];
            foreach ($profile['title_aliases'] as $alias) {
                $titles[] = $alias;
            }
        }
        return $titles;
    }

    /** Get requirements array from a profile */
    public static function getRequirements(string $profileKey): array
    {
        return self::$profiles[$profileKey]['requirements'] ?? [];
    }

    /** Extract job title from user message and match to profile */
    public static function matchFromMessage(string $userMessage): array|false
    {
        // Try to match against all known aliases in the message
        $messageLower = mb_strtolower($userMessage ?? '');

        foreach (self::$profiles as $profile) {
            foreach ($profile['title_aliases'] as $alias) {
                if (mb_strpos($messageLower, mb_strtolower($alias)) !== false) {
                    return $profile;
                }
            }
        }

        return false;
    }
}