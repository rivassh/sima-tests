<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Http\Controllers\TalentAcquisitionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class TalentAcquisitionPipelineTest extends TestCase
{
    public function testScreenCandidateViaJobvisionSource()
    {
        Http::fake([
            '*' => Http::sequence()
                ->push([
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
                                            'public_profiles' => [
                                                'https://linkedin.com/in/johndoe'
                                            ],
                                            'raw_text' => 'Experienced PHP developer...',
                                        ],
                                    ]),
                                ],
                            ]],
                        ],
                    ]],
                ], 200)
                ->push([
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
                ], 200),
        ]);

        $controller = app(TalentAcquisitionController::class);

        $response = $controller->screen(new Request([
            'source' => 'jobvision',
            'candidate' => [
                'external_id' => 'jv_98234',
                'full_name' => 'John Doe',
                'skills' => ['PHP', 'Laravel', 'MySQL', 'Docker'],
                'experience' => [[
                    'title' => 'Senior Developer',
                    'company' => 'Tech Corp',
                    'duration_years' => 5,
                ]],
                'linkedin_url' => 'https://linkedin.com/in/johndoe',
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
        $this->assertEquals('jv_98234', $data['candidate']['external_id']);
        $this->assertEquals('John Doe', $data['candidate']['full_name']);
        $this->assertContains('PHP', $data['candidate']['skills']);
        $this->assertEquals('jobvision', $data['candidate']['source']);
        $this->assertIsNumeric($data['assessment']['technical_score']);
        $this->assertIsNumeric($data['assessment']['cultural_score']);
        $this->assertIsNumeric($data['assessment']['overall_score']);
        $this->assertIsArray($data['assessment']['reasoning']);
    }

    public function testShortlistTopReturnsRankedCandidates()
    {
        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => null,
                        'tool_calls' => [[
                            'id' => 'call_1',
                            'type' => 'function',
                            'function' => [
                                'name' => 'generate_executive_shortlist',
                                'arguments' => json_encode([
                                    'shortlist' => [
                                        [
                                            'candidate_id' => '550e8400-e29b-41d4-a716-446655440000',
                                            'overall_score' => 0.95,
                                            'reasoning' => 'Strong leadership'
                                        ],
                                        [
                                            'candidate_id' => '550e8400-e29b-41d4-a716-446655440001',
                                            'overall_score' => 0.88,
                                            'reasoning' => 'Good fit'
                                        ],
                                    ],
                                ]),
                            ],
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $controller = app(TalentAcquisitionController::class);

        $response = $controller->shortlistTop(new Request([
            'candidate_ids' => ['550e8400-e29b-41d4-a716-446655440000', '550e8400-e29b-41d4-a716-446655440001', '550e8400-e29b-41d4-a716-446655440002'],
            'job_requirements' => [
                'title' => 'CEO Position',
                'required_skills' => ['Leadership', 'Strategy', 'Financial'],
            ],
            'limit' => 3,
        ]));

        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertTrue($data['success']);
        $this->assertArrayHasKey('shortlist', $data);
        $this->assertIsArray($data['shortlist']);
    }
}