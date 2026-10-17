<?php

namespace Tests\Units;

use PHPUnit\Framework\TestCase;
use App\Services\AI\Agents\CandidateScreeningAgent;
use App\Services\AI\Adapters\MimoAdapterClient;
use App\Services\AI\Contracts\ResponseInterface;
use App\Services\AI\Contracts\MessageInterface;

class CandidateScreeningAgentTest extends TestCase
{
    private CandidateScreeningAgent $agent;
    private MimoAdapterClient $mockAdapter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mockAdapter = $this->createMock(MimoAdapterClient::class);
        $this->agent = new CandidateScreeningAgent($this->mockAdapter);
    }

    public function testExtractCompetenciesReturnsArray()
    {
        $mockResponse = $this->createMock(ResponseInterface::class);
        $mockResponse->method('getContent')
            ->willReturn('[PHP, Laravel, MySQL]');

        $this->mockAdapter->expects($this->once())
            ->method('chatNonStreaming')
            ->willReturn($mockResponse);

        $candidateData = [
            'skills' => ['PHP', 'Laravel', 'MySQL'],
            'experience_years' => 3,
            'education_level' => 'bachelor',
        ];

        $competencies = $this->agent->extractCompetencies($candidateData);

        $this->assertIsArray($competencies);
        $this->assertNotEmpty($competencies);
    }

    public function testCalculateMatchScoreReturnsFloatBetween0And1()
    {
        $mockResponse = $this->createMock(ResponseInterface::class);
        $mockResponse->method('getContent')
            ->willReturn('0.8');

        $this->mockAdapter->expects($this->once())
            ->method('chatNonStreaming')
            ->willReturn($mockResponse);

        $candidateData = [
            'skills' => ['PHP', 'Laravel'],
            'experience_years' => 3,
            'education_level' => 'bachelor',
        ];

        $jobRequirements = [
            'required_skills' => ['PHP', 'Laravel', 'MySQL'],
            'min_experience_years' => 2,
            'max_experience_years' => 5,
            'education_level' => 'bachelor',
        ];

        $score = $this->agent->calculateMatchScore($candidateData, $jobRequirements);

        $this->assertIsFloat($score);
        $this->assertGreaterThanOrEqual(0.0, $score);
        $this->assertLessThanOrEqual(1.0, $score);
    }

    public function testGenerateReasoningReturnsString()
    {
        $mockResponse = $this->createMock(ResponseInterface::class);
        $mockResponse->method('getContent')
            ->willReturn('Strong candidate with good skills.');

        $this->mockAdapter->expects($this->once())
            ->method('chatNonStreaming')
            ->willReturn($mockResponse);

        $candidateData = [
            'skills' => ['PHP', 'Laravel'],
            'experience_years' => 3,
        ];

        $jobRequirements = [
            'required_skills' => ['PHP', 'Laravel'],
            'min_experience_years' => 2,
        ];

        $reasoning = $this->agent->generateReasoning($candidateData, $jobRequirements, 0.8);

        $this->assertIsString($reasoning);
        $this->assertNotEmpty($reasoning);
    }

    public function testEvaluateReturnsResponseInterface()
    {
        $mockResponse = $this->createMock(ResponseInterface::class);
        $mockResponse->method('getContent')
            ->willReturn('Full evaluation response.');

        $this->mockAdapter->expects($this->once())
            ->method('chatNonStreaming')
            ->willReturn($mockResponse);

        $candidateData = [
            'skills' => ['PHP', 'Laravel'],
            'experience_years' => 3,
        ];

        $jobRequirements = [
            'required_skills' => ['PHP', 'Laravel'],
        ];

        $result = $this->agent->evaluate($candidateData, $jobRequirements);

        $this->assertInstanceOf(ResponseInterface::class, $result);
    }
}