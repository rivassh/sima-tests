<?php

declare(strict_types=1);

namespace Tests\Unit\ChatTools;

use App\Modules\Chat\Tools\ScreenCandidateTool;
use App\Services\AI\Agents\CandidateScreeningAgent;
use App\Services\AI\Contracts\LLMClientInterface;
use App\Services\Talent\CandidateSourceFactory;
use Illuminate\Support\Str;
use Mockery;
use ReflectionClass;
use Tests\TestCase;

class ScreenCandidateToolTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_invalid_uuid_returns_error_without_db_query(): void
    {
        $tool = $this->tool();

        $result = $tool->__invoke([
            'candidate_id' => 'UUID of the candidate',
            'job_requirements' => [['skill' => 'PHP', 'weight' => 1]],
        ]);

        $this->assertSame(false, $result['success']);
        $this->assertStringContainsString('must be a valid UUID', $result['error']);
        $this->assertStringContainsString('UUID of the candidate', $result['error']);
    }

    public function test_empty_job_requirements_returns_error(): void
    {
        $tool = $this->tool();

        $result = $tool->__invoke([
            'candidate_id' => (string) Str::uuid(),
            'job_requirements' => [],
        ]);

        $this->assertSame(false, $result['success']);
        $this->assertStringContainsString('job_requirements must contain at least one requirement', $result['error']);
    }

    public function test_placeholder_job_requirements_without_skill_returns_error(): void
    {
        $tool = $this->tool();

        foreach ([[], [['weight' => 1]], [['skill' => '']], [['skill' => '   ']], [['skill' => null]]] as $requirements) {
            $result = $tool->__invoke([
                'candidate_id' => (string) Str::uuid(),
                'job_requirements' => $requirements,
            ]);

            $this->assertSame(false, $result['success'], json_encode($requirements));
            $this->assertStringContainsString('job_requirements must contain at least one requirement', $result['error']);
        }
    }

    public function test_valid_uuid_and_requirements_returns_candidate_not_found_without_crash(): void
    {
        $tool = $this->tool();

        $result = $tool->__invoke([
            'candidate_id' => (string) Str::uuid(),
            'job_requirements' => [['skill' => 'PHP', 'weight' => 1]],
        ]);

        $this->assertArrayHasKey('error', $result);
        $this->assertStringContainsString('Candidate not found', $result['error']);
    }

    public function test_valid_uuid_and_requirements_proceeds_to_agent_when_candidate_exists(): void
    {
        $uuid = (string) Str::uuid();

        \App\Models\Candidate::create([
            'id' => $uuid,
            'external_id' => 'jv-123',
            'source' => 'jobvision',
            'full_name' => 'Ali Reza',
            'skills' => ['PHP'],
            'raw_profile' => [],
        ]);

        $mockAgent = Mockery::mock(CandidateScreeningAgent::class);
        $mockAgent->shouldReceive('screen')->once()->andReturn([
            'candidate_id' => $uuid,
            'assessment_id' => 9,
            'assessment_data' => [
                'technical_score' => 85,
                'cultural_score' => 75,
                'overall_score' => 80,
                'shortlisted' => true,
                'reasoning' => ['strong PHP background'],
            ],
        ]);

        $tool = $this->tool();
        $reflection = new ReflectionClass($tool);
        $property = $reflection->getProperty('agent');
        $property->setAccessible(true);
        $property->setValue($tool, $mockAgent);

        $result = $tool->__invoke([
            'candidate_id' => $uuid,
            'job_requirements' => [['skill' => 'PHP', 'weight' => 1]],
            'job_title' => 'PHP Developer',
        ]);

        $this->assertSame(true, $result['success']);
        $this->assertSame(80, $result['overall_score']);
        $this->assertSame(true, $result['shortlisted']);
        $this->assertSame('Ali Reza', $result['full_name']);
    }

    protected function tool(): ScreenCandidateTool
    {
        return new ScreenCandidateTool(
            Mockery::mock(LLMClientInterface::class),
            Mockery::mock(CandidateSourceFactory::class),
        );
    }
}
