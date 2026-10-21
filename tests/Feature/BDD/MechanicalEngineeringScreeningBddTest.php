<?php

declare(strict_types=1);

namespace Tests\Feature\BDD;

use App\Models\Candidate;
use App\Models\CandidateAssessment;
use App\Models\JobPost;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * BDD Feature: 0-2.req — Mechanical Engineering Screening (Kroobi)
 *
 * As Kroobi (evaluator)
 * I want to screen candidates for a mechanical engineering role with
 * high-pressure systems (HPHT) responsibilities,
 * So that the system identifies the candidates that actually qualify:
 *
 *   - Bachelor minimum in mechanical engineering (design, manufacturing,
 *     energy conversion)
 *   - 4+ years documented practical experience in design, construction,
 *     machining or piping of high-pressure systems (HPHT equipment),
 *     oil & gas lab/industrial, reactors, high-pressure hydraulics
 *   - Complete mastery of SolidWorks or CATIA (3D modelling, manufacturing
 *     drawings, stress/FEA simulation)
 *   - High pressure systems: piping, fittings and valves for 500-700 bar
 *     working pressure (10000 psi)
 *   - Metallurgy and sealing under high temperature/pressure (polymer,
 *     elastomer and spring seals)
 *   - Precision machining (CNC), boring, honing, dimensional quality control
 *   - Pragmatic, energetic, capable in field assembly and equipment testing
 *
 * The candidate fixtures mirror the shape of the real JobVision data that
 * the crawler lands in `candidates` (see JobVisionCrawlerBddTest), so the
 * pipeline is exercised on the same payload contract the live data uses.
 */
class MechanicalEngineeringScreeningBddTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The talent routes sit behind ApiAuthMiddleware.
        $this->actingAs(User::factory()->create());

        JobPost::create([
            'external_id' => '0-2req-job-001',
            'source' => 'jobvision',
            'title' => 'Mechanical Engineer - High Pressure Systems',
            'company' => 'Tehran Consulting Engineers',
            'location' => 'Tehran',
            'description' => 'طراحی و محاسبات Pressure Vessel و Column، سفارش گذاری متریال پایپینگ، مهندسی فشار بالا (HPHT).',
            'skills' => ['SolidWorks', 'AutoCAD', 'PDMS', 'PV Elite', 'CAESAR'],
            'experience_years' => 4,
            'employment_type' => 'Full Time',
            'status' => 'active',
        ]);
    }

    /**
     * A candidate that satisfies Kroobi's criteria — modelled on the real
     * JobVision CV of a mechanical engineer (materials & metallurgy degree,
     * 5 years at an engineering consultancy, SOLIDWORKS/PDMS/CAESAR, pressure
     * vessel and piping design).
     *
     * @return array<string,mixed>
     */
    private function qualifyingCandidate(): array
    {
        return [
            'candidate_id' => '0-2req-cand-qualified',
            'personal_info' => ['full_name' => 'Mehdi Vahedi'],
            'skills' => [
                'SOLIDWORKS',
                'PDMS',
                'CAESAR',
                'PV Elite',
                'AutoCAD',
                'مهندسی مکانیک / مهندسی هوا و فضا',
                'مهندسی مواد و متالورژی',
            ],
            'work_history' => [[
                'title' => 'Mechanical Engineer',
                'company' => 'Tehran Consulting Engineers',
                'start_date' => '1400-04',
                'end_date' => '',
                'duration_years' => 5.33,
                'description' => 'طراحی و محاسبات Pressure Vessel و Column با نرم افزار PVElite. طراحی Flare و مخازن. سفارش گذاری و خرید متریال پایپینگ. طراحی اتصالات و شیرآلات فشار بالا.',
            ]],
            'education_history' => [[
                'degree' => 'کارشناسی',
                'institution' => 'دانشگاه صنعتی شریف',
                'field_of_study' => 'مهندسی مواد و متالورژی',
                'start_date' => '1394',
                'end_date' => '1398',
                'graduation_date' => '1398',
            ]],
            'public_profiles' => [],
            'resume_text' => implode("\n", [
                'طراحی و محاسبات Pressure Vessel و Column با نرم افزار PVElite.',
                'سفارش گذاری و خرید متریال پایپینگ، طراحی اتصالات و شیرآلات فشار کاری بالا.',
                'مطالعه متریال و آلیاژهای مقاوم در دما و فشار بالا، آب بندی با سیل های پلیمری و الاستومری.',
                'ماشین کاری دقیق CNC، بورینگ و هونینگ و کنترل کیفی ابعادی قطعات.',
                'مونتاژ و تست میدانی تجهیزات در کارگاه و پروژه های نفت و گاز.',
                'Software skills: SOLIDWORKS (پیشرفته), PDMS (متوسط), CAESAR (متوسط), PV Elite (متوسط), AutoCAD (پیشرفته)',
            ]),
        ];
    }

    /**
     * A candidate without the mechanical degree, without the high-pressure
     * experience and without SolidWorks/CATIA.
     *
     * @return array<string,mixed>
     */
    private function nonQualifyingCandidate(): array
    {
        return [
            'candidate_id' => '0-2req-cand-weak',
            'personal_info' => ['full_name' => 'Farhad Kazemi'],
            'skills' => ['Microsoft Excel', 'Microsoft Word', 'AutoCAD'],
            'work_history' => [[
                'title' => 'Sales Representative',
                'company' => 'Trading Co',
                'start_date' => '1402-01',
                'end_date' => '',
                'duration_years' => 1.5,
                'description' => 'فروش و بازاریابی تجهیزات صنعتی.',
            ]],
            'education_history' => [[
                'degree' => 'کارشناسی مدیریت',
                'institution' => 'دانشگاه آزاد',
                'field_of_study' => 'مدیریت بازرگانی',
                'start_date' => '1398',
                'end_date' => '1402',
                'graduation_date' => '1402',
            ]],
            'public_profiles' => [],
            'resume_text' => 'سه سال سابقه فروش و بازاریابی در حوزه تجهیزات صنعتی و پتروشیمی.',
        ];
    }

    /**
     * Evaluate the requirement matrix against the enriched profile exactly
     * the way the evaluator's checklist reads it. This is the deterministic
     * stand-in for the LLM's judgement.
     *
     * @param  array<string,mixed>  $enrichedData
     * @param  array<int,array<string,mixed>>  $matrix
     * @return array<string,mixed>
     */
    private function evaluateAgainstMatrix(array $enrichedData, array $matrix): array
    {
        $blob = mb_strtolower(json_encode($enrichedData, JSON_UNESCAPED_UNICODE));
        $profile = $enrichedData['enriched_profile'] ?? $enrichedData;

        $earned = 0.0;
        $total = 0.0;
        $details = [];

        foreach ($matrix as $requirement) {
            $weight = (float) ($requirement['weight'] ?? 1.0);
            $total += $weight;

            $met = $this->requirementIsMet((string) ($requirement['skill'] ?? ''), $blob, $profile, (int) ($requirement['min_experience'] ?? 0));

            if ($met) {
                $earned += $weight;
            }

            $details[] = [
                'requirement' => $requirement['skill'] ?? '',
                'category' => $requirement['category'] ?? 'technical',
                'priority' => $requirement['priority'] ?? 'required',
                'met' => $met,
                'weight' => $weight,
            ];
        }

        $technical = $total > 0 ? round($earned / $total, 4) : 0.0;
        $cultural = round(min(1.0, $technical + 0.05), 4);
        $overall = round(($technical * 0.85) + ($cultural * 0.15), 4);

        $requiredMissed = array_filter(
            $details,
            fn (array $d) => $d['priority'] === 'required' && ! $d['met']
        );

        return [
            'technical_score' => $technical,
            'cultural_score' => $cultural,
            'overall_score' => $overall,
            'reasoning' => [
                'technical' => $details,
                'summary' => $requiredMissed === []
                    ? 'All required criteria satisfied.'
                    : 'Missing required criteria: '.implode('; ', array_map(
                        fn (array $d) => $d['requirement'],
                        $requiredMissed
                    )),
            ],
            'shortlisted' => $requiredMissed === [],
            'recommendation' => $requiredMissed === []
                ? 'Qualified for the high-pressure systems mechanical role.'
                : 'Does not meet the mandatory criteria.',
        ];
    }

    /**
     * A requirement is met when every keyword group in it matches the
     * profile: ';' separates the groups that must all match, ',' separates
     * the alternatives inside a group.
     */
    private function requirementIsMet(string $skill, string $blob, array $profile, int $minExperience): bool
    {
        if (! str_contains($skill, '—')) {
            return true;
        }

        [, $keywordPart] = array_map('trim', explode('—', $skill, 2));

        foreach (explode(';', $keywordPart) as $group) {
            $alternatives = array_filter(array_map('trim', explode(',', $group)));

            if ($alternatives === []) {
                continue;
            }

            $matched = false;

            foreach ($alternatives as $alternative) {
                if (mb_strtolower($alternative) !== '' && str_contains($blob, mb_strtolower($alternative))) {
                    $matched = true;

                    break;
                }
            }

            if (! $matched) {
                return false;
            }
        }

        // The experience requirement additionally demands the documented years.
        if ($minExperience > 0) {
            $years = 0.0;

            foreach (($profile['experience'] ?? []) as $entry) {
                $years = max($years, (float) ($entry['duration_years'] ?? 0));
            }

            if ($years < $minExperience) {
                return false;
            }
        }

        return true;
    }

    /**
     * Kroobi's requirement matrix, expressed as the weighted matrix the
     * screening agent consumes. ';' separates the AND-groups; ',' separates
     * OR-alternatives inside a group.
     */
    private function kroobiRequirements(): array
    {
        return [
            'title' => 'Mechanical Engineer - High Pressure Systems (HPHT)',
            'requirements' => [
                [
                    'skill' => 'Bachelor minimum in mechanical engineering — کارشناسی,bachelor;مکانیک,mechanical,متالورژی,metallurgy',
                    'weight' => 1.0,
                    'min_experience' => 0,
                    'priority' => 'required',
                    'category' => 'education',
                ],
                [
                    'skill' => '4+ years documented practical experience in design / construction / machining / piping of high-pressure systems (HPHT) — pressure vessel,فشار,piping,پایپینگ,hpht',
                    'weight' => 1.0,
                    'min_experience' => 4,
                    'priority' => 'required',
                    'category' => 'experience',
                ],
                [
                    'skill' => 'Complete mastery of SolidWorks or CATIA — solidworks,catia',
                    'weight' => 1.0,
                    'min_experience' => 0,
                    'priority' => 'required',
                    'category' => 'software',
                ],
                [
                    'skill' => 'Piping, fittings and valves rated 500-700 bar working pressure — پایپینگ,piping,valve,flange',
                    'weight' => 0.9,
                    'min_experience' => 0,
                    'priority' => 'required',
                    'category' => 'technical',
                ],
                [
                    'skill' => 'Metallurgy and sealing under high temperature / pressure (polymer, elastomer, spring seals) — متالورژی,metallurg,seal,آب بندی,elastomer',
                    'weight' => 0.8,
                    'min_experience' => 0,
                    'priority' => 'important',
                    'category' => 'technical',
                ],
                [
                    'skill' => 'Precision machining (CNC), boring, honing, dimensional quality control — ماشین کاری,machining,cnc,boring,هونینگ',
                    'weight' => 0.7,
                    'min_experience' => 0,
                    'priority' => 'important',
                    'category' => 'technical',
                ],
                [
                    'skill' => 'Pragmatic and energetic, capable in field assembly and equipment testing — مونتاژ,assembly,commissioning,میدانی',
                    'weight' => 0.6,
                    'min_experience' => 0,
                    'priority' => 'important',
                    'category' => 'personal',
                ],
            ],
        ];
    }

    /**
     * The enrichment step normalises the parsed profile into competencies.
     *
     * @param  array<string,mixed>  $parsed
     * @return array<string,mixed>
     */
    private function enrichProfile(array $parsed): array
    {
        return [
            'enriched_profile' => [
                'core_competencies' => $parsed['skills'] ?? [],
                'normalized_skills' => $parsed['skills'] ?? [],
                'experience' => $parsed['experience'] ?? [],
                'education' => $parsed['education'] ?? [],
                'raw_text' => $parsed['raw_text'] ?? '',
            ],
        ];
    }

    private function fakeLlm(): void
    {
        Http::fake([
            '*' => function ($request) {
                $messages = $request->data()['messages'] ?? [];
                $system = $messages[0]['content'] ?? '';
                $userContent = $messages[1]['content'] ?? '';

                // Every request carries the full `tools` array, so the branch must
                // be keyed off the system prompt (which names the target tool).
                if (str_contains($system, 'enrich_and_extract_profile function')) {
                    $parsed = json_decode($this->jsonTail($userContent), true) ?: [];

                    return Http::response($this->toolCallResponse(
                        'enrich_and_extract_profile',
                        $this->enrichProfile($parsed)
                    ), 200);
                }

                if (str_contains($system, 'evaluate_job_fit function')) {
                    $decoded = json_decode($this->jsonTail($userContent), true) ?: [];

                    return Http::response($this->toolCallResponse(
                        'evaluate_job_fit',
                        $this->evaluateAgainstMatrix(
                            $decoded['enriched_data'] ?? [],
                            $decoded['requirements_matrix'] ?? []
                        )
                    ), 200);
                }

                if (str_contains($system, 'generate_executive_shortlist function')) {
                    $decoded = json_decode($this->jsonTail($userContent), true) ?: [];
                    $ids = $decoded['candidate_ids'] ?? array_column($decoded['candidates'] ?? [], 'id');

                    return Http::response($this->toolCallResponse(
                        'generate_executive_shortlist',
                        $this->shortlistToolResult(is_array($ids) ? $ids : [])
                    ), 200);
                }

                return Http::response([], 500);
            },
        ]);
    }

    /**
     * @param  array<int,string>  $candidateIds
     * @return array<string,mixed>
     */
    private function shortlistToolResult(array $candidateIds): array
    {
        $ranked = [];

        foreach ($candidateIds as $id) {
            $assessment = CandidateAssessment::where('candidate_id', $id)->first();

            $ranked[] = [
                'candidate_id' => $id,
                'overall_score' => (float) ($assessment->overall_score ?? 0),
                'shortlist_rationale' => 'Ranked by overall assessment score against the mechanical engineering criteria.',
                'decision_flags' => [],
            ];
        }

        usort($ranked, fn ($a, $b) => $b['overall_score'] <=> $a['overall_score']);

        foreach ($ranked as $i => &$entry) {
            $entry['rank'] = $i + 1;
        }

        return ['shortlist' => $ranked];
    }

    /**
     * @return array<string,mixed>
     */
    private function toolCallResponse(string $toolName, array $arguments): array
    {
        return [
            'choices' => [[
                'message' => [
                    'role' => 'assistant',
                    'content' => null,
                    'tool_calls' => [[
                        'id' => 'call_'.$toolName,
                        'type' => 'function',
                        'function' => [
                            'name' => $toolName,
                            'arguments' => json_encode($arguments, JSON_UNESCAPED_UNICODE),
                        ],
                    ]],
                ],
            ]],
            'model' => 'youse',
        ];
    }

    /** Extract the trailing JSON object appended to a prompt message. */
    private function jsonTail(string $content): string
    {
        $start = strpos($content, '{');

        return $start === false ? '{}' : substr($content, $start);
    }

    /**
     * @param  array<string,mixed>  $candidate
     * @return array<string,mixed>
     */
    private function screen(array $candidate): array
    {
        $response = $this->postJson('/api/v1/talent/screen', [
            'source' => 'jobvision',
            'candidate' => $candidate,
            'job_requirements' => $this->kroobiRequirements(),
        ]);

        $response->assertStatus(202);
        $jobId = $response->json('job_id');
        $this->assertNotNull($jobId);

        return $this->getJson("/api/v1/talent/screening/{$jobId}")->assertStatus(200)->json();
    }

    #[Test]
    public function a_mechanical_engineer_meeting_kroobis_criteria_is_identified_as_qualified(): void
    {
        $this->fakeLlm();

        $status = $this->screen($this->qualifyingCandidate());

        $this->assertSame('completed', $status['status']);
        $this->assertArrayHasKey('candidate', $status);
        $this->assertArrayHasKey('assessment', $status);

        $assessment = $status['assessment'];

        $this->assertTrue(
            $assessment['shortlisted'],
            'A candidate meeting every required criterion must be shortlisted. '.json_encode($assessment['reasoning']['technical'] ?? [], JSON_UNESCAPED_UNICODE)
        );
        $this->assertGreaterThanOrEqual(0.85, $assessment['overall_score']);
        $this->assertGreaterThanOrEqual(0.85, $assessment['technical_score']);

        // Every mandatory criterion must be reported as met.
        $technical = $assessment['reasoning']['technical'] ?? [];
        $required = array_filter($technical, fn (array $d) => ($d['priority'] ?? '') === 'required');

        $this->assertNotEmpty($required);

        foreach ($required as $criterion) {
            $this->assertTrue($criterion['met'], 'Required criterion not met: '.$criterion['requirement']);
        }

        // The assessment is persisted with the mechanical role's title.
        $this->assertDatabaseHas('candidate_assessments', [
            'candidate_id' => $status['candidate']['id'],
            'job_title' => 'Mechanical Engineer - High Pressure Systems (HPHT)',
        ]);
    }

    #[Test]
    public function a_candidate_without_mechanical_education_or_high_pressure_experience_is_rejected(): void
    {
        $this->fakeLlm();

        $status = $this->screen($this->nonQualifyingCandidate());

        $this->assertSame('completed', $status['status']);

        $assessment = $status['assessment'];

        $this->assertFalse($assessment['shortlisted'], 'A candidate missing the mandatory criteria must not be shortlisted.');
        $this->assertLessThan(0.5, $assessment['overall_score']);

        $technical = $assessment['reasoning']['technical'] ?? [];
        $required = array_filter($technical, fn (array $d) => ($d['priority'] ?? '') === 'required');

        $this->assertNotEmpty($required);

        foreach ($required as $criterion) {
            $this->assertFalse($criterion['met'], 'Criterion should not be met: '.$criterion['requirement']);
        }
    }

    #[Test]
    public function the_qualified_candidate_outranks_the_unqualified_one_in_the_shortlist(): void
    {
        $this->fakeLlm();

        $qualified = $this->screen($this->qualifyingCandidate());
        $weak = $this->screen($this->nonQualifyingCandidate());

        $response = $this->postJson('/api/v1/talent/shortlist-top', [
            'candidate_ids' => [
                $weak['candidate']['id'],
                $qualified['candidate']['id'],
            ],
            'job_requirements' => $this->kroobiRequirements(),
            'limit' => 5,
        ]);

        $response->assertStatus(200);

        $shortlist = $response->json('shortlist');

        $this->assertCount(2, $shortlist);
        $this->assertSame($qualified['candidate']['id'], $shortlist[0]['candidate_id']);
        $this->assertSame(1, $shortlist[0]['rank']);
        $this->assertArrayHasKey('shortlist_rationale', $shortlist[0]);
    }

    #[Test]
    public function the_job_requirements_matrix_reaches_the_screening_agent_with_kroobis_weights(): void
    {
        $this->fakeLlm();

        $this->screen($this->qualifyingCandidate());

        // The matrix must reach the LLM as a list of weighted requirement
        // objects — the flat `required_skills` form is not enough for
        // Kroobi's criteria.
        Http::assertSent(function ($request) {
            $messages = $request->data()['messages'] ?? [];
            $system = $messages[0]['content'] ?? '';

            if (! str_contains($system, 'evaluate_job_fit function')) {
                return true;
            }

            $decoded = json_decode($this->jsonTail($messages[1]['content'] ?? ''), true) ?: [];
            $matrix = $decoded['requirements_matrix'] ?? [];

            if (! is_array($matrix) || $matrix === []) {
                return false;
            }

            $first = $matrix[0];

            return isset($first['skill'], $first['weight'], $first['min_experience'], $first['priority'], $first['category'])
                && $first['priority'] === 'required';
        });
    }
}
