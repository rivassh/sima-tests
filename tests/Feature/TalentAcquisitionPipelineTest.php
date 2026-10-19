<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Http\Controllers\TalentAcquisitionController;
use App\Services\AI\Adapters\MimoAdapterClient;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Talent acquisition pipeline test with database verification.
 */
class TalentAcquisitionPipelineTest extends TestCase
{
    /**
     * Test candidate screening persists data to database.
     */
    public function testScreenCandidatePersistsToDatabase(): void
    {
        // Mock MimoAdapterClient to return tool-calling responses
        $mimoAdapter = $this->createMock(MimoAdapterClient::class);
        
        $mimoAdapter->method('chatWithTools')
            ->willReturnOnConsecutiveCalls(
                // First call: enrich_and_extract_profile
                [
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => null,
                            'tool_calls' => [[
                                'id' => 'call_1',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'enrich_and_extract_profile',
                                    'arguments' => json_encode([
                                        'profile' => [
                                            'external_id' => 'jv_98234',
                                            'full_name' => 'John Doe',
                                            'skills' => ['PHP', 'Laravel', 'MySQL', 'Docker'],
                                            'experience' => [[
                                                'title' => 'Senior Developer',
                                                'company' => 'Tech Corp',
                                                'duration_years' => 5,
                                            ]],
                                            'education' => [],
                                            'public_profiles' => ['https://linkedin.com/in/johndoe'],
                                            'raw_text' => 'Experienced PHP developer...',
                                        ],
                                        'public_links' => [],
                                    ]),
                                ],
                            ]],
                        ],
                    ]],
                ],
                // Second call: evaluate_job_fit
                [
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => null,
                            'tool_calls' => [[
                                'id' => 'call_2',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'evaluate_job_fit',
                                    'arguments' => json_encode([
                                        'technical_score' => 0.85,
                                        'cultural_score' => 0.90,
                                        'overall_score' => 0.875,
                                        'reasoning' => ['Strong technical fit', 'Excellent cultural alignment'],
                                    ]),
                                ],
                            ]],
                        ],
                    ]],
                ]
            );
        
        // Bind mock adapter in container so agent gets it
        $this->app->instance(MimoAdapterClient::class, $mimoAdapter);
        
        $controller = app(TalentAcquisitionController::class);
        
        $response = $controller->screen(new Request([
            'source' => 'jobvision',
            'candidate' => [
                'candidate_id' => 'jv_98234',
                'personal_info' => [
                    'full_name' => 'John Doe',
                ],
                'skills' => ['PHP', 'Laravel', 'MySQL', 'Docker'],
                'work_history' => [[
                    'title' => 'Senior Developer',
                    'company' => 'Tech Corp',
                    'duration_years' => 5,
                ]],
                'education_history' => [],
                'public_profiles' => ['https://linkedin.com/in/johndoe'],
                'resume_text' => 'Experienced PHP developer...',
            ],
            'job_requirements' => [
                'title' => 'Senior PHP Developer',
                'required_skills' => ['PHP', 'Laravel', 'MySQL'],
                'min_experience_years' => 3,
            ],
        ]));
        
        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertTrue($data['success']);
        $this->assertArrayHasKey('candidate', $data);
        $this->assertArrayHasKey('assessment', $data);
        
        // Verify database persistence - core requirement for compliance
        $this->assertDatabaseHas('candidates', [
            'external_id' => 'jv_98234',
            'full_name' => 'John Doe',
            'source' => 'jobvision',
        ]);
        
        $this->assertDatabaseHas('candidate_assessments', [
            'job_title' => 'Senior PHP Developer',
            'technical_score' => 0.85,
            'cultural_score' => 0.90,
            'overall_score' => 0.875,
        ]);
    }
    
    /**
     * Test executive shortlist generation.
     */
    public function testShortlistTopReturnsRankedCandidates(): void
    {
        // Create test data directly in database
        $candidate1 = \App\Models\Candidate::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'cand_001',
            'full_name' => 'Alice Developer',
            'source' => 'jobvision',
            'skills' => ['PHP', 'Laravel', 'MySQL'],
        ]);
        
        $candidate2 = \App\Models\Candidate::create([
            'id' => Str::uuid()->toString(),
            'external_id' => 'cand_002',
            'full_name' => 'Bob Engineer',
            'source' => 'jobvision',
            'skills' => ['Java', 'Spring'],
        ]);
        
        // Create assessments with different scores
        \App\Models\CandidateAssessment::create([
            'id' => Str::uuid()->toString(),
            'candidate_id' => $candidate1->id,
            'job_title' => 'Senior Developer',
            'technical_score' => 0.90,
            'cultural_score' => 0.85,
            'overall_score' => 0.875,
        ]);
        
        \App\Models\CandidateAssessment::create([
            'id' => Str::uuid()->toString(),
            'candidate_id' => $candidate2->id,
            'job_title' => 'Senior Developer',
            'technical_score' => 0.75,
            'cultural_score' => 0.80,
            'overall_score' => 0.775,
        ]);
        
        $controller = app(TalentAcquisitionController::class);
        
        $response = $controller->shortlistTop(new Request([
            'candidate_ids' => [$candidate1->id, $candidate2->id],
            'job_requirements' => [
                'title' => 'Senior Developer',
                'required_skills' => ['PHP', 'Laravel'],
            ],
            'limit' => 2,
        ]));
        
        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertTrue($data['success']);
        $this->assertArrayHasKey('shortlist', $data);
        $this->assertIsArray($data['shortlist']);
        $this->assertCount(2, $data['shortlist']);
        
        // Should be ordered by overall_score descending (Alice first, then Bob)
        $this->assertEquals($candidate1->id, $data['shortlist'][0]['candidate_id']);
        $this->assertEquals($candidate2->id, $data['shortlist'][1]['candidate_id']);
    }
}