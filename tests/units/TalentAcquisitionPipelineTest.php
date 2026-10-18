<?php

namespace Tests\Units;

use Tests\TestCase;
use App\Http\Controllers\TalentAcquisitionController;
use App\Models\Candidate;
use App\Models\CandidateAssessment;
use App\Services\AI\Adapters\MimoAdapterClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Test suite for Talent Acquisition Pipeline
 * Tests the TalentAcquisitionController and CandidateScreeningAgent
 */

class TalentAcquisitionPipelineTest extends TestCase
{
    /**
     * Test: screen candidate via jobvision source and verify response
     */
    public function testScreenCandidateViaJobvisionSource()
    {
        // Mock the MimoAdapterClient to return a successful response with tool calls
        $mockAdapter = $this->createMock(MimoAdapterClient::class);
        $mockResponseBody = [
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
                                            'experience' => [[
                                                'title' => 'Senior Developer', 'company' => 'Tech Corp', 'duration_years' => 5,
                                            ]],
                                        ],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
        
        // Create a mock ResponseInterface
        $mockResponse = $this->createMock(\App\Services\AI\Contracts\ResponseInterface::class);
        $mockResponse->method('getRaw')->willReturn($mockResponseBody);
        $mockResponse->method('getRole')->willReturn('assistant');
        $mockResponse->method('getContent')->willReturn(json_encode($mockResponseBody));
        $mockResponse->method('getModel')->willReturn('gpt-4o-mini');
        $mockResponse->method('isSuccessful')->willReturn(true);

        $mockAdapter->expects($this->once())
            ->method('chatNonStreaming')
            ->willReturn($mockResponse);

        // Prepare candidate data
        $candidatePayload = [
            'candidate_id' => 'jv_98234',
            'full_name' => 'John Doe',
            'skills' => ['PHP', 'Laravel', 'MySQL', 'Docker'],
            'experience' => [[
                'title' => 'Senior Developer', 'company' => 'Tech Corp', 'duration_years' => 5,
            ]],
            'linkedin_url' => 'https://linkedin.com/in/johndoe',
        ];

        // Bind the mock into the container
        $this->instance(MimoAdapterClient::class, $mockAdapter);

        // Test the screen method
        $response = $this->app->make(TalentAcquisitionController::class)
            ->screen(new Request(), [
                'source' => 'jobvision',
                'candidate' => $candidatePayload,
                'job_requirements' => [
                    'title' => 'Senior PHP Developer',
                    'required_skills' => ['PHP', 'Laravel', 'MySQL'],
                    'min_experience_years' => 3,
                ],
            ]);

        // Verify response structure
        $this->assertInstanceOf(\Illuminate\Http\JsonResponse::class, $response);
        $this->assertEquals(200, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertTrue($data['success'] ?? false);
        $this->assertArrayHasKey('candidate', $data);
        $this->assertArrayHasKey('assessment', $data);
        
        // Assert candidate data
        $this->assertEquals('jv_98234', $data['candidate']['external_id'] ?? '');
        $this->assertEquals('John Doe', $data['candidate']['full_name'] ?? '');
        $this->assertContains('PHP', $data['candidate']['skills'] ?? []);
        $this->assertEquals('jobvision', $data['candidate']['source'] ?? '');
        
        // Assert assessment data
        $this->assertIsNumeric($data['assessment']['technical_score'] ?? 0);
        $this->assertIsNumeric($data['assessment']['cultural_score'] ?? 0);
        $this->assertIsNumeric($data['assessment']['overall_score'] ?? 0);
        $this->assertIsArray($data['assessment']['reasoning'] ?? []);

        // Verify database was updated
        $this->assertDatabaseHas(
            'candidates',
            ['external_id' => 'jv_98234', 'full_name' => 'John Doe']
        );
        $this->assertDatabaseHas(
            'candidate_assessments',
            ['candidate_id' => 'jv_98234']
        );
    }

    /**
     * Test: shortlist top candidates for executive review
     */
    public function testShortlistTopReturnsRankedCandidates()
    {
        // Mock the MimoAdapterClient for shortlisting
        $mockAdapter = $this->createMock(MimoAdapterClient::class);
        $mockResponseBody = [
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Top 3 candidates for executive review.',
                        'tool_calls' => [
                            [
                                'id' => 'call_1',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'generate_executive_shortlist',
                                    'arguments' => json_encode([
                                        'shortlist' => [
                                            ['candidate_id' => 'c1', 'overall_score' => 0.95, 'reasoning' => 'Strong leadership'],
                                            ['candidate_id' => 'c2', 'overall_score' => 0.88, 'reasoning' => 'Good fit'],
                                        ],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
        
        // Create a mock ResponseInterface
        $mockResponse = $this->createMock(\App\Services\AI\Contracts\ResponseInterface::class);
        $mockResponse->method('getRaw')->willReturn($mockResponseBody);
        $mockResponse->method('getRole')->willReturn('assistant');
        $mockResponse->method('getContent')->willReturn(json_encode($mockResponseBody));
        $mockResponse->method('getModel')->willReturn('gpt-4o-mini');
        $mockResponse->method('isSuccessful')->willReturn(true);

        $mockAdapter->expects($this->once())
            ->method('chatWithTools')
            ->willReturn($mockResponseBody);

        // Prepare candidate IDs
        $candidateIds = ['c1', 'c2', 'c3'];
        $jobRequirements = [
            'title' => 'CEO Position',
            'required_skills' => ['Leadership', 'Strategy', 'Financial'],
        ];

        // Bind the mock into the container
        $this->instance(MimoAdapterClient::class, $mockAdapter);

        // Test the shortlistTop method
        $response = $this->app->make(TalentAcquisitionController::class)
            ->shortlistTop(new Request(), [
                'candidate_ids' => $candidateIds,
                'job_requirements' => $jobRequirements,
                'limit' => 3,
            ]);

        // Verify response structure
        $this->assertInstanceOf(\Illuminate\Http\JsonResponse::class, $response);
        $this->assertEquals(200, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertTrue($data['success'] ?? false);
        $this->assertArrayHasKey('shortlist', $data);
        $this->assertIsArray($data['shortlist']);
        
        // Verify database was updated (basic check)
        $this->assertDatabaseHas('candidates', ['id' => 'c1']);
    }
}
