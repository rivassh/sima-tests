<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Candidate;
use App\Models\CandidateAssessment;
use Illuminate\Support\Str;

class TalentAcquisitionPipelineTest extends TestCase
{
    /**
     * Test that the screening endpoint creates candidates and assessments in database.
     */
    public function test_screen_endpoint_creates_candidates_and_assessments_in_database()
    {
        $candidateIds = [];
        $assessmentIds = [];

        // Test 1: Screen a candidate
        $response = $this->postJson('/api/v1/talent/screen', [
            'source' => 'jobvision',
            'candidate' => [
                'external_id' => 'EXT1',
                'full_name' => 'John Doe',
                'skills' => ['PHP', 'Laravel', 'MySQL'],
            ],
            'job_requirements' => [
                'title' => 'Senior Developer',
                'required_skills' => ['PHP', 'Laravel', 'MySQL'],
                'min_experience_years' => 3,
            ],
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'candidate' => ['id', 'external_id', 'full_name', 'skills', 'source'],
            'assessment' => ['id', 'technical_score', 'cultural_score', 'overall_score', 'reasoning'],
        ]);

        $candidate = $response->json('candidate');
        $assessment = $response->json('assessment');

        $candidateIds[] = $candidate['id'];
        $assessmentIds[] = $assessment['id'];

        $this->assertDatabaseHas('candidates', [
            'id' => $candidate['id'],
            'external_id' => 'EXT1',
            'full_name' => 'John Doe',
            'skills' => json_encode(['PHP', 'Laravel', 'MySQL']),
        ]);

        $this->assertDatabaseHas('candidate_assessments', [
            'id' => $assessment['id'],
            'candidate_id' => $candidate['id'],
            'technical_score' => $assessment['technical_score'],
            'cultural_score' => $assessment['cultural_score'],
            'overall_score' => $assessment['overall_score'],
        ]);

        // Test 2: Screen another candidate
        $response2 = $this->postJson('/api/v1/talent/screen', [
            'source' => 'public_profile',
            'candidate' => [
                'external_id' => 'EXT2',
                'full_name' => 'Jane Smith',
                'skills' => ['Python', 'Django', 'PostgreSQL'],
            ],
            'job_requirements' => [
                'title' => 'Python Developer',
                'required_skills' => ['Python', 'Django'],
                'min_experience_years' => 2,
            ],
        ]);

        $response2->assertStatus(200);
        $response2->assertJsonStructure([
            'success',
            'candidate' => ['id', 'external_id', 'full_name', 'skills', 'source'],
            'assessment' => ['id', 'technical_score', 'cultural_score', 'overall_score', 'reasoning'],
        ]);

        $candidate2 = $response2->json('candidate');
        $assessment2 = $response2->json('assessment');

        $candidateIds[] = $candidate2['id'];
        $assessmentIds[] = $assessment2['id'];

        $this->assertDatabaseHas('candidates', [
            'id' => $candidate2['id'],
            'external_id' => 'EXT2',
            'full_name' => 'Jane Smith',
            'skills' => json_encode(['Python', 'Django', 'PostgreSQL']),
        ]);

        $this->assertDatabaseHas('candidate_assessments', [
            'id' => $assessment2['id'],
            'candidate_id' => $candidate2['id'],
            'technical_score' => $assessment2['technical_score'],
            'cultural_score' => $assessment2['cultural_score'],
            'overall_score' => $assessment2['overall_score'],
        ]);

        // Test 3: Use shortlist endpoint with created candidates
        $response3 = $this->postJson('/api/v1/talent/shortlist-top', [
            'candidate_ids' => $candidateIds,
            'job_requirements' => [
                'required_skills' => ['PHP', 'Laravel'],
            ],
            'limit' => 2,
        ]);

        $response3->assertStatus(200);
        $response3->assertJsonStructure([
            'success',
            'shortlist' => [],
        ]);

        // Verify the candidates exist in database
        $this->assertDatabaseCount('candidates', 2);
        $this->assertDatabaseCount('candidate_assessments', 2);
    }
}
