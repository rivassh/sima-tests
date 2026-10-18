<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Candidate;
use App\Models\CandidateAssessment;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;

class TalentAcquisitionPipelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Run migrations
        $this->artisan('migrate', ['--force' => true]);
    }

    /**
     * Test: it_screens_jobvision_candidate_via_tool_calling_and_persists_to_db
     */
    public function it_screens_jobvision_candidate_via_tool_calling_and_persists_to_db()
    {
        // Mock the outbound HTTP call to MimoAdapterClient
        Http::fake([
            'localhost:8000*' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'role' => 'assistant',
                            'content' => null,
                            'tool_calls' => [
                                [
                                    'id' => 'call_1',
                                    'type' => 'function',
                                    'function' => [
                                        'name' => 'enrich_and_extract_profile',
                                        'arguments' => json_encode([
                                            'profile' => [
                                                'external_id' => 'jv_98234',
                                                'full_name' => 'John Doe',
                                                'skills' => ['PHP', 'Laravel', 'MySQL', 'Docker'],
                                                'experience' => [
                                                    ['title' => 'Senior Developer', 'company' => 'Tech Corp', 'duration_years' => 5],
                                                ],
                                                'education' => [],
                                            ],
                                            'public_links' => [['url' => 'https://linkedin.com/in/johndoe', 'platform' => 'linkedin']],
                                        ]),
                                    ],
                                ],
                                [
                                    'id' => 'call_2',
                                    'type' => 'function',
                                    'function' => [
                                        'name' => 'evaluate_job_fit',
                                        'arguments' => json_encode([
                                            'enriched_data' => ['external_id' => 'jv_98234', 'full_name' => 'John Doe', 'skills' => ['PHP', 'Laravel', 'MySQL', 'Docker']],
                                            'requirements_matrix' => [
                                                ['skill' => 'PHP', 'weight' => 1.0, 'min_experience' => 3, 'priority' => 'required', 'category' => 'technical'],
                                                ['skill' => 'Laravel', 'weight' => 0.8, 'min_experience' => 2, 'priority' => 'required', 'category' => 'technical'],
                                                ['skill' => 'MySQL', 'weight' => 0.5, 'min_experience' => 1, 'priority' => 'nice-to-have', 'category' => 'technical'],
                                            ],
                                        ]),
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'model' => 'gpt-4o-mini',
            ], 200),
        ]);

        $candidatePayload = [
            'candidate_id' => 'jv_98234',
            'full_name' => 'John Doe',
            'resume_text' => 'Senior Developer with 5 years experience',
            'skills' => ['PHP', 'Laravel', 'MySQL', 'Docker'],
            'linkedin_url' => 'https://linkedin.com/in/johndoe',
            'external_id' => 'jv_98234',
        ];

        $jobRequirements = [
            'title' => 'Senior PHP Developer',
            'required_skills' => ['PHP', 'Laravel', 'MySQL'],
            'min_experience_years' => 3,
        ];

        // Hit POST /api/v1/talent/screen
        $response = $this->postJson('/api/v1/talent/screen', [
            'source' => 'jobvision',
            'candidate' => $candidatePayload,
            'job_requirements' => $jobRequirements,
        ]);

        $response->assertStatus(200);

        // Assert candidate was persisted to database
        $this->assertDatabaseHas('candidates', [
            'external_id' => 'jv_98234',
        ]);

        // Verify candidate exists and can be retrieved
        $candidate = Candidate::where('external_id', 'jv_98234')->first();
        $this->assertNotNull($candidate);
        $this->assertEquals('John Doe', $candidate->full_name);

        // Assert candidate_assessment was persisted to database
        $this->assertDatabaseHas('candidate_assessments', [
            'candidate_id' => $candidate->id,
        ]);
    }

    /**
     * Test: it_produces_top_k_executive_shortlist_for_ceo
     */
    public function it_produces_top_k_executive_shortlist_for_ceo()
    {
        // Seed 5 evaluated candidates
        $candidateIds = [];
        for ($i = 1; $i <= 5; $i++) {
            $candidate = Candidate::create([
                'external_id' => "candidate_{$i}",
                'source' => 'jobvision',
                'full_name' => "Candidate {$i}",
                'skills' => ['PHP', 'Laravel', 'MySQL'],
            ]);
            $candidateIds[] = $candidate->id;

            CandidateAssessment::create([
                'candidate_id' => $candidate->id,
                'job_title' => 'Senior PHP Developer',
                'technical_score' => 0.6 + ($i * 0.05),
                'cultural_score' => 0.75 - ($i * 0.03),
                'overall_score' => 0.7 - ($i * 0.02),
                'reasoning' => ['text' => "Assessment for Candidate {$i}"],
                'shortlisted' => true,
            ]);
        }

        $jobRequirements = [
            'title' => 'Senior PHP Developer',
            'required_skills' => ['PHP', 'Laravel'],
            'min_experience_years' => 3,
        ];

        // Hit POST /api/v1/talent/shortlist-top
        $response = $this->postJson('/api/v1/talent/shortlist-top', [
            'candidate_ids' => $candidateIds,
            'job_requirements' => $jobRequirements,
            'limit' => 5,
        ]);

        $response->assertStatus(200);

        $data = $response->json();

        // Assert array length <= 5
        $this->assertCount(5, $data['shortlist']);

        // Assert descending order of overall_score
        $scores = array_column($data['shortlist'], 'overall_score');
        for ($i = 0; $i < count($scores) - 1; $i++) {
            $this->assertGreaterThanOrEqual(
                $scores[$i],
                $scores[$i + 1],
                sprintf('Scores should be in descending order: %s >= %s failed', $scores[$i], $scores[$i + 1])
            );
        }
    }
}